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
 * Editing form for the graph question type.
 *
 * Elements are edited on the board editor (amd/src/editor.js), which writes
 * the elementsjson field; the field itself stays available for direct editing.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_graph\local\board;
use qtype_graph\local\definition;
use qtype_graph\local\rule\rule;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/question/type/graph/questiontype.php');

/**
 * Graph question editing form.
 *
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graph_edit_form extends question_edit_form {
    /** Rule rows shown for a new question. */
    const RULES_START = 3;

    /** Rule rows added each time. */
    const RULES_ADD = 2;

    #[\Override]
    public function qtype() {
        return 'graph';
    }

    #[\Override]
    protected function definition_inner($mform) {
        global $PAGE;

        // Board.
        $mform->addElement('header', 'boardheader', get_string('board', 'qtype_graph'));
        $mform->setExpanded('boardheader');
        $mform->addElement(
            'select',
            'boardtype',
            get_string('boardtype', 'qtype_graph'),
            array_combine(board::TYPES, array_map(fn($t) => get_string('boardtype_' . $t, 'qtype_graph'), board::TYPES))
        );
        foreach (['xmin', 'xmax', 'ymin', 'ymax', 'xstep', 'ystep', 'snap'] as $field) {
            $mform->addElement('float', $field, get_string($field, 'qtype_graph'), ['size' => 6]);
            $mform->setDefault($field, board::DEFAULTS[$field]);
        }
        $mform->addHelpButton('snap', 'snap', 'qtype_graph');
        foreach (['xlabel', 'ylabel'] as $field) {
            $mform->addElement('text', $field, get_string($field, 'qtype_graph'), ['size' => 10]);
            $mform->setType($field, PARAM_TEXT);
            $mform->setDefault($field, board::DEFAULTS[$field]);
        }
        $mform->addElement('advcheckbox', 'grid', get_string('grid', 'qtype_graph'));
        $mform->setDefault('grid', 1);
        $mform->addElement('select', 'renderer', get_string('renderer', 'qtype_graph'), [
            '' => get_string('rendererdefault', 'qtype_graph'),
            'svg' => get_string('renderer_svg', 'qtype_graph'),
            'jsxgraph' => get_string('renderer_jsxgraph', 'qtype_graph'),
        ]);
        $mform->addHelpButton('renderer', 'renderer', 'qtype_graph');

        // Variables.
        $mform->addElement('header', 'variablesheader', get_string('variables', 'qtype_graph'));
        $mform->addElement(
            'textarea',
            'variables',
            get_string('variables', 'qtype_graph'),
            ['rows' => 5, 'cols' => 60, 'class' => 'text-monospace']
        );
        $mform->setType('variables', PARAM_RAW);
        $mform->addHelpButton('variables', 'variables', 'qtype_graph');
        $mform->addElement('text', 'variantcondition', get_string('variantcondition', 'qtype_graph'), ['size' => 40]);
        $mform->setType('variantcondition', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('variantcondition', 'variantcondition', 'qtype_graph');
        $mform->addElement('text', 'numvariants', get_string('numvariants', 'qtype_graph'), ['size' => 4]);
        $mform->setType('numvariants', PARAM_INT);
        $mform->setDefault('numvariants', 10);

        // Elements.
        $mform->addElement('header', 'elementsheader', get_string('elements', 'qtype_graph'));
        $mform->setExpanded('elementsheader');
        $mform->addElement(
            'textarea',
            'elementsjson',
            get_string('elementsjson', 'qtype_graph'),
            ['rows' => 14, 'cols' => 80, 'class' => 'text-monospace', 'spellcheck' => 'false']
        );
        $mform->setType('elementsjson', PARAM_RAW);
        $mform->addHelpButton('elementsjson', 'elementsjson', 'qtype_graph');
        $mform->setDefault('elementsjson', '[]');
        $mform->addElement(
            'static',
            'editor',
            get_string('editor', 'qtype_graph'),
            html_writer::div('', '', [
                'data-region' => 'qtype_graph-editor-root',
                'data-contextid' => $this->context->id,
                'data-questionid' => (int) ($this->question->id ?? 0),
                'data-aibackend' => $this->ai_backend_name(),
            ])
        );
        $mform->addHelpButton('editor', 'editor', 'qtype_graph');
        $PAGE->requires->js_call_amd('qtype_graph/editor', 'init');

        // Rules.
        $mform->addElement('header', 'rulesheader', get_string('rules', 'qtype_graph'));
        $mform->setExpanded('rulesheader');
        $types = ['' => get_string('choosedots')];
        foreach (array_keys(rule::TYPES) as $type) {
            $types[$type] = get_string('ruletype_' . $type, 'qtype_graph');
        }
        $repeated = [
            $mform->createElement('select', 'ruletype', get_string('ruleno', 'qtype_graph', '{no}'), $types),
            $mform->createElement(
                'textarea',
                'ruleconfig',
                get_string('ruleconfig', 'qtype_graph'),
                ['rows' => 3, 'cols' => 60, 'class' => 'text-monospace', 'spellcheck' => 'false']
            ),
            $mform->createElement(
                'select',
                'rulefraction',
                get_string('rulefraction', 'qtype_graph'),
                question_bank::fraction_options()
            ),
            $mform->createElement(
                'editor',
                'rulefeedback',
                get_string('rulefeedback', 'qtype_graph'),
                ['rows' => 2],
                $this->editoroptions
            ),
        ];
        $repeatoptions = [
            'ruleconfig' => ['type' => PARAM_RAW, 'helpbutton' => ['ruleconfig', 'qtype_graph']],
            'rulefraction' => ['default' => 0],
            'rulefeedback' => ['type' => PARAM_RAW],
        ];
        $count = max(self::RULES_START, count($this->question->options->rules ?? []) + 1);
        $this->repeat_elements(
            $repeated,
            $count,
            $repeatoptions,
            'norules',
            'addrules',
            self::RULES_ADD,
            get_string('addmorerules', 'qtype_graph'),
            true
        );

        $this->add_combined_feedback_fields(true);
        $this->add_interactive_settings(true, true);
    }

    /**
     * The AI system to draft with, if drafting is on and available to this user here.
     *
     * @return string backend name, or '' if not available.
     */
    protected function ai_backend_name(): string {
        if (!get_config('qtype_graph', 'aidraft')) {
            return '';
        }
        $backend = \qtype_graph\local\ai\backend::get();
        return $backend->get_unavailable_reason($this->context) === null ? $backend->get_name() : '';
    }

    #[\Override]
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        $question = $this->data_preprocessing_combined_feedback($question, true);
        $question = $this->data_preprocessing_hints($question, true, true);

        if (empty($question->options)) {
            return $question;
        }
        $options = $question->options;
        $question->boardtype = $options->boardtype;
        $board = board::normalise(['type' => $options->boardtype] + (json_decode($options->boardconfig ?? '', true) ?: []));
        foreach (array_diff_key($board, ['type' => 1]) as $key => $value) {
            $question->$key = $value;
        }
        $question->renderer = $options->renderer;
        $question->variables = $options->variables;
        $question->variantcondition = $options->variantcondition;
        $question->numvariants = $options->numvariants;

        $configs = [];
        foreach ($options->elements as $row) {
            $configs[] = ['kind' => $row->kind] + (json_decode($row->config, true) ?: []);
        }
        $question->elementsjson = json_encode($configs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        foreach (array_values($options->rules) as $i => $row) {
            $question->ruletype[$i] = $row->ruletype;
            $question->ruleconfig[$i] = json_encode(json_decode($row->config), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $question->rulefraction[$i] = 0 + $row->fraction;
            // The repeat default for rulefraction[$i] would win over this value; see the
            // same workaround for fraction in question_edit_form::data_preprocessing_answers().
            unset($this->_form->_defaultValues["rulefraction[{$i}]"]);
            $draftid = file_get_submitted_draft_itemid("rulefeedback[$i]");
            $question->rulefeedback[$i] = [
                'text' => file_prepare_draft_area(
                    $draftid,
                    $this->context->id,
                    'qtype_graph',
                    'rulefeedback',
                    $row->id,
                    $this->fileoptions,
                    $row->feedback
                ),
                'format' => $row->feedbackformat,
                'itemid' => $draftid,
            ];
        }
        return $question;
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $formdata = (object) $data;
        $definition = definition::build(
            qtype_graph::board_from_form($formdata),
            $data['variables'] ?? '',
            $data['variantcondition'] ?? '',
            (int) ($data['numvariants'] ?? 1),
            $data['elementsjson'] ?? '',
            qtype_graph::rules_from_form($formdata)
        );
        // Every variant must evaluate, and a complete model answer must score 100%.
        $definition->check_variants();
        return $errors + $definition->errors;
    }
}
