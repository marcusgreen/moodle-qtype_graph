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
 * Restore support for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_graph_plugin extends restore_qtype_plugin {
    /**
     * Paths handled by the plugin at question level.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [
            new restore_path_element('graph', $this->get_pathfor('/graph')),
            new restore_path_element('graph_element', $this->get_pathfor('/elements/element')),
            new restore_path_element('graph_rule', $this->get_pathfor('/rules/rule')),
            new restore_path_element('graph_variant', $this->get_pathfor('/variants/variant')),
        ];
    }

    /**
     * Insert a row for a newly created question.
     *
     * @param string $table table name.
     * @param array $data backup data.
     * @param bool $restorefiles whether the row owns files to restore.
     */
    protected function restore_row(string $table, array $data, bool $restorefiles = false): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $oldquestionid = $this->get_old_parentid('question');
        if (!$this->get_mappingid('question_created', $oldquestionid)) {
            return;
        }
        $data->questionid = $this->get_new_parentid('question');
        $newid = $DB->insert_record($table, $data);
        $this->set_mapping($table, $oldid, $newid, $restorefiles);
    }

    /**
     * Process the options element.
     *
     * @param array $data
     */
    public function process_graph($data) {
        $this->restore_row('qtype_graph_options', $data);
    }

    /**
     * Process an element.
     *
     * @param array $data
     */
    public function process_graph_element($data) {
        $this->restore_row('qtype_graph_elements', $data);
    }

    /**
     * Process a rule.
     *
     * @param array $data
     */
    public function process_graph_rule($data) {
        $this->restore_row('qtype_graph_rules', $data, true);
    }

    /**
     * Process a variant.
     *
     * @param array $data
     */
    public function process_graph_variant($data) {
        $this->restore_row('qtype_graph_variants', $data);
    }

    /**
     * Contents to be processed by the link decoder.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('qtype_graph_rules', ['feedback'], 'qtype_graph_rules'),
            new restore_decode_content(
                'qtype_graph_options',
                ['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'],
                'qtype_graph_options'
            ),
        ];
    }

    #[\Override]
    public static function convert_backup_to_questiondata(array $backupdata): \stdClass {
        $questiondata = parent::convert_backup_to_questiondata($backupdata);
        $data = $backupdata['plugin_qtype_graph_question'];
        foreach (['elements' => 'element', 'rules' => 'rule', 'variants' => 'variant'] as $plural => $single) {
            $questiondata->options->$plural = array_map(fn($row) => (object) $row, $data[$plural][$single] ?? []);
        }
        return $questiondata;
    }

    #[\Override]
    protected function define_excluded_identity_hash_fields(): array {
        return [
            '/options/elements/id',
            '/options/elements/questionid',
            '/options/rules/id',
            '/options/rules/questionid',
            '/options/variants/id',
            '/options/variants/questionid',
        ];
    }
}
