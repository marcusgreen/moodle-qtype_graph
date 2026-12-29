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
 * Test helper for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_graph\local\board;
use qtype_graph\local\element\element;
use qtype_graph\local\rule\rule;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/graph/question.php');

/**
 * Test helper for the graph question type.
 *
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graph_test_helper extends question_test_helper {
    #[\Override]
    public function get_test_questions() {
        return ['twopoints', 'variant', 'roots', 'inequality', 'bars'];
    }

    /**
     * Elements and rules for each test question.
     *
     * @param string $which test question name.
     * @return array [elements json list, rules list, variables, numvariants, board settings].
     */
    protected static function definition(string $which): array {
        switch ($which) {
            case 'twopoints':
                return [
                    [
                        ['kind' => 'function', 'id' => 'f', 'expr' => 'x^2'],
                        ['kind' => 'point', 'id' => 'a', 'label' => 'A', 'answer' => [0, -3]],
                        ['kind' => 'point', 'id' => 'b', 'label' => 'B', 'answer' => [2, 1]],
                    ],
                    [
                        ['type' => 'point_on_function', 'config' => ['element' => 'a', 'expr' => '2*x - 3'],
                            'fraction' => 0.5, 'feedback' => 'A is not on the line.'],
                        ['type' => 'point_on_function', 'config' => ['element' => 'b', 'expr' => '2*x - 3'],
                            'fraction' => 0.5, 'feedback' => 'B is not on the line.'],
                    ],
                    '',
                    1,
                ];
            case 'variant':
                return [
                    [['kind' => 'point', 'id' => 'p', 'label' => 'P', 'answer' => ['a', 2]]],
                    [['type' => 'point_at', 'config' => ['element' => 'p', 'x' => 'a', 'y' => 2],
                        'fraction' => 1, 'feedback' => '']],
                    "a = [1, 3]",
                    3,
                ];
            case 'roots':
                return [
                    [
                        ['kind' => 'function', 'id' => 'f', 'expr' => 'x^2 - 4'],
                        ['kind' => 'pointset', 'id' => 's', 'label' => 'R', 'min' => 0, 'max' => 4,
                            'answer' => [[-2, 0], [2, 0]]],
                    ],
                    [['type' => 'points_unordered', 'config' => ['element' => 's', 'targets' => [[-2, 0], [2, 0]]],
                        'fraction' => 1, 'feedback' => 'Mark both roots.']],
                    '',
                    1,
                ];
            case 'inequality':
                return [
                    [['kind' => 'interval', 'id' => 'i', 'label' => 'I', 'answer' => [[-2, 'open'], [3, 'closed']]]],
                    [['type' => 'interval_matches', 'config' => ['element' => 'i', 'from' => -2, 'from_closed' => false,
                        'to' => 3, 'to_closed' => true], 'fraction' => 1, 'feedback' => 'Show -2 < x <= 3.']],
                    '',
                    1,
                    ['type' => 'numberline', 'xmin' => -5, 'xmax' => 5],
                ];
            case 'bars':
                // Monday is given; students set the other three days, marked bar by bar.
                return [
                    [['kind' => 'bars', 'id' => 'b', 'label' => 'Visits', 'categories' => ['Mon', 'Tue', 'Wed', 'Thu'],
                        'start' => [5, 0, 0, 0], 'fixed' => [0], 'answer' => [5, 3, 7, 2]]],
                    [
                        ['type' => 'bar_heights', 'config' => ['element' => 'b', 'heights' => [null, 3, null, null]],
                            'fraction' => 0.5, 'feedback' => 'Check Tuesday.'],
                        ['type' => 'bar_heights', 'config' => ['element' => 'b', 'heights' => [null, null, 7, null]],
                            'fraction' => 0.25, 'feedback' => 'Check Wednesday.'],
                        ['type' => 'bar_heights', 'config' => ['element' => 'b', 'heights' => [null, null, null, 2]],
                            'fraction' => 0.25, 'feedback' => 'Check Thursday.'],
                    ],
                    '',
                    1,
                    ['type' => 'bar', 'ymin' => 0, 'ymax' => 10],
                ];
        }
        throw new coding_exception('Unknown test question ' . $which);
    }

    /**
     * Build a question object.
     *
     * @param string $which test question name.
     * @return qtype_graph_question
     */
    protected function make(string $which): qtype_graph_question {
        question_bank::load_question_definition_classes('graph');
        [$elementconfigs, $ruledefs, $variables, , $board] = self::definition($which) + [4 => []];
        $q = new qtype_graph_question();
        test_question_maker::initialise_a_question($q);
        $q->qtype = question_bank::get_qtype('graph');
        $q->name = 'Graph ' . $which;
        $q->questiontext = 'Answer on the graph.';
        $q->generalfeedback = '';
        test_question_maker::set_standard_combined_feedback_fields($q);
        $q->board = board::normalise($board);
        $q->boardtype = $q->board['type'];
        foreach ($elementconfigs as $config) {
            $element = element::create($config);
            $q->elements[$element->id] = $element;
        }
        foreach ($ruledefs as $i => $def) {
            $rule = rule::create($def['type'], $def['config'], $q->elements);
            $rule->id = $i + 1;
            $rule->fraction = $def['fraction'];
            $rule->feedback = $def['feedback'];
            $q->rules[] = $rule;
        }
        if ($variables !== '') {
            $q->variants = [1 => ['a' => 1], 2 => ['a' => 2], 3 => ['a' => 3]];
        }
        $q->hints = [
            new question_hint_with_parts(1, 'Hint 1.', FORMAT_HTML, true, true),
            new question_hint_with_parts(2, 'Hint 2.', FORMAT_HTML, true, true),
        ];
        return $q;
    }

    /**
     * Two points on y = 2x - 3.
     *
     * @return qtype_graph_question
     */
    public function make_graph_question_twopoints(): qtype_graph_question {
        return $this->make('twopoints');
    }

    /**
     * Point at (a, 2) with three variants.
     *
     * @return qtype_graph_question
     */
    public function make_graph_question_variant(): qtype_graph_question {
        return $this->make('variant');
    }

    /**
     * Variable-count point set marking the roots of x^2 - 4.
     *
     * @return qtype_graph_question
     */
    public function make_graph_question_roots(): qtype_graph_question {
        return $this->make('roots');
    }

    /**
     * Form data for a test question.
     *
     * @param string $which test question name.
     * @return stdClass
     */
    protected static function form_data(string $which): stdClass {
        [$elementconfigs, $ruledefs, $variables, $numvariants, $board] = self::definition($which) + [4 => []];
        $form = (object) [
            'name' => 'Graph ' . $which,
            'questiontext' => ['text' => 'Answer on the graph.', 'format' => FORMAT_HTML],
            'generalfeedback' => ['text' => '', 'format' => FORMAT_HTML],
            'defaultmark' => 1,
            'penalty' => 0.3333333,
            'boardtype' => 'cartesian',
            'renderer' => '',
            'variables' => $variables,
            'variantcondition' => '',
            'numvariants' => $numvariants,
            'elementsjson' => json_encode($elementconfigs),
            'ruletype' => [],
            'ruleconfig' => [],
            'rulefraction' => [],
            'rulefeedback' => [],
            'shownumcorrect' => 1,
            'hint' => [
                ['text' => 'Hint 1.', 'format' => FORMAT_HTML],
                ['text' => 'Hint 2.', 'format' => FORMAT_HTML],
            ],
            'hintshownumcorrect' => [1, 1],
            'hintclearwrong' => [1, 1],
        ];
        foreach (array_diff_key($board + board::DEFAULTS, ['type' => 1]) as $key => $value) {
            $form->$key = $value;
        }
        $form->boardtype = $board['type'] ?? 'cartesian';
        foreach ($ruledefs as $i => $def) {
            $form->ruletype[$i] = $def['type'];
            $form->ruleconfig[$i] = json_encode($def['config']);
            $form->rulefraction[$i] = $def['fraction'];
            $form->rulefeedback[$i] = ['text' => $def['feedback'], 'format' => FORMAT_HTML];
        }
        test_question_maker::set_standard_combined_feedback_form_data($form);
        return $form;
    }

    /**
     * Form data for the twopoints question.
     *
     * @return stdClass
     */
    public function get_graph_question_form_data_twopoints(): stdClass {
        return self::form_data('twopoints');
    }

    /**
     * Form data for the variant question.
     *
     * @return stdClass
     */
    public function get_graph_question_form_data_variant(): stdClass {
        return self::form_data('variant');
    }

    /**
     * Form data for the roots question.
     *
     * @return stdClass
     */
    public function get_graph_question_form_data_roots(): stdClass {
        return self::form_data('roots');
    }

    /**
     * An interval -2 < x <= 3 on a number line.
     *
     * @return qtype_graph_question
     */
    public function make_graph_question_inequality(): qtype_graph_question {
        return $this->make('inequality');
    }

    /**
     * Form data for the inequality question.
     *
     * @return stdClass
     */
    public function get_graph_question_form_data_inequality(): stdClass {
        return self::form_data('inequality');
    }

    /**
     * Bar chart with one fixed bar and three to set.
     *
     * @return qtype_graph_question
     */
    public function make_graph_question_bars(): qtype_graph_question {
        return $this->make('bars');
    }

    /**
     * Form data for the bar chart question.
     *
     * @return stdClass
     */
    public function get_graph_question_form_data_bars(): stdClass {
        return self::form_data('bars');
    }
}
