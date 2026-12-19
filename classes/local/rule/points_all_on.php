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
use qtype_graph\local\invalid_config_exception;

/**
 * Every point of a set lies on y = f(x). An empty set fails.
 *
 * Config: element (point or pointset), expr, tol (optional).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class points_all_on extends rule {
    #[\Override]
    public function type(): string {
        return 'points_all_on';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['point', 'pointset']);
        if (!is_string($this->config['expr'] ?? null) || evaluator::syntax_error($this->config['expr']) !== null) {
            throw new invalid_config_exception('errorrulemissing', $this->type() . '.expr');
        }
        $this->require_numbers([]);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $points = $this->points($values);
        if (!$points) {
            return false;
        }
        $tol = $this->tolerance($ev, $defaulttol);
        foreach ($points as $p) {
            if (!point_on_function::on_function($p, $this->config['expr'], $ev, $tol)) {
                return false;
            }
        }
        return true;
    }
}
