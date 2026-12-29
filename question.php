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
 * Graph question definition class.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_graph\local\board;
use qtype_graph\local\element\element;
use qtype_graph\local\evaluator;
use qtype_graph\local\rule\rule;
use qtype_graph\local\variants;

/**
 * Represents a graph question.
 *
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graph_question extends question_graded_automatically_with_countback {
    /** @var string board type. */
    public $boardtype = 'cartesian';

    /** @var array normalised board settings. */
    public $board = board::DEFAULTS;

    /** @var string renderer override, '' for site default. */
    public $renderer = '';

    /** @var element[] id => element, in display order. */
    public $elements = [];

    /** @var rule[] rule number => rule. */
    public $rules = [];

    /** @var array variant number (from 1) => name => value. */
    public $variants = [1 => []];

    /** @var array variable values for this attempt. */
    public $vars = [];

    /** @var bool show number of correct parts. */
    public $shownumcorrect = false;

    /** @var string feedback for any correct response. */
    public $correctfeedback;
    /** @var int format of $correctfeedback. */
    public $correctfeedbackformat;
    /** @var string feedback for any partially correct response. */
    public $partiallycorrectfeedback;
    /** @var int format of $partiallycorrectfeedback. */
    public $partiallycorrectfeedbackformat;
    /** @var string feedback for any incorrect response. */
    public $incorrectfeedback;
    /** @var int format of $incorrectfeedback. */
    public $incorrectfeedbackformat;

    #[\Override]
    public function get_num_variants() {
        return max(1, count($this->variants));
    }

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        $this->vars = $this->variants[$variant] ?? reset($this->variants) ?: [];
        $step->set_qt_var('_vars', json_encode($this->vars));
    }

    #[\Override]
    public function apply_attempt_state(question_attempt_step $step) {
        $vars = json_decode($step->get_qt_var('_vars') ?? '[]', true);
        $this->vars = is_array($vars) ? $vars : [];
    }

    #[\Override]
    public function format_text($text, $format, $qa, $component, $filearea, $itemid, $clean = false) {
        return parent::format_text(
            variants::substitute((string) $text, $this->vars),
            $format,
            $qa,
            $component,
            $filearea,
            $itemid,
            $clean
        );
    }

    /**
     * Evaluator holding this attempt's variables.
     *
     * @return evaluator
     */
    public function evaluator(): evaluator {
        return new evaluator($this->vars);
    }

    /**
     * Interactive elements only.
     *
     * @return element[]
     */
    public function interactive_elements(): array {
        return array_filter($this->elements, fn($e) => $e->is_interactive());
    }

    #[\Override]
    public function get_expected_data() {
        $expected = [];
        foreach ($this->interactive_elements() as $element) {
            $expected += $element->response_fields();
        }
        return $expected;
    }

    /**
     * Element values from a response.
     *
     * @param array $response the response.
     * @return array id => value, null where the element has no value.
     */
    public function values(array $response): array {
        $ev = $this->evaluator();
        $values = [];
        foreach ($this->interactive_elements() as $id => $element) {
            $values[$id] = $element->read($response, $ev);
        }
        return $values;
    }

    #[\Override]
    public function get_correct_response() {
        $ev = $this->evaluator();
        $response = [];
        foreach ($this->interactive_elements() as $element) {
            $response += $element->to_response($element->model_value($ev));
        }
        return $response;
    }

    #[\Override]
    public function is_complete_response(array $response) {
        foreach ($this->values($response) as $value) {
            if ($value === null) {
                return false;
            }
        }
        return true;
    }

    #[\Override]
    public function is_gradable_response(array $response) {
        foreach ($this->values($response) as $value) {
            if ($value !== null) {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function get_validation_error(array $response) {
        if ($this->is_complete_response($response)) {
            return '';
        }
        return get_string('pleasecomplete', 'qtype_graph');
    }

    #[\Override]
    public function is_same_response(array $prevresponse, array $newresponse) {
        foreach (array_keys($this->get_expected_data()) as $key) {
            if (!question_utils::arrays_same_at_key_missing_is_blank($prevresponse, $newresponse, $key)) {
                return false;
            }
        }
        return true;
    }

    #[\Override]
    public function summarise_response(array $response) {
        $parts = [];
        $values = $this->values($response);
        foreach ($this->interactive_elements() as $id => $element) {
            if ($values[$id] !== null) {
                $parts[] = $element->summarise($values[$id]);
            }
        }
        return $parts ? implode('; ', $parts) : null;
    }

    /**
     * Run every rule against a response.
     *
     * @param array $response the response.
     * @return bool[] rule number => passed.
     */
    public function evaluate_rules(array $response): array {
        $values = $this->values($response);
        $vars = [];
        foreach ($this->interactive_elements() as $id => $element) {
            $vars += $element->expression_vars($values[$id]);
        }
        $ev = $this->evaluator()->with($vars);
        $defaulttol = board::default_tolerance($this->board);
        $results = [];
        foreach ($this->rules as $no => $rule) {
            try {
                $results[$no] = $rule->passes($values, $ev, $defaulttol);
            } catch (\qtype_graph\local\evaluation_exception $e) {
                $results[$no] = false;
            }
        }
        return $results;
    }

    /**
     * Grade from rule results.
     *
     * @param bool[] $results rule number => passed.
     * @return float 0..1.
     */
    protected function fraction_from_results(array $results): float {
        $fraction = 0.0;
        foreach ($results as $no => $passed) {
            if ($passed) {
                $fraction += $this->rules[$no]->fraction;
            }
        }
        return max(0.0, min(1.0, $fraction));
    }

    #[\Override]
    public function grade_response(array $response) {
        $fraction = $this->fraction_from_results($this->evaluate_rules($response));
        return [$fraction, question_state::graded_state_for_fraction($fraction)];
    }

    #[\Override]
    public function get_num_parts_right(array $response) {
        $results = $this->evaluate_rules($response);
        return [count(array_filter($results)), count($results)];
    }

    #[\Override]
    public function compute_final_grade($responses, $totaltries) {
        $fraction = 0.0;
        foreach ($this->rules as $no => $rule) {
            foreach ($responses as $try => $response) {
                $results = $this->evaluate_rules($response);
                if ($results[$no]) {
                    $fraction += $rule->fraction * max(0, 1 - $try * $this->penalty);
                    break;
                }
            }
        }
        return max(0.0, min(1.0, $fraction));
    }

    #[\Override]
    public function clear_wrong_from_response(array $response) {
        $results = $this->evaluate_rules($response);
        $keep = [];
        $clear = [];
        // Fields used by a rule that is met are kept, even if a failed rule uses them too.
        foreach ($results as $no => $passed) {
            foreach ($this->rules[$no]->field_names($this->elements) as $field) {
                if ($passed) {
                    $keep[$field] = true;
                } else {
                    $clear[$field] = true;
                }
            }
        }
        foreach (array_diff_key($clear, $keep) as $field => $notused) {
            unset($response[$field]);
        }
        return $response;
    }

    #[\Override]
    public function classify_response(array $response) {
        $classified = [];
        $results = $this->evaluate_rules($response);
        $summary = $this->summarise_response($response) ?? '';
        foreach ($results as $no => $passed) {
            if (!$this->is_gradable_response($response)) {
                $classified[$no] = question_classified_response::no_response();
                continue;
            }
            $classified[$no] = new question_classified_response(
                $passed ? 1 : 0,
                $summary,
                $passed ? $this->rules[$no]->fraction : 0
            );
        }
        return $classified;
    }

    /**
     * Data for the JavaScript board.
     *
     * @param bool $withmodel include the model answer, for review.
     * @return array
     */
    public function export_board(bool $withmodel): array {
        $ev = $this->evaluator();
        $elements = [];
        foreach ($this->elements as $element) {
            try {
                $data = $element->export_for_js($ev, $this->board);
                if ($withmodel && $element->is_interactive()) {
                    $data['model'] = $element->model_value($ev);
                }
            } catch (\qtype_graph\local\evaluation_exception $e) {
                // Skip anything the current variant cannot evaluate rather than break the page.
                continue;
            }
            $elements[] = $data;
        }
        return [
            'type' => $this->board['type'] ?? $this->boardtype,
            'board' => $this->board,
            'renderer' => $this->renderer ?: (get_config('qtype_graph', 'defaultrenderer') ?: 'svg'),
            'elements' => $elements,
        ];
    }

    #[\Override]
    public function check_file_access($qa, $options, $component, $filearea, $args, $forcedownload) {
        if (
            $component == 'question' && in_array(
                $filearea,
                ['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback']
            )
        ) {
            return $this->check_combined_feedback_file_access($qa, $options, $filearea, $args);
        } else if ($component == 'question' && $filearea == 'hint') {
            return $this->check_hint_file_access($qa, $options, $args);
        } else if ($component == 'qtype_graph' && $filearea == 'rulefeedback') {
            $ruleids = array_map(fn($r) => $r->id, $this->rules);
            return $options->feedback && in_array(reset($args), $ruleids);
        }
        return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
    }
}
