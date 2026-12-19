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
 * A point on a number line is at a value.
 *
 * Config: element (point), value, tol (optional).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class value_at extends rule {
    #[\Override]
    public function type(): string {
        return 'value_at';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['point']);
        $this->require_numbers(['value']);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $p = $values[$this->config['element']] ?? null;
        if ($p === null) {
            return false;
        }
        return abs($p[0] - $ev->value($this->config['value'])) <= $this->tolerance($ev, $defaulttol) + 1e-9;
    }
}
