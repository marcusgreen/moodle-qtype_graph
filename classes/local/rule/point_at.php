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

namespace qtype_graph\local\rule;

use qtype_graph\local\evaluator;

/**
 * Point is within tolerance of a target.
 *
 * Config: element (point), x, y, tol (optional).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class point_at extends rule {
    #[\Override]
    public function type(): string {
        return 'point_at';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['point']);
        $this->require_numbers(['x', 'y']);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $p = $values[$this->config['element']] ?? null;
        if ($p === null) {
            return false;
        }
        $tol = $this->tolerance($ev, $defaulttol);
        return abs($p[0] - $ev->value($this->config['x'])) <= $tol + 1e-9
            && abs($p[1] - $ev->value($this->config['y'])) <= $tol + 1e-9;
    }
}
