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
 * Number of points in a set is within [min, max].
 *
 * Config: element (pointset), min, max.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class point_count extends rule {
    #[\Override]
    public function type(): string {
        return 'point_count';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['pointset']);
        $this->require_numbers(['min', 'max'], []);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $n = count($this->points($values));
        return $n >= $ev->value($this->config['min']) && $n <= $ev->value($this->config['max']);
    }
}
