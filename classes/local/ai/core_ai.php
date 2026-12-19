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

namespace qtype_graph\local\ai;

/**
 * Drafting through the core AI subsystem's generate text action.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class core_ai extends backend {
    #[\Override]
    public function get_unavailable_reason(\context $context): ?string {
        if (!class_exists(\core_ai\manager::class)) {
            return get_string('ainotavailable', 'qtype_graph');
        }
        $manager = \core\di::get(\core_ai\manager::class);
        $action = \core_ai\aiactions\generate_text::class;
        if (!$manager->is_action_available($action)) {
            return get_string('ainoprovider', 'qtype_graph');
        }
        // The course has the "AI tools" switch.
        $coursecontext = $context->get_course_context(false) ?: $context;
        if (!$manager->is_action_enabled_in_context($coursecontext, $action)) {
            return get_string('aicourseoff', 'qtype_graph');
        }
        return null;
    }

    #[\Override]
    public function get_precondition_error(\context $context): ?string {
        global $USER;
        if (!\core_ai\manager::get_user_policy_status($USER->id)) {
            return get_string('aipolicynotaccepted', 'qtype_graph');
        }
        return null;
    }

    #[\Override]
    public function generate_text(\context $context, string $prompt): array {
        global $USER;
        $action = new \core_ai\aiactions\generate_text(
            contextid: $context->id,
            userid: $USER->id,
            prompttext: $prompt,
        );
        $response = \core\di::get(\core_ai\manager::class)->process_action($action);
        if (!$response->get_success()) {
            return [null, $response->get_errormessage() ?: $response->get_error() ?: get_string('aifailed', 'qtype_graph')];
        }
        return [(string) ($response->get_response_data()['generatedcontent'] ?? ''), null];
    }
}
