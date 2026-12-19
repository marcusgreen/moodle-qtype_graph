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

namespace qtype_graph\output;

/**
 * Moodle App support.
 *
 * The question HTML from the renderer works in the app as is: the coordinate
 * inputs are the response fields, so students can answer without the board.
 * mobile/js/mobile.js is where the board is mounted; it needs the engine and
 * SVG renderer bundled as plain JS (TODO: esbuild step, see README).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /**
     * Returns the graph question type for the app.
     *
     * @return array
     */
    public static function mobile_get_graph(): array {
        global $CFG;
        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => file_get_contents($CFG->dirroot . '/question/type/graph/mobile/qtype-graph.html'),
                ],
            ],
            'javascript' => file_get_contents($CFG->dirroot . '/question/type/graph/mobile/mobile.js'),
        ];
    }
}
