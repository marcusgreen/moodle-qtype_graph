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
 * Web services for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_graph_preview' => [
        'classname' => \qtype_graph\external\preview::class,
        'description' => 'Board preview, problems and Try it results for the graph question editor.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editmine, moodle/question:editall',
    ],
    'qtype_graph_draft' => [
        'classname' => \qtype_graph\external\draft::class,
        'description' => 'Draft a graph question\'s board, rules and variables with AI from a description.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/question:add, moodle/question:editmine, moodle/question:editall',
    ],
];
