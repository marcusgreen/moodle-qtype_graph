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
use qtype_graph\local\definition;

/**
 * Preview for the board editor: the board for one variant, drawn from the
 * form values as they are, plus problems found and, for "Try it", the result
 * of each rule for a response.
 *
 * Shaped like qtype_brickbuild_get_preview: the context of the question being
 * edited and the raw form values. Nothing is saved.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview extends external_api {
    /** Most rule rows looked at, whatever the form sends. */
    const MAX_RULES = 100;

    /** Longest JSON accepted for elements or the response. */
    const MAX_JSON = 200000;

    /**
     * Parameters for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question being edited'),
            'questionid' => new external_value(PARAM_INT, 'Question being edited, 0 for a new one'),
            'board' => new external_value(PARAM_RAW, 'JSON object of board settings as entered'),
            'variables' => new external_value(PARAM_RAW, 'Variable definitions'),
            'variantcondition' => new external_value(PARAM_RAW, 'Variant condition'),
            'numvariants' => new external_value(PARAM_INT, 'Number of variants'),
            'elements' => new external_value(PARAM_RAW, 'Elements JSON'),
            'rules' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Row of the rule in the form'),
                'type' => new external_value(PARAM_ALPHANUMEXT, 'Rule type'),
                'config' => new external_value(PARAM_RAW, 'Rule settings JSON'),
                'fraction' => new external_value(PARAM_FLOAT, 'Weight'),
            ]), 'Rule rows in use'),
            'variant' => new external_value(PARAM_INT, 'Variant to draw, from 1'),
            'response' => new external_value(PARAM_RAW, 'JSON object of response fields for Try it, or empty'),
        ]);
    }

    /**
     * Build the preview.
     *
     * @param int $contextid
     * @param int $questionid
     * @param string $board
     * @param string $variables
     * @param string $variantcondition
     * @param int $numvariants
     * @param string $elements
     * @param array $rules
     * @param int $variant
     * @param string $response
     * @return array
     */
    public static function execute(
        int $contextid,
        int $questionid,
        string $board,
        string $variables,
        string $variantcondition,
        int $numvariants,
        string $elements,
        array $rules,
        int $variant,
        string $response
    ): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/questionlib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'questionid' => $questionid,
            'board' => $board,
            'variables' => $variables,
            'variantcondition' => $variantcondition,
            'numvariants' => $numvariants,
            'elements' => $elements,
            'rules' => $rules,
            'variant' => $variant,
            'response' => $response,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        $capabilities = ['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'];
        if (!has_any_capability($capabilities, $context)) {
            throw new \required_capability_exception($context, 'moodle/question:add', 'nopermissions', '');
        }
        if (strlen($params['elements']) > self::MAX_JSON || strlen($params['response']) > self::MAX_JSON) {
            throw new \invalid_parameter_exception('Too much data');
        }

        // Use the saved variants while their definition is unchanged, so the preview
        // shows what students get; otherwise repeatable ones from the definition.
        $datasets = null;
        if ($params['questionid']) {
            question_require_capability_on($params['questionid'], 'edit');
            $options = $DB->get_record('qtype_graph_options', ['questionid' => $params['questionid']]);
            if (
                $options && $options->variables === $params['variables']
                && $options->variantcondition === $params['variantcondition']
                && (int) $options->numvariants === $params['numvariants']
            ) {
                $rows = $DB->get_records('qtype_graph_variants', ['questionid' => $params['questionid']], 'variantno ASC');
                $datasets = array_values(array_map(fn($r) => json_decode($r->vars, true) ?: [], $rows)) ?: null;
            }
        }
        $seed = crc32($params['variables'] . "\n" . $params['variantcondition'] . "\n" . $params['numvariants']);

        $rulerows = [];
        foreach (array_slice($params['rules'], 0, self::MAX_RULES) as $row) {
            $rulerows[(int) $row['index']] = [
                'type' => $row['type'],
                'config' => json_decode($row['config'], true),
                'fraction' => $row['fraction'],
            ];
        }
        $definition = definition::build(
            json_decode($params['board'], true) ?: [],
            $params['variables'],
            $params['variantcondition'],
            $params['numvariants'],
            $params['elements'],
            $rulerows,
            $datasets,
            $seed
        );

        $count = count($definition->datasets);
        $variant = max(1, min($params['variant'], $count));
        $definition->check_variants([$variant]);
        $result = [
            'numvariants' => $count,
            'variant' => $variant,
            'vars' => json_encode((object) $definition->datasets[$variant - 1]),
            'board' => '',
            'errors' => [],
            'results' => [],
            'fraction' => -1,
        ];
        foreach ($definition->errors as $field => $message) {
            // Messages are HTML for the form; the editor shows them as text.
            $text = html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $result['errors'][] = ['field' => $field, 'message' => $text];
        }
        if (!$definition->board) {
            return $result;
        }

        $question = $definition->question($variant);
        $result['board'] = json_encode($question->export_board(true));

        $answer = json_decode($params['response'], true);
        if (is_array($answer) && $definition->rules) {
            $answer = array_map('strval', array_filter($answer, 'is_scalar'));
            $passed = $question->evaluate_rules($answer);
            $indexes = array_keys($definition->rules);
            foreach (array_values($passed) as $i => $ok) {
                $result['results'][] = ['index' => $indexes[$i], 'passed' => $ok,
                    'fraction' => $question->rules[$i]->fraction];
            }
            $result['fraction'] = $question->grade_response($answer)[0];
        }
        return $result;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'numvariants' => new external_value(PARAM_INT, 'Number of variants'),
            'variant' => new external_value(PARAM_INT, 'Variant drawn'),
            'vars' => new external_value(PARAM_RAW, 'JSON object of the variant\'s variable values'),
            'board' => new external_value(PARAM_RAW, 'JSON board for the renderer, with model answers, or empty'),
            'errors' => new external_multiple_structure(new external_single_structure([
                'field' => new external_value(PARAM_RAW, 'Form field the problem belongs to'),
                'message' => new external_value(PARAM_TEXT, 'The problem'),
            ])),
            'results' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Row of the rule in the form'),
                'passed' => new external_value(PARAM_BOOL, 'Whether the response meets the rule'),
                'fraction' => new external_value(PARAM_FLOAT, 'Weight of the rule'),
            ])),
            'fraction' => new external_value(PARAM_FLOAT, 'Grade for the response, or -1 if none given'),
        ]);
    }
}
