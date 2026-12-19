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
use qtype_graph\local\evaluation_exception;
use qtype_graph\local\invalid_config_exception;

/**
 * Point lies on y = f(x), within a vertical tolerance.
 *
 * Config: element (point), expr, tol (optional).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class point_on_function extends rule {
    #[\Override]
    public function type(): string {
        return 'point_on_function';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['point']);
        if (!is_string($this->config['expr'] ?? null) || evaluator::syntax_error($this->config['expr']) !== null) {
            throw new invalid_config_exception('errorrulemissing', $this->type() . '.expr');
        }
        $this->require_numbers([]);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $p = $values[$this->config['element']] ?? null;
        if ($p === null) {
            return false;
        }
        return self::on_function($p, $this->config['expr'], $ev, $this->tolerance($ev, $defaulttol));
    }

    /**
     * Is a point on a curve?
     *
     * @param array $p [x, y].
     * @param string $expr expression in x.
     * @param evaluator $ev evaluator.
     * @param float $tol vertical tolerance.
     * @return bool
     */
    public static function on_function(array $p, string $expr, evaluator $ev, float $tol): bool {
        try {
            return abs($p[1] - $ev->evaluate($expr, ['x' => $p[0]])) <= $tol + 1e-9;
        } catch (evaluation_exception $e) {
            return false;
        }
    }
}
