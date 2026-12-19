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
 * Teacher expression over element values; passes when non-zero.
 *
 * Elements provide variables such as a_x, a_y (point a), s_n, s_x0 (set s),
 * l_m, l_c (line l). Question variables are also available.
 *
 * Config: expr, elements (optional list of ids used to clear wrong parts;
 * otherwise derived from the expression).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expression extends rule {
    /** @var string[] ids of interactive elements in the question. */
    protected array $known = [];

    #[\Override]
    public function type(): string {
        return 'expression';
    }

    #[\Override]
    protected function validate(array $elements): void {
        if (!is_string($this->config['expr'] ?? null) || evaluator::syntax_error($this->config['expr']) !== null) {
            throw new invalid_config_exception('errorrulemissing', $this->type() . '.expr');
        }
        foreach ($elements as $id => $element) {
            if ($element->is_interactive()) {
                $this->known[] = $id;
            }
        }
    }

    #[\Override]
    public function element_ids(): array {
        if (isset($this->config['elements']) && is_array($this->config['elements'])) {
            return array_values(array_intersect($this->config['elements'], $this->known));
        }
        preg_match_all('~\b([a-z][a-z0-9]*)_~', $this->config['expr'], $m);
        return array_values(array_intersect(array_unique($m[1]), $this->known));
    }

    /**
     * Evaluate with element variables.
     *
     * @param array $values element id => value.
     * @param evaluator $ev evaluator; element variables must already be added
     *      by the caller with evaluator::with().
     * @param float $defaulttol unused.
     * @return bool
     */
    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        try {
            return (bool) $ev->evaluate($this->config['expr']);
        } catch (evaluation_exception $e) {
            // Missing variables (unplaced points) or maths errors fail the rule.
            return false;
        }
    }
}
