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
 * Moodle App support for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$addons = [
    'qtype_graph' => [
        'handlers' => [
            'graph' => [
                'displaydata' => [
                    'title' => 'graph question',
                    'icon' => '/question/type/graph/pix/icon.svg',
                    'class' => '',
                ],
                'delegate' => 'CoreQuestionDelegate',
                'method' => 'mobile_get_graph',
                'offlinefunctions' => [
                    'mobile_get_graph' => [],
                ],
                'styles' => [
                    'url' => '/question/type/graph/styles.css',
                    'version' => 2026121900,
                ],
            ],
        ],
        'lang' => [
            ['pluginname', 'qtype_graph'],
            ['addpoint', 'qtype_graph'],
            ['removepoint', 'qtype_graph'],
            ['pointat', 'qtype_graph'],
        ],
    ],
];
