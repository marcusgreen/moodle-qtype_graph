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
 * An interval on a number line has these ends.
 *
 * Config: element (interval), from (number, or null for minus infinity),
 * to (number, or null for infinity), from_closed and to_closed (booleans,
 * ignored for infinite ends), tol (optional).
 * For example -2 < x <= 3 is {"from": -2, "from_closed": false, "to": 3, "to_closed": true},
 * and x > 1 is {"from": 1, "from_closed": false, "to": null}.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class interval_matches extends rule {
    #[\Override]
    public function type(): string {
        return 'interval_matches';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['interval']);
        foreach (['from', 'to'] as $key) {
            if (!array_key_exists($key, $this->config)) {
                throw new invalid_config_exception('errorrulemissing', $this->type() . '.' . $key);
            }
            if ($this->config[$key] !== null) {
                \qtype_graph\local\element\element::validate_number_or_expression(
                    $this->config[$key],
                    $this->type() . '.' . $key
                );
                if (!is_bool($this->config[$key . '_closed'] ?? null)) {
                    throw new invalid_config_exception('errorrulemissing', $this->type() . '.' . $key . '_closed');
                }
            }
        }
        if ($this->config['from'] === null && $this->config['to'] === null) {
            throw new invalid_config_exception('errorrulemissing', $this->type() . '.from');
        }
        $this->require_numbers([]);
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $value = $values[$this->config['element']] ?? null;
        if ($value === null) {
            return false;
        }
        $tol = $this->tolerance($ev, $defaulttol) + 1e-9;
        foreach (['from' => 'lo', 'to' => 'hi'] as $key => $end) {
            $want = $this->config[$key];
            if ($want === null || $value[$end] === null) {
                if ($want !== $value[$end]) {
                    return false;
                }
                continue;
            }
            if (abs($value[$end] - $ev->value($want)) > $tol || $value[$end . 'closed'] !== $this->config[$key . '_closed']) {
                return false;
            }
        }
        return true;
    }
}
