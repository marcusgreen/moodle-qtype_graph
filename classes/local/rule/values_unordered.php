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

use qtype_graph\local\element\element;
use qtype_graph\local\evaluator;
use qtype_graph\local\invalid_config_exception;

/**
 * The points of a set on a number line are at these values, in any order, one point each.
 *
 * Config: element (pointset), values [v, ...], tol (optional).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class values_unordered extends rule {
    #[\Override]
    public function type(): string {
        return 'values_unordered';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['pointset']);
        $values = $this->config['values'] ?? null;
        if (!is_array($values) || !$values || !array_is_list($values)) {
            throw new invalid_config_exception('errorrulemissing', $this->type() . '.values');
        }
        foreach ($values as $i => $v) {
            element::validate_number_or_expression($v, $this->type() . '.values.' . $i);
        }
        $this->require_numbers([]);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $points = $this->points($values);
        $targets = array_map(fn($v) => [$ev->value($v), 0.0], $this->config['values']);
        if (count($points) !== count($targets)) {
            return false;
        }
        // Compare positions only: y is always 0 on a number line.
        $points = array_map(fn($p) => [$p[0], 0.0], $points);
        return points_unordered::match($points, $targets, $this->tolerance($ev, $defaulttol));
    }
}
