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
 * Backup support for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qtype_graph_plugin extends backup_qtype_plugin {
    /**
     * Returns the qtype information to attach to the question element.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../qtype', 'graph');
        $pluginwrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($pluginwrapper);

        $options = new backup_nested_element('graph', ['id'], [
            'boardtype', 'boardconfig', 'renderer', 'variables', 'variantcondition', 'numvariants',
            'correctfeedback', 'correctfeedbackformat',
            'partiallycorrectfeedback', 'partiallycorrectfeedbackformat',
            'incorrectfeedback', 'incorrectfeedbackformat', 'shownumcorrect',
        ]);
        $elements = new backup_nested_element('elements');
        $element = new backup_nested_element('element', ['id'], ['elementno', 'kind', 'config']);
        $rules = new backup_nested_element('rules');
        $rule = new backup_nested_element('rule', ['id'], ['ruleno', 'ruletype', 'config', 'fraction',
            'feedback', 'feedbackformat']);
        $variants = new backup_nested_element('variants');
        $variant = new backup_nested_element('variant', ['id'], ['variantno', 'vars']);

        $pluginwrapper->add_child($options);
        $pluginwrapper->add_child($elements);
        $elements->add_child($element);
        $pluginwrapper->add_child($rules);
        $rules->add_child($rule);
        $pluginwrapper->add_child($variants);
        $variants->add_child($variant);

        $params = ['questionid' => backup::VAR_PARENTID];
        $options->set_source_table('qtype_graph_options', $params);
        $element->set_source_table('qtype_graph_elements', $params, 'elementno ASC');
        $rule->set_source_table('qtype_graph_rules', $params, 'ruleno ASC');
        $variant->set_source_table('qtype_graph_variants', $params, 'variantno ASC');

        return $plugin;
    }

    /**
     * File areas used by this question type, and the mapping used to restore them.
     *
     * @return array
     */
    public static function get_qtype_fileareas() {
        return [
            'rulefeedback' => 'qtype_graph_rules',
        ];
    }
}
