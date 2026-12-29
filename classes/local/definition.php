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

namespace qtype_graph\local;

use qtype_graph\local\element\element;
use qtype_graph\local\rule\rule;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/graph/question.php');

/**
 * A question definition built from raw editing-form values.
 *
 * Shared by the form validation and the editor preview service, so both
 * report the same problems. Errors are keyed by form field name, e.g.
 * 'elementsjson' or 'ruleconfig[2]'.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class definition {
    /** @var array form field => error message. */
    public array $errors = [];

    /** @var array|null normalised board, null if invalid. */
    public ?array $board = null;

    /** @var element[] id => element. */
    public array $elements = [];

    /** @var rule[] form row number => rule. */
    public array $rules = [];

    /** @var array variant datasets, list of name => value. */
    public array $datasets = [[]];

    /**
     * Build from raw values. Problems go in $errors; as much as possible is
     * still built, so a preview can draw what is valid.
     *
     * @param array $boardconfig board settings as entered.
     * @param string $variables variable definitions.
     * @param string $condition variant condition.
     * @param int $numvariants number of variants wanted.
     * @param string $elementsjson elements JSON.
     * @param array $rules form row number => ['type' => string, 'config' => array|null, 'fraction' => float].
     * @param array|null $datasets datasets to use instead of generating them (stored variants).
     * @param int|null $seed seed for repeatable generation, or null for random.
     * @return definition
     */
    public static function build(
        array $boardconfig,
        string $variables,
        string $condition,
        int $numvariants,
        string $elementsjson,
        array $rules,
        ?array $datasets = null,
        ?int $seed = null
    ): definition {
        $def = new definition();

        try {
            $def->board = board::normalise($boardconfig);
        } catch (\moodle_exception $e) {
            $def->errors['xmin'] = $e->getMessage();
        }

        if ($numvariants < 1 || $numvariants > variants::MAX_VARIANTS) {
            $def->errors['numvariants'] = get_string('errornumvariants', 'qtype_graph', variants::MAX_VARIANTS);
        }
        if ($datasets) {
            $def->datasets = $datasets;
        } else {
            try {
                $def->datasets = variants::generate(variants::parse($variables), $numvariants, $condition, $seed);
            } catch (\moodle_exception $e) {
                $def->errors['variables'] = $e->getMessage();
            }
        }

        $configs = json_decode($elementsjson, true);
        if (!is_array($configs) || !array_is_list($configs)) {
            $def->errors['elementsjson'] = get_string('errorjson', 'qtype_graph', json_last_error_msg());
            return $def;
        }
        try {
            foreach ($configs as $config) {
                $element = element::create(is_array($config) ? $config : []);
                if (isset($def->elements[$element->id])) {
                    throw new invalid_config_exception('errorelementduplicate', $element->id);
                }
                $def->elements[$element->id] = $element;
            }
        } catch (\moodle_exception $e) {
            $def->errors['elementsjson'] = $e->getMessage();
            return $def;
        }
        // Each board type allows some element kinds only.
        $allowed = board::KINDS[$def->board['type'] ?? 'cartesian'] ?? [];
        foreach ($def->elements as $element) {
            if ($def->board && !in_array($element->kind(), $allowed, true)) {
                $def->errors['elementsjson'] = get_string('errorelementboard', 'qtype_graph', (object) [
                    'id' => $element->id,
                    'kind' => get_string('kind_' . $element->kind(), 'qtype_graph'),
                    'board' => get_string('boardtype_' . $def->board['type'], 'qtype_graph'),
                ]);
                return $def;
            }
        }
        // A bar chart has exactly one set of bars, which carries the categories.
        if (
            ($def->board['type'] ?? '') === 'bar'
                && count(array_filter($def->elements, fn($e) => $e->kind() === 'bars')) !== 1
        ) {
            $def->errors['elementsjson'] = get_string('errorbarsone', 'qtype_graph');
            return $def;
        }
        if (!array_filter($def->elements, fn($e) => $e->is_interactive())) {
            $def->errors['elementsjson'] = get_string('errornointeractive', 'qtype_graph');
        }

        $total = 0;
        foreach ($rules as $i => $data) {
            if (!is_array($data['config'])) {
                $def->errors["ruleconfig[$i]"] = get_string('errorjson', 'qtype_graph', json_last_error_msg());
                continue;
            }
            try {
                $rule = rule::create($data['type'], $data['config'], $def->elements);
                $rule->fraction = (float) $data['fraction'];
                $def->rules[$i] = $rule;
                $total += max(0, $rule->fraction);
            } catch (\moodle_exception $e) {
                $def->errors["ruleconfig[$i]"] = $e->getMessage();
            }
        }
        if (!$rules) {
            $def->errors['ruletype[0]'] = get_string('errornorules', 'qtype_graph');
        } else if ($def->rules && count($def->rules) === count($rules) && abs($total - 1) > 1e-6) {
            $first = array_key_first($rules);
            $def->errors["rulefraction[$first]"] = get_string('errorfractionsum', 'qtype_graph', format_float($total * 100, 2));
        }
        return $def;
    }

    /**
     * An in-memory question for one variant.
     *
     * @param int $variant variant number, from 1.
     * @return \qtype_graph_question
     */
    public function question(int $variant = 1): \qtype_graph_question {
        $question = new \qtype_graph_question();
        $question->board = $this->board ?? board::DEFAULTS;
        $question->elements = $this->elements;
        $question->rules = array_values($this->rules);
        $question->variants = array_combine(range(1, count($this->datasets)), array_values($this->datasets));
        $question->vars = $question->variants[$variant] ?? $question->variants[1];
        $question->penalty = 0;
        return $question;
    }

    /**
     * Check variants evaluate and that a complete model answer scores 100%.
     *
     * @param int[]|null $only variant numbers to check, or null for all.
     */
    public function check_variants(?array $only = null): void {
        if ($this->errors || !$this->board) {
            return;
        }
        foreach ($this->datasets as $i => $vars) {
            $variant = $i + 1;
            if ($only !== null && !in_array($variant, $only)) {
                continue;
            }
            $question = $this->question($variant);
            $ev = new evaluator($vars);
            try {
                foreach ($this->elements as $element) {
                    $element->export_for_js($ev, $this->board);
                    $element->model_value($ev);
                }
            } catch (\moodle_exception $e) {
                $this->errors['elementsjson'] = get_string(
                    'errorinvariant',
                    'qtype_graph',
                    (object) ['vars' => json_encode($vars), 'error' => $e->getMessage()]
                );
                return;
            }
            $hasmodel = !array_filter($question->interactive_elements(), fn($e) => $e->model_value($ev) === null);
            if ($hasmodel) {
                [$fraction] = $question->grade_response($question->get_correct_response());
                if ($fraction < 1 - 1e-6) {
                    $this->errors['elementsjson'] = get_string(
                        'errormodelanswer',
                        'qtype_graph',
                        (object) ['vars' => json_encode($vars), 'score' => format_float($fraction * 100, 2)]
                    );
                    return;
                }
            }
        }
    }
}
