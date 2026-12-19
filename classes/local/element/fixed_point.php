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

namespace qtype_graph\local\element;

use qtype_graph\local\evaluator;

/**
 * A fixed point drawn by the teacher.
 *
 * Config: id, label, at [x, y].
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fixed_point extends element {
    #[\Override]
    public function kind(): string {
        return 'fixedpoint';
    }

    #[\Override]
    public function is_interactive(): bool {
        return false;
    }

    #[\Override]
    protected function validate(): void {
        $this->validate_xy('at', true);
    }

    #[\Override]
    public function export_for_js(evaluator $ev, array $board): array {
        return parent::export_for_js($ev, $board) + ['at' => self::eval_xy($this->config['at'], $ev)];
    }
}
