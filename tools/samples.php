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

/**
 * Creates five sample graph questions in a course question bank, and a quiz using them.
 *
 * Development tool for demo sites, not part of the plugin. Usage:
 *   php question/type/graph/tools/samples.php <courseid> <qbankid>
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/lib/testing/generator/lib.php');
require_once($CFG->dirroot . '/question/tests/generator/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->libdir . '/questionlib.php');
\core\session\manager::set_user(get_admin());
// Initialise output first: the module generator refuses if creating an activity does it.
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/');
$PAGE->get_renderer('core');

[, $courseid, $qbankid] = $argv + [null, 0, 0];
if (!$courseid || !$qbankid) {
    cli_error('Usage: php question/type/graph/tools/samples.php <courseid> <qbankid>');
}
$qbankcm = get_coursemodule_from_instance('qbank', $qbankid, $courseid, false, MUST_EXIST);
$category = question_get_default_category(context_module::instance($qbankcm->id)->id, true);

$hints = [
    ['text' => '<p>Read the feedback, fix the parts that are wrong, then check again.</p>', 'format' => FORMAT_HTML],
    ['text' => '<p>Use "Enter coordinates as numbers" under the graph if dragging is fiddly.</p>', 'format' => FORMAT_HTML],
];
$p = fn($text) => ['text' => $text, 'format' => FORMAT_HTML];

$questions = [
    [
        'name' => 'Graph 1: Plot a straight line',
        'text' => '<p>Plot two different points on the line <strong>y = 2x − 3</strong>.</p>'
            . '<p>Drag A and B from the tray onto the graph, or type their coordinates in the table under it.</p>',
        'general' => '<p>Every point (x, 2x − 3) is on the line, for example (0, −3), (1, −1) and (2, 1).</p>',
        'elements' => [
            ['kind' => 'point', 'id' => 'a', 'label' => 'A', 'answer' => [0, -3]],
            ['kind' => 'point', 'id' => 'b', 'label' => 'B', 'answer' => [2, 1]],
        ],
        'rules' => [
            ['point_on_function', ['element' => 'a', 'expr' => '2*x - 3'], 0.4,
                'A is not on y = 2x − 3. Choose an x, work out 2x − 3, and use that as y.'],
            ['point_on_function', ['element' => 'b', 'expr' => '2*x - 3'], 0.4,
                'B is not on y = 2x − 3. Choose an x, work out 2x − 3, and use that as y.'],
            ['expression', ['expr' => 'a_x != b_x', 'elements' => ['a', 'b']], 0.2,
                'A and B should be two different points.'],
        ],
    ],
    [
        'name' => 'Graph 2: Roots of a quadratic',
        'text' => '<p>The graph shows <strong>y = x² − x − 6</strong>.</p>'
            . '<p>Mark every point where the curve crosses the x-axis. Use "Add point" for each one.</p>',
        'general' => '<p>x² − x − 6 = (x + 2)(x − 3), so y = 0 when x = −2 or x = 3.</p>',
        'elements' => [
            ['kind' => 'function', 'id' => 'f', 'expr' => 'x^2 - x - 6'],
            ['kind' => 'pointset', 'id' => 's', 'label' => 'R', 'min' => 0, 'max' => 4, 'answer' => [[-2, 0], [3, 0]]],
        ],
        'rules' => [
            ['points_unordered', ['element' => 's', 'targets' => [[-2, 0], [3, 0]]], 1.0,
                'Look for every place where the curve meets the x-axis (y = 0). There are two, and only two.'],
        ],
    ],
    [
        'name' => 'Graph 3: Draw a line from its equation',
        'text' => '<p>Drag the two handles of the line so that it shows <strong>y = −½x + 2</strong>.</p>',
        'general' => '<p>The line crosses the y-axis at (0, 2), and goes down 1 for every 2 across, '
            . 'so it also passes through (2, 1) and (4, 0).</p>',
        'elements' => [
            ['kind' => 'line', 'id' => 'l', 'label' => 'L', 'style' => 'line',
                'start' => [[-6, -6], [-2, -6]], 'answer' => [[0, 2], [4, 0]]],
        ],
        'rules' => [
            ['expression', ['expr' => 'abs(l_c - 2) < 0.01', 'elements' => ['l']], 0.5,
                'The line should cross the y-axis at (0, 2).'],
            ['expression', ['expr' => 'abs(l_m + 0.5) < 0.01', 'elements' => ['l']], 0.5,
                'The gradient should be −½: down 1 for every 2 across.'],
        ],
    ],
    [
        'name' => 'Graph 4: Find the vertex (random)',
        'text' => '<p>The graph shows <strong>y = (x − {h})² + {k}</strong>.</p><p>Mark its vertex (turning point) V.</p>',
        'general' => '<p>The vertex of y = (x − h)² + k is at (h, k), here ({h}, {k}).</p>',
        'variables' => "h = [1, 4]\nk = [1, 5]",
        'numvariants' => 12,
        'elements' => [
            ['kind' => 'function', 'id' => 'f', 'expr' => '(x - h)^2 + k'],
            ['kind' => 'point', 'id' => 'v', 'label' => 'V', 'answer' => ['h', 'k']],
        ],
        'rules' => [
            ['point_at', ['element' => 'v', 'x' => 'h', 'y' => 'k'], 1.0,
                'The vertex is the lowest point of the curve. For y = (x − h)² + k it is at (h, k).'],
        ],
    ],
    [
        'name' => 'Graph 5: Line of best fit',
        'text' => '<p>The scatter graph shows nine measurements.</p>'
            . '<p>Drag the handles of the line to make a good line of best fit.</p>',
        'general' => '<p>A good line follows the trend, with about as many points above it as below. '
            . 'Here it goes through about (0, 1) and (4, 3): gradient about ½, y-intercept about 1.</p>',
        'elements' => array_merge(
            array_map(
                fn($i, $p) => ['kind' => 'fixedpoint', 'id' => 'q' . ($i + 1), 'at' => $p],
                array_keys($pts = [[-8, -3], [-6, -1.5], [-4, -1.5], [-2, 0.5], [0, 1], [2, 1.5], [4, 3.5], [6, 4], [8, 5]]),
                $pts
            ),
            [['kind' => 'line', 'id' => 'l', 'label' => 'L', 'style' => 'line',
                'start' => [[-8, 8], [-4, 8]], 'answer' => [[0, 1], [4, 3]]]]
        ),
        'rules' => [
            ['expression', ['expr' => 'abs(l_m - 0.5) <= 0.2', 'elements' => ['l']], 0.5,
                'Your line is too steep or too shallow: it should rise about 1 for every 2 across.'],
            ['expression', ['expr' => 'abs(l_c - 1) <= 1', 'elements' => ['l']], 0.5,
                'Your line is too high or too low: it should cross the y-axis near (0, 1).'],
        ],
    ],
];

$qgen = (new testing_data_generator())->get_plugin_generator('core_question');
$created = [];
foreach ($questions as $q) {
    $overrides = [
        'category' => $category->id,
        'name' => $q['name'],
        'questiontext' => $p($q['text']),
        'generalfeedback' => $p($q['general']),
        'variables' => $q['variables'] ?? '',
        'variantcondition' => '',
        'numvariants' => $q['numvariants'] ?? 1,
        'elementsjson' => json_encode($q['elements']),
        'ruletype' => [], 'ruleconfig' => [], 'rulefraction' => [], 'rulefeedback' => [],
        'hint' => $hints, 'hintshownumcorrect' => [1, 1], 'hintclearwrong' => [1, 1],
        'penalty' => 0.3333333,
    ];
    $rules = [];
    foreach ($q['rules'] as $i => [$type, $config, $fraction, $feedback]) {
        $overrides['ruletype'][$i] = $type;
        $overrides['ruleconfig'][$i] = json_encode($config);
        $overrides['rulefraction'][$i] = $fraction;
        $overrides['rulefeedback'][$i] = $p('<p>' . $feedback . '</p>');
        $rules[$i] = ['type' => $type, 'config' => $config, 'fraction' => $fraction];
    }
    // The generator merges arrays index by index with its own example question, which has
    // two rules: blank any rows this question does not use, or they are kept.
    for ($i = count($q['rules']); $i < 2; $i++) {
        $overrides['ruletype'][$i] = '';
        $overrides['ruleconfig'][$i] = '';
        $overrides['rulefraction'][$i] = 0;
        $overrides['rulefeedback'][$i] = $p('');
    }
    // Same checks as saving the form.
    $def = \qtype_graph\local\definition::build(
        [],
        $overrides['variables'],
        '',
        $overrides['numvariants'],
        $overrides['elementsjson'],
        $rules
    );
    $def->check_variants();
    if ($def->errors) {
        echo "ERRORS in {$q['name']}: ", json_encode($def->errors), "\n";
        exit(1);
    }
    $saved = $qgen->create_question('graph', 'twopoints', $overrides);
    $created[] = $saved->id;
    echo "question {$saved->id}: {$q['name']}\n";
}

$gen = new testing_data_generator();
$quiz = $gen->create_module('quiz', [
    'course' => $courseid,
    'name' => 'Graph question examples',
    'intro' => '<p>Five examples of the graph question type: plotting points, marking roots, '
        . 'drawing a line, a question with random variants, and a line of best fit.</p>',
    'introformat' => FORMAT_HTML,
    'preferredbehaviour' => 'interactive',
    'questionsperpage' => 1,
    'grade' => 10,
    'sumgrades' => 0,
]);
foreach ($created as $i => $questionid) {
    quiz_add_quiz_question($questionid, $quiz, $i + 1);
}
\mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
echo "quiz {$quiz->id} cmid {$quiz->cmid}\n";
