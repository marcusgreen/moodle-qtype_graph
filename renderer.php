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
 * Graph question renderer class.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_graph\local\element\element;

/**
 * Generates the output for graph questions.
 *
 * The coordinate inputs are the real response fields. They work without
 * JavaScript and give a non-drag way to answer; the board script keeps them
 * in sync with the drawing.
 *
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graph_renderer extends qtype_with_combined_feedback_renderer {
    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_graph_question $question */
        $question = $qa->get_question();
        $response = $qa->get_last_qt_data();
        $containerid = $qa->get_outer_question_div_unique_id() . '_graph';

        $elements = [];
        foreach ($question->interactive_elements() as $element) {
            $elements[] = $this->element_context($qa, $element, $options);
        }
        $config = $question->export_board($options->rightanswer && $options->correctness);
        $config['readonly'] = (bool) $options->readonly;

        $context = [
            'id' => $containerid,
            'questiontext' => $question->format_questiontext($qa),
            'config' => json_encode($config),
            'readonly' => (bool) $options->readonly,
            'elements' => $elements,
        ];
        $output = $this->render_from_template('qtype_graph/question', $context);

        if ($qa->get_state() == question_state::$invalid) {
            $output .= html_writer::div($question->get_validation_error($response), 'validationerror');
        }
        $this->page->requires->js_call_amd('qtype_graph/question', 'init', [$containerid]);
        return $output;
    }

    /**
     * Template context for one interactive element's coordinate inputs.
     *
     * @param question_attempt $qa the attempt.
     * @param element $element the element.
     * @param question_display_options $options display options.
     * @return array
     */
    protected function element_context(question_attempt $qa, element $element, question_display_options $options): array {
        $field = function (string $name) use ($qa): array {
            return [
                'field' => $name,
                'name' => $qa->get_qt_field_name($name),
                'id' => str_replace(':', '_', $qa->get_qt_field_name($name)),
                'value' => (string) $qa->get_last_qt_var($name, ''),
            ];
        };
        $label = $element->display_name();
        // On a number line there is only x: y is a hidden 0, so the table works without JavaScript.
        $oned = ($qa->get_question()->board['type'] ?? 'cartesian') === 'numberline';
        $y = function (string $name) use ($field, $oned): array {
            $y = $field($name);
            return $oned ? ['yhidden' => ['value' => $y['value'] === '' ? '0' : $y['value']] + $y] : ['y' => $y];
        };
        $context = ['id' => $element->id, 'kind' => $element->kind(), 'label' => $label, 'rows' => [],
            'oned' => $oned, 'hasends' => $element->kind() === 'interval'];
        switch ($element->kind()) {
            case 'bars':
                // One height per category. Fixed bars show their height as text.
                $context['oned'] = true;
                $context['label'] = $label === $element->id ? get_string('kind_bars', 'qtype_graph') : $label;
                $start = $element->export_for_js($qa->get_question()->evaluator(), $qa->get_question()->board)['start'];
                $movable = $element->movable();
                foreach ($element->categories() as $i => $name) {
                    $row = ['label' => $name];
                    if (in_array($i, $movable, true)) {
                        $row['value'] = $field($element->id . '_y' . $i);
                    } else {
                        $row['fixedvalue'] = format_float($start[$i], -1);
                    }
                    $context['rows'][] = $row;
                }
                break;
            case 'point':
                $context['rows'][] = ['label' => $label, 'x' => $field($element->id . '_x')] + $y($element->id . '_y');
                break;
            case 'interval':
                foreach ([0, 1] as $i) {
                    $end = $field($element->id . '_e' . $i);
                    $end['options'] = array_map(fn($type) => [
                        'value' => $type,
                        'label' => get_string('intervalend_' . $type, 'qtype_graph'),
                        'selected' => $end['value'] === $type,
                    ], \qtype_graph\local\element\interval::ENDS);
                    $context['rows'][] = [
                        'label' => get_string('handle', 'qtype_graph', (object) ['label' => $label, 'no' => $i + 1]),
                        'x' => $field($element->id . '_x' . $i),
                        'end' => $end,
                    ];
                }
                break;
            case 'line':
                foreach ([0, 1] as $i) {
                    $context['rows'][] = [
                        'label' => get_string('handle', 'qtype_graph', (object) ['label' => $label, 'no' => $i + 1]),
                        'x' => $field($element->id . '_x' . $i),
                        'y' => $field($element->id . '_y' . $i),
                    ];
                }
                break;
            case 'pointset':
                $context['count'] = $field($element->id . '_n') + ['min' => $element->min(), 'max' => $element->max()];
                for ($i = 0; $i < $element->max(); $i++) {
                    $context['rows'][] = [
                        'label' => $label . ($i + 1),
                        'x' => $field($element->id . '_x' . $i),
                    ] + $y($element->id . '_y' . $i);
                }
                break;
        }
        return $context;
    }

    #[\Override]
    public function specific_feedback(question_attempt $qa) {
        /** @var qtype_graph_question $question */
        $question = $qa->get_question();
        $response = $qa->get_last_qt_data();
        $items = [];
        if ($question->is_gradable_response($response)) {
            foreach ($question->evaluate_rules($response) as $no => $passed) {
                $rule = $question->rules[$no];
                if (!$passed && trim($rule->feedback) !== '') {
                    $items[] = $question->format_text(
                        $rule->feedback,
                        $rule->feedbackformat,
                        $qa,
                        'qtype_graph',
                        'rulefeedback',
                        $rule->id
                    );
                }
            }
        }
        $output = $items ? html_writer::alist($items, ['class' => 'qtype_graph-rulefeedback']) : '';
        return $output . $this->combined_feedback($qa);
    }

    #[\Override]
    public function correct_response(question_attempt $qa) {
        /** @var qtype_graph_question $question */
        $question = $qa->get_question();
        $summary = $question->summarise_response($question->get_correct_response());
        if ($summary === null) {
            return '';
        }
        return get_string('correctansweris', 'qtype_graph', s($summary));
    }
}
