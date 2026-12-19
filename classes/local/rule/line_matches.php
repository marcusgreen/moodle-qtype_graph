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

use qtype_graph\local\element\line;
use qtype_graph\local\evaluator;
use qtype_graph\local\invalid_config_exception;

/**
 * Line has a given slope and intercept, or is the vertical line x = a.
 *
 * Config: element (line), and either slope + intercept, or x. tol (optional)
 * applies to each compared value.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_matches extends rule {
    #[\Override]
    public function type(): string {
        return 'line_matches';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['line']);
        if (array_key_exists('x', $this->config)) {
            $this->require_numbers(['x']);
        } else if (array_key_exists('slope', $this->config)) {
            $this->require_numbers(['slope', 'intercept']);
        } else {
            throw new invalid_config_exception('errorrulemissing', $this->type() . '.slope');
        }
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $value = $values[$this->config['element']] ?? null;
        if ($value === null) {
            return false;
        }
        $tol = $this->tolerance($ev, $defaulttol) + 1e-9;
        $eq = line::equation($value);
        if (array_key_exists('x', $this->config)) {
            return $eq['vertical'] && abs($eq['x'] - $ev->value($this->config['x'])) <= $tol;
        }
        return !$eq['vertical']
            && abs($eq['m'] - $ev->value($this->config['slope'])) <= $tol
            && abs($eq['c'] - $ev->value($this->config['intercept'])) <= $tol;
    }
}
