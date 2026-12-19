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
 * Drafting through local_ai_manager.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_ai_manager extends backend {
    /** The local_ai_manager purpose used. */
    const PURPOSE = 'questiongeneration';

    #[\Override]
    public function get_unavailable_reason(\context $context): ?string {
        global $USER;
        if (!class_exists(\local_ai_manager\manager::class) || !class_exists(\local_ai_manager\ai_manager_utils::class)) {
            return get_string('ainotavailable', 'qtype_graph');
        }
        $utils = \local_ai_manager\ai_manager_utils::class;
        $config = $utils::get_ai_config($USER, $context->id, null, [self::PURPOSE]);
        $states = [$config['availability'] ?? []];
        foreach ($config['purposes'] ?? [] as $purpose) {
            if (($purpose['purpose'] ?? '') === self::PURPOSE) {
                $states[] = $purpose;
            }
        }
        if (count($states) < 2) {
            return get_string('ainotavailable', 'qtype_graph');
        }
        foreach ($states as $state) {
            if (($state['available'] ?? '') !== $utils::AVAILABILITY_AVAILABLE) {
                return ($state['errormessage'] ?? '') ?: get_string('ainotavailable', 'qtype_graph');
            }
        }
        return null;
    }

    #[\Override]
    public function generate_text(\context $context, string $prompt): array {
        $manager = new \local_ai_manager\manager(self::PURPOSE);
        $response = $manager->perform_request($prompt, 'qtype_graph', $context->id);
        if ($response->get_code() !== 200) {
            return [null, $response->get_errormessage() ?: get_string('aifailed', 'qtype_graph')];
        }
        return [$response->get_content(), null];
    }

    /**
     * Tell local_ai_manager where this plugin uses AI, for its information pages.
     * Called through the hook in db/hooks.php.
     *
     * @param \local_ai_manager\hook\purpose_usage $hook
     */
    public static function purpose_usage(\local_ai_manager\hook\purpose_usage $hook): void {
        $hook->set_component_displayname('qtype_graph', get_string('pluginname', 'qtype_graph'));
        $hook->add_purpose_usage_description(self::PURPOSE, 'qtype_graph', get_string('aipurposeplace', 'qtype_graph'));
    }
}
