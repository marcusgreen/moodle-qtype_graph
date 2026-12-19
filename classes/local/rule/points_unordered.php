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
 * The points of a set match a list of targets, in any order, one point per target.
 *
 * Config: element (pointset), targets [[x, y], ...], tol (optional).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class points_unordered extends rule {
    #[\Override]
    public function type(): string {
        return 'points_unordered';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['pointset']);
        $targets = $this->config['targets'] ?? null;
        if (!is_array($targets) || !$targets) {
            throw new invalid_config_exception('errorrulemissing', $this->type() . '.targets');
        }
        foreach ($targets as $i => $pair) {
            if (!is_array($pair) || count($pair) !== 2) {
                throw new invalid_config_exception('errorelementxy', $this->type() . '.targets.' . $i);
            }
            foreach ($pair as $v) {
                \qtype_graph\local\element\element::validate_number_or_expression($v, $this->type() . '.targets.' . $i);
            }
        }
        $this->require_numbers([]);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $points = $this->points($values);
        $targets = array_map(fn($t) => [$ev->value($t[0]), $ev->value($t[1])], $this->config['targets']);
        if (count($points) !== count($targets)) {
            return false;
        }
        return self::match($points, $targets, $this->tolerance($ev, $defaulttol));
    }

    /**
     * Is there a one-to-one matching of points to targets within tolerance?
     *
     * Backtracking search; sets are small so this is cheap.
     *
     * @param array $points list of [x, y].
     * @param array $targets list of [x, y], same length.
     * @param float $tol tolerance in each coordinate.
     * @return bool
     */
    public static function match(array $points, array $targets, float $tol): bool {
        if (!$points) {
            return true;
        }
        $p = array_shift($points);
        foreach ($targets as $i => $t) {
            if (abs($p[0] - $t[0]) <= $tol + 1e-9 && abs($p[1] - $t[1]) <= $tol + 1e-9) {
                $rest = $targets;
                unset($rest[$i]);
                if (self::match($points, $rest, $tol)) {
                    return true;
                }
            }
        }
        return false;
    }
}
