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
 * Admin settings for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configselect(
        'qtype_graph/defaultrenderer',
        new lang_string('defaultrenderer', 'qtype_graph'),
        new lang_string('defaultrenderer_desc', 'qtype_graph'),
        'svg',
        [
            'svg' => new lang_string('renderer_svg', 'qtype_graph'),
            'jsxgraph' => new lang_string('renderer_jsxgraph', 'qtype_graph'),
        ]
    ));
    $settings->add(new admin_setting_configcheckbox(
        'qtype_graph/aidraft',
        new lang_string('aidraftsetting', 'qtype_graph'),
        new lang_string('aidraftsetting_desc', 'qtype_graph'),
        1
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_graph/aibackend',
        new lang_string('aibackend', 'qtype_graph'),
        new lang_string('aibackend_desc', 'qtype_graph'),
        'core_ai_subsystem',
        [
            'core_ai_subsystem' => new lang_string('aibackend_core', 'qtype_graph'),
            'local_ai_manager' => new lang_string('aibackend_local', 'qtype_graph'),
        ]
    ));
}
