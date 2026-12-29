<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace qtype_graph\local\ai;

use qtype_graph\local\board;
use qtype_graph\local\definition;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Drafts a question's board, rules and variables from a teacher's description.
 *
 * The AI only produces JSON data. It goes through the same checks as saving
 * the form (definition), and if those find problems the AI is asked once to
 * fix them. Nothing is saved: the editor shows the draft for the teacher to
 * check.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class drafter {
    /** Longest description accepted. */
    const MAX_DESCRIPTION = 2000;

    /** Requests to the AI per draft: the first, and one to fix problems. */
    const MAX_REQUESTS = 2;

    /** @var backend the AI system. */
    protected backend $backend;

    /** @var \context context of the question being edited. */
    protected \context $context;

    /**
     * Constructor.
     *
     * @param backend $backend the AI system.
     * @param \context $context context of the question being edited.
     */
    public function __construct(backend $backend, \context $context) {
        $this->backend = $backend;
        $this->context = $context;
    }

    /**
     * Draft a question.
     *
     * @param string $description what the teacher wants.
     * @return array with error (string, empty on success), questiontext, board (array), variables,
     *      numvariants, elements (list), rules (list of type, config, fraction, feedback), problems
     *      (form field => message, for a draft that still has problems) and requests (number made).
     */
    public function draft(string $description): array {
        $result = ['error' => '', 'questiontext' => '', 'board' => [], 'variables' => '', 'numvariants' => 1,
            'elements' => [], 'rules' => [], 'problems' => [], 'requests' => 0];
        $prompt = self::prompt(trim(\core_text::substr($description, 0, self::MAX_DESCRIPTION)));
        $draft = null;
        for ($attempt = 1; $attempt <= self::MAX_REQUESTS; $attempt++) {
            [$reply, $error] = $this->backend->generate_text($this->context, $prompt);
            $result['requests']++;
            if ($error !== null) {
                $result['error'] = $error;
                return $result;
            }
            $data = self::parse($reply ?? '');
            if ($data === null) {
                $problems = ['json' => get_string('aibadreply', 'qtype_graph')];
            } else {
                $draft = self::normalise($data);
                $problems = self::check($draft);
                $draft['problems'] = $problems;
            }
            if (!$problems) {
                break;
            }
            $prompt .= "\n\nYour reply:\n" . \core_text::substr($reply ?? '', 0, 20000)
                . "\n\nIt had these problems:\n- " . implode("\n- ", array_map(
                    fn($field, $message) => "$field: " . html_entity_decode(strip_tags($message), ENT_QUOTES),
                    array_keys($problems),
                    $problems
                )) . "\n\nReply with the corrected JSON object only.";
        }
        if ($draft === null) {
            $result['error'] = get_string('aibadreply', 'qtype_graph');
            return $result;
        }
        return array_merge($result, $draft);
    }

    /**
     * Pull the JSON object out of a reply, which may have code fences or a
     * model's thinking around it.
     *
     * @param string $reply
     * @return array|null
     */
    public static function parse(string $reply): ?array {
        $reply = preg_replace('~<think>.*?</think>~s', '', $reply);
        $start = strpos($reply, '{');
        $end = strrpos($reply, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $data = json_decode(substr($reply, $start, $end - $start + 1), true);
        return is_array($data) && !array_is_list($data) ? $data : null;
    }

    /**
     * Keep only the expected parts, with the expected types.
     *
     * @param array $data decoded reply.
     * @return array questiontext, board, variables, numvariants, elements, rules.
     */
    public static function normalise(array $data): array {
        $board = [];
        foreach (array_intersect_key((array) ($data['board'] ?? []), board::DEFAULTS) as $key => $value) {
            if (is_scalar($value)) {
                $board[$key] = $value;
            }
        }
        $variables = is_string($data['variables'] ?? null) ? trim($data['variables']) : '';
        $rules = [];
        foreach (is_array($data['rules'] ?? null) ? $data['rules'] : [] as $rule) {
            if (!is_array($rule) || !is_string($rule['type'] ?? null)) {
                continue;
            }
            $rules[] = [
                'type' => $rule['type'],
                'config' => is_array($rule['config'] ?? null) ? $rule['config'] : null,
                'weight' => is_numeric($rule['weight'] ?? null) ? (float) $rule['weight'] : null,
                'feedback' => \core_text::substr(trim(strip_tags((string) ($rule['feedback'] ?? ''))), 0, 500),
            ];
        }
        $fractions = self::fractions(array_column($rules, 'weight'));
        foreach ($rules as $i => $rule) {
            $rules[$i]['fraction'] = $fractions[$i];
            unset($rules[$i]['weight']);
        }
        return [
            'questiontext' => clean_param(\core_text::substr((string) ($data['questiontext'] ?? ''), 0, 5000), PARAM_CLEANHTML),
            'board' => $board,
            'variables' => $variables,
            'numvariants' => $variables === '' ? 1 : max(1, min((int) ($data['numvariants'] ?? 10), 100)),
            'elements' => array_values(array_filter(is_array($data['elements'] ?? null) ? $data['elements'] : [], 'is_array')),
            'rules' => $rules,
        ];
    }

    /**
     * Weights as the fractions the form offers: as given if they match, otherwise shared evenly.
     *
     * @param array $weights percentages, or null where not given.
     * @return float[]
     */
    public static function fractions(array $weights): array {
        $n = count($weights);
        if (!$n) {
            return [];
        }
        $allowed = array_filter(array_map('floatval', array_keys(\question_bank::fraction_options())), fn($f) => $f > 0);
        $nearest = function (float $target) use ($allowed): float {
            $best = reset($allowed);
            foreach ($allowed as $f) {
                if (abs($f - $target) < abs($best - $target)) {
                    $best = $f;
                }
            }
            return $best;
        };
        if (!in_array(null, $weights, true)) {
            $given = array_map(fn($w) => $nearest($w / 100), $weights);
            $exact = !array_filter($weights, fn($w, $i) => abs($w / 100 - $given[$i]) > 0.001, ARRAY_FILTER_USE_BOTH);
            if ($exact && abs(array_sum($given) - 1) < 1e-6) {
                return $given;
            }
        }
        $share = $nearest(1 / $n);
        $fractions = array_fill(0, $n, $share);
        $rest = $nearest(1 - $share * ($n - 1));
        if (abs($share * ($n - 1) + $rest - 1) < abs($share * $n - 1)) {
            $fractions[0] = $rest;
        }
        return $fractions;
    }

    /**
     * Problems with a draft, using the same checks as saving the form.
     *
     * @param array $draft from normalise().
     * @return array form field => message.
     */
    public static function check(array $draft): array {
        $rules = [];
        foreach ($draft['rules'] as $i => $rule) {
            $rules[$i] = $rule;
        }
        $definition = definition::build(
            $draft['board'],
            $draft['variables'],
            '',
            $draft['numvariants'],
            json_encode($draft['elements']),
            $rules
        );
        $definition->check_variants();
        $problems = $definition->errors;
        $interactive = array_filter($definition->elements, fn($e) => $e->is_interactive());
        $ev = new \qtype_graph\local\evaluator($definition->datasets[0] ?? []);
        foreach ($interactive as $element) {
            if (!$problems && $element->model_value($ev) === null) {
                $problems['elementsjson'] = get_string('ainoanswer', 'qtype_graph', $element->id);
            }
        }
        return $problems;
    }

    /**
     * The prompt for a description.
     *
     * @param string $description
     * @return string
     */
    public static function prompt(string $description): string {
        return <<<PROMPT
You write the settings for a Moodle "graph" question, where students answer by
dragging points and lines on a cartesian graph, a number line or a bar chart. Reply with one JSON object and
nothing else.

The teacher's description of the question:
"""
{$description}
"""

The JSON object:
{
  "questiontext": "HTML shown to students, e.g. <p>Plot ...</p>. Write {name} to show a variable's value.",
  "board": {"type": "cartesian", "xmin": -10, "xmax": 10, "ymin": -10, "ymax": 10, "xstep": 1, "ystep": 1, "snap": 1},
  "variables": "one definition per line, or an empty string",
  "numvariants": 1,
  "elements": [],
  "rules": [{"type": "...", "config": {}, "weight": 100, "feedback": "shown when the rule is not met"}]
}

Elements. Ids are a lower-case letter followed by lower-case letters or digits, all different.
Labels are short capitals.
- {"kind": "point", "id": "a", "label": "A", "answer": [x, y]}
  A point students drag. Leave out "start" so it waits in a tray under the graph.
- {"kind": "pointset", "id": "s", "label": "R", "min": 0, "max": 4, "answer": [[x, y], ...]}
  Students add and drag several points. With min below max they decide how many.
- {"kind": "line", "id": "l", "label": "L", "style": "line", "start": [[x0, y0], [x1, y1]], "answer": [[x0, y0], [x1, y1]]}
  Students drag both ends. style is line, segment or ray. Give a start away from the answer.
- {"kind": "function", "id": "f", "expr": "x^2 - 4"}
  A curve y = f(x) shown to students.
- {"kind": "fixedpoint", "id": "q1", "at": [x, y]}
  A point students cannot move, e.g. a data point.

Number lines: for values and inequalities in one dimension use "type": "numberline" (only xmin, xmax,
xstep, snap and xlabel matter). Then points are [x, 0], lines and functions cannot be used, and:
- {"kind": "interval", "id": "i", "label": "I", "start": [[0, "closed"], [1, "closed"]], "answer": [[-2, "open"], [3, "closed"]]}
  An interval; each end is "closed" (included), "open" (not included) or "inf" (goes on forever that way).
- value_at: {"element": "a", "value": 2.5}  a point is at this value.
- values_unordered: {"element": "s", "values": [-2, 3]}  a point set has exactly these values.
- interval_matches: {"element": "i", "from": -2, "from_closed": false, "to": 3, "to_closed": true}
  use null for an end that goes on forever, e.g. x > 1 is {"from": 1, "from_closed": false, "to": null}.

Bar charts: for frequencies and other counts by category use "type": "bar" (ymin, ymax, ystep, snap,
xlabel and ylabel matter; x settings do not). The elements are exactly one:
- {"kind": "bars", "id": "b", "label": "", "categories": ["Cats", "Dogs", "Fish"], "answer": [4, 7, 2]}
  One bar per category; students drag the bar tops. Optional "start" heights (default 0), "fixed": [0]
  for bars given to students (counting from 0, shown at their start height), "touching": true for a histogram.
- bar_heights: {"element": "b", "heights": [4, 7, 2]}  the bars have these heights. null skips a bar,
  so one rule per bar, e.g. {"heights": [4, null, null]}, gives credit bar by bar.

Rules. "config" names the element it checks with "element", except expression rules.
- point_at: {"element": "a", "x": 2, "y": 1}  the point is at this position.
- point_on_function: {"element": "a", "expr": "2*x - 3"}  the point is anywhere on y = expr.
- points_unordered: {"element": "s", "targets": [[-2, 0], [2, 0]]}  the set has exactly these points, any order.
- points_all_on: {"element": "s", "expr": "x^2"}  every point of the set is on y = expr.
- point_count: {"element": "s", "min": 2, "max": 2}  the set has this many points.
- line_matches: {"element": "l", "slope": 2, "intercept": -3}, or {"element": "l", "x": 4} for a vertical line.
- expression: {"expr": "abs(l_m - 0.5) <= 0.2", "elements": ["l"]}  true or false. Point a gives a_x and a_y;
  set s gives s_n, s_x0, s_y0, s_x1, ...; line l gives l_m (slope) and l_c (y-intercept).
Any rule can have "tol", the tolerance; the default is half the snap step.

Expressions use + - * / ^, < <= > >= == !=, && ||, sin cos tan sqrt abs ln exp min max round,
and pi and e. Write 2*x, not 2x.

Variables, only when the description asks for different numbers for each student:
"a = {1, 2, 5}" picks one value, "b = [1, 10]" a whole number in a range, "c = [0, 2, 0.5]" a range with a
step, "d = a*b" works one out. Use the names in expressions and answers, e.g. "answer": ["a", 2], and
{a} in questiontext. Set numvariants to about 10.

Requirements:
- Every element students move has an "answer" that is a correct answer.
- The answers meet every rule fully, in every variant.
- Weights are percentages that add up to 100. Use several rules for partial credit when the task has
  several parts.
- Everything fits inside the board; choose ranges that suit the task.
- With snap 1, answers students must place exactly are whole numbers.
- Feedback is one short sentence that helps without giving the answer away.

Example, for "Students plot two points on y = 2x - 3":
{"questiontext": "<p>Plot two different points on the line y = 2x − 3.</p>",
 "board": {"xmin": -10, "xmax": 10, "ymin": -10, "ymax": 10, "xstep": 1, "ystep": 1, "snap": 1},
 "variables": "", "numvariants": 1,
 "elements": [{"kind": "point", "id": "a", "label": "A", "answer": [0, -3]},
              {"kind": "point", "id": "b", "label": "B", "answer": [2, 1]}],
 "rules": [{"type": "point_on_function", "config": {"element": "a", "expr": "2*x - 3"}, "weight": 40,
            "feedback": "A is not on the line: work out 2x - 3 for its x."},
           {"type": "point_on_function", "config": {"element": "b", "expr": "2*x - 3"}, "weight": 40,
            "feedback": "B is not on the line: work out 2x - 3 for its x."},
           {"type": "expression", "config": {"expr": "a_x != b_x", "elements": ["a", "b"]}, "weight": 20,
            "feedback": "Use two different points."}]}

Example, for "Mark the roots of a quadratic, different for each student":
{"questiontext": "<p>Mark every point where the curve crosses the x-axis.</p>",
 "board": {"xmin": -10, "xmax": 10, "ymin": -10, "ymax": 10, "xstep": 1, "ystep": 1, "snap": 1},
 "variables": "p = [-6, -1]\\nq = [1, 6]", "numvariants": 10,
 "elements": [{"kind": "function", "id": "f", "expr": "(x - p)*(x - q)"},
              {"kind": "pointset", "id": "s", "label": "R", "min": 0, "max": 4, "answer": [["p", 0], ["q", 0]]}],
 "rules": [{"type": "points_unordered", "config": {"element": "s", "targets": [["p", 0], ["q", 0]]}, "weight": 100,
            "feedback": "Mark every place where the curve meets the x-axis, and nothing else."}]}
PROMPT;
    }
}
