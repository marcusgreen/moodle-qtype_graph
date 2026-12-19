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

namespace qtype_graph\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_graph\local\ai\backend;
use qtype_graph\local\ai\drafter;

/**
 * Draft a question's board, rules and variables with AI from a description.
 *
 * Nothing is saved: the editor shows the draft for the teacher to check.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft extends external_api {
    /**
     * Parameters for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question being edited'),
            'description' => new external_value(PARAM_TEXT, 'What the question should be'),
        ]);
    }

    /**
     * Draft the question.
     *
     * @param int $contextid
     * @param string $description
     * @return array
     */
    public static function execute(int $contextid, string $description): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'description' => $description,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $capabilities = ['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'];
        if (!has_any_capability($capabilities, $context)) {
            throw new \required_capability_exception($context, 'moodle/question:add', 'nopermissions', '');
        }
        if (!get_config('qtype_graph', 'aidraft')) {
            throw new \moodle_exception('aidraftoff', 'qtype_graph');
        }
        if (trim($params['description']) === '') {
            throw new \invalid_parameter_exception('Empty description');
        }

        $backend = backend::get();
        $error = $backend->get_unavailable_reason($context) ?? $backend->get_precondition_error($context);
        $result = $error !== null ? ['error' => $error] : (new drafter($backend, $context))->draft($params['description']);

        $problems = [];
        foreach ($result['problems'] ?? [] as $field => $message) {
            $problems[] = ['field' => $field,
                'message' => html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5, 'UTF-8')];
        }
        return [
            'error' => (string) $result['error'],
            'questiontext' => $result['questiontext'] ?? '',
            'board' => json_encode((object) ($result['board'] ?? [])),
            'variables' => $result['variables'] ?? '',
            'numvariants' => $result['numvariants'] ?? 1,
            'elements' => json_encode($result['elements'] ?? []),
            'rules' => array_map(fn($r) => [
                'type' => $r['type'],
                'config' => json_encode($r['config']),
                'fraction' => $r['fraction'],
                'feedback' => $r['feedback'],
            ], $result['rules'] ?? []),
            'problems' => $problems,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'error' => new external_value(PARAM_TEXT, 'Why there is no draft, or empty'),
            'questiontext' => new external_value(PARAM_CLEANHTML, 'Suggested question text'),
            'board' => new external_value(PARAM_RAW, 'JSON object of board settings'),
            'variables' => new external_value(PARAM_RAW, 'Variable definitions'),
            'numvariants' => new external_value(PARAM_INT, 'Number of variants'),
            'elements' => new external_value(PARAM_RAW, 'Elements JSON'),
            'rules' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHANUMEXT, 'Rule type'),
                'config' => new external_value(PARAM_RAW, 'Rule settings JSON'),
                'fraction' => new external_value(PARAM_FLOAT, 'Weight'),
                'feedback' => new external_value(PARAM_TEXT, 'Feedback when the rule is not met'),
            ])),
            'problems' => new external_multiple_structure(new external_single_structure([
                'field' => new external_value(PARAM_RAW, 'Form field the problem belongs to'),
                'message' => new external_value(PARAM_TEXT, 'The problem'),
            ]), 'Problems the draft still has'),
        ]);
    }
}
