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
 * Question type class for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_graph\local\board;
use qtype_graph\local\element\element;
use qtype_graph\local\rule\rule;
use qtype_graph\local\variants;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/question/type/graph/question.php');

/**
 * The graph question type.
 *
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graph extends question_type {
    /** Board settings that are edited as separate form fields. */
    const BOARD_FIELDS = ['xmin', 'xmax', 'ymin', 'ymax', 'xstep', 'ystep', 'snap', 'xlabel', 'ylabel', 'grid'];

    /**
     * Build board config from form data.
     *
     * @param object $formdata form data.
     * @return array
     */
    public static function board_from_form($formdata): array {
        $config = ['type' => $formdata->boardtype ?? 'cartesian'];
        foreach (self::BOARD_FIELDS as $field) {
            if (isset($formdata->$field)) {
                $config[$field] = $formdata->$field;
            }
        }
        return $config;
    }

    /**
     * Rows of rule data from form data, skipping blank rows.
     *
     * @param object $formdata form data.
     * @return array rule number => [type, config array, fraction, feedback editor array].
     */
    public static function rules_from_form($formdata): array {
        $rules = [];
        foreach ($formdata->ruletype ?? [] as $i => $type) {
            if ($type === '' || $type === null) {
                continue;
            }
            $rules[$i] = [
                'type' => $type,
                'config' => json_decode($formdata->ruleconfig[$i] ?? '', true),
                'fraction' => (float) ($formdata->rulefraction[$i] ?? 0),
                'feedback' => $formdata->rulefeedback[$i] ?? ['text' => '', 'format' => FORMAT_HTML],
            ];
        }
        return $rules;
    }

    #[\Override]
    public function save_question_options($formdata) {
        global $DB;
        $context = $formdata->context;

        $options = $DB->get_record('qtype_graph_options', ['questionid' => $formdata->id]);
        $oldvariantkey = null;
        if ($options) {
            $oldvariantkey = [$options->variables, $options->variantcondition, (int) $options->numvariants];
        } else {
            $options = (object) [
                'questionid' => $formdata->id,
                'correctfeedback' => '',
                'partiallycorrectfeedback' => '',
                'incorrectfeedback' => '',
            ];
            $options->id = $DB->insert_record('qtype_graph_options', $options);
        }
        $board = board::normalise(self::board_from_form($formdata));
        $options->boardtype = $board['type'];
        $options->boardconfig = json_encode($board);
        $options->renderer = $formdata->renderer ?? '';
        $options->variables = $formdata->variables ?? '';
        $options->variantcondition = $formdata->variantcondition ?? '';
        $options->numvariants = max(1, min((int) ($formdata->numvariants ?? 1), variants::MAX_VARIANTS));
        $options = $this->save_combined_feedback_helper($options, $formdata, $context, true);
        $DB->update_record('qtype_graph_options', $options);

        // Elements have no files and nothing refers to their ids, so replace them.
        $DB->delete_records('qtype_graph_elements', ['questionid' => $formdata->id]);
        $configs = json_decode($formdata->elementsjson ?? '[]', true) ?: [];
        foreach (array_values($configs) as $no => $config) {
            $kind = $config['kind'] ?? '';
            unset($config['kind']);
            $DB->insert_record('qtype_graph_elements', (object) [
                'questionid' => $formdata->id,
                'elementno' => $no,
                'kind' => $kind,
                'config' => json_encode($config),
            ]);
        }

        // Rules own feedback files, so reuse existing rows to keep item ids.
        $oldrules = $DB->get_records('qtype_graph_rules', ['questionid' => $formdata->id], 'ruleno ASC');
        $ruleno = 0;
        foreach (self::rules_from_form($formdata) as $data) {
            $rule = array_shift($oldrules);
            if (!$rule) {
                $rule = (object) ['questionid' => $formdata->id, 'ruletype' => '', 'config' => '', 'feedback' => ''];
                $rule->id = $DB->insert_record('qtype_graph_rules', $rule);
            }
            $rule->ruleno = $ruleno++;
            $rule->ruletype = $data['type'];
            $rule->config = json_encode($data['config'] ?? []);
            $rule->fraction = $data['fraction'];
            $rule->feedback = $this->import_or_save_files($data['feedback'], $context, 'qtype_graph', 'rulefeedback', $rule->id);
            $rule->feedbackformat = $data['feedback']['format'];
            $DB->update_record('qtype_graph_rules', $rule);
        }
        $fs = get_file_storage();
        foreach ($oldrules as $rule) {
            $fs->delete_area_files($context->id, 'qtype_graph', 'rulefeedback', $rule->id);
            $DB->delete_records('qtype_graph_rules', ['id' => $rule->id]);
        }

        // Only regenerate variants when their definition changes, so existing
        // variants stay stable across unrelated edits.
        $newvariantkey = [$options->variables, $options->variantcondition, (int) $options->numvariants];
        if ($oldvariantkey !== $newvariantkey || !$DB->record_exists('qtype_graph_variants', ['questionid' => $formdata->id])) {
            $DB->delete_records('qtype_graph_variants', ['questionid' => $formdata->id]);
            $datasets = variants::generate(
                variants::parse($options->variables),
                $options->numvariants,
                $options->variantcondition
            );
            foreach ($datasets as $i => $vars) {
                $DB->insert_record('qtype_graph_variants', (object) [
                    'questionid' => $formdata->id,
                    'variantno' => $i + 1,
                    'vars' => json_encode((object) $vars),
                ]);
            }
        }

        $this->save_hints($formdata, true);
    }

    #[\Override]
    public function get_question_options($question) {
        global $DB;
        parent::get_question_options($question);
        $question->options = $DB->get_record('qtype_graph_options', ['questionid' => $question->id], '*', MUST_EXIST);
        $question->options->elements = array_values(
            $DB->get_records('qtype_graph_elements', ['questionid' => $question->id], 'elementno ASC')
        );
        $question->options->rules = array_values(
            $DB->get_records('qtype_graph_rules', ['questionid' => $question->id], 'ruleno ASC')
        );
        $question->options->variants = array_values(
            $DB->get_records('qtype_graph_variants', ['questionid' => $question->id], 'variantno ASC')
        );
        return true;
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $this->initialise_combined_feedback($question, $questiondata, true);
        $options = $questiondata->options;

        $question->boardtype = $options->boardtype;
        // The boardtype column is the authority; older configs have no type.
        $saved = json_decode($options->boardconfig ?? '', true) ?: [];
        $question->board = board::normalise(['type' => $options->boardtype] + $saved);
        $question->renderer = $options->renderer;

        $question->elements = [];
        foreach ($options->elements as $row) {
            $config = json_decode($row->config, true) ?: [];
            $config['kind'] = $row->kind;
            $element = element::create($config);
            $question->elements[$element->id] = $element;
        }

        $question->rules = [];
        foreach ($options->rules as $row) {
            $rule = rule::create($row->ruletype, json_decode($row->config, true) ?: [], $question->elements);
            $rule->id = (int) $row->id;
            $rule->fraction = (float) $row->fraction;
            $rule->feedback = (string) $row->feedback;
            $rule->feedbackformat = (int) $row->feedbackformat;
            $question->rules[] = $rule;
        }

        $question->variants = [];
        foreach ($options->variants as $row) {
            $question->variants[(int) $row->variantno] = json_decode($row->vars, true) ?: [];
        }
        if (!$question->variants) {
            $question->variants = [1 => []];
        }
    }

    #[\Override]
    protected function make_hint($hint) {
        return question_hint_with_parts::load_from_record($hint);
    }

    #[\Override]
    public function delete_question($questionid, $contextid) {
        global $DB;
        foreach (['options', 'elements', 'rules', 'variants'] as $table) {
            $DB->delete_records('qtype_graph_' . $table, ['questionid' => $questionid]);
        }
        parent::delete_question($questionid, $contextid);
    }

    #[\Override]
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        global $DB;
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_hints($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_combined_feedback($questionid, $oldcontextid, $newcontextid);
        $fs = get_file_storage();
        foreach ($DB->get_fieldset_select('qtype_graph_rules', 'id', 'questionid = ?', [$questionid]) as $ruleid) {
            $fs->move_area_files_to_new_context($oldcontextid, $newcontextid, 'qtype_graph', 'rulefeedback', $ruleid);
        }
    }

    #[\Override]
    protected function delete_files($questionid, $contextid) {
        global $DB;
        parent::delete_files($questionid, $contextid);
        $this->delete_files_in_hints($questionid, $contextid);
        $this->delete_files_in_combined_feedback($questionid, $contextid);
        $fs = get_file_storage();
        foreach ($DB->get_fieldset_select('qtype_graph_rules', 'id', 'questionid = ?', [$questionid]) as $ruleid) {
            $fs->delete_area_files($contextid, 'qtype_graph', 'rulefeedback', $ruleid);
        }
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        return 0;
    }

    #[\Override]
    public function get_possible_responses($questiondata) {
        $question = $this->make_question($questiondata);
        $parts = [];
        foreach ($question->rules as $no => $rule) {
            $name = get_string('ruletype_' . $rule->type(), 'qtype_graph') . ' ' . ($no + 1);
            $parts[$no] = [
                1 => new question_possible_response(get_string('rulepassed', 'qtype_graph', $name), $rule->fraction),
                0 => new question_possible_response(get_string('rulefailed', 'qtype_graph', $name), 0),
                null => question_possible_response::no_response(),
            ];
        }
        return $parts;
    }
}
