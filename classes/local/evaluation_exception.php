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

namespace qtype_graph\local;

/**
 * Thrown when an expression cannot be parsed or evaluated.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evaluation_exception extends \moodle_exception {
    /**
     * Constructor.
     *
     * @param string $expr the expression.
     * @param string $error the evaluator error message.
     */
    public function __construct(string $expr, string $error) {
        parent::__construct('errorevaluating', 'qtype_graph', '', (object) ['expr' => $expr, 'error' => $error]);
    }
}
