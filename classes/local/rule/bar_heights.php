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

use qtype_graph\local\element\bars;
use qtype_graph\local\element\element;
use qtype_graph\local\evaluator;
use qtype_graph\local\invalid_config_exception;

/**
 * Bars have the given heights.
 *
 * Config: element (bars), heights [h, ...] with one entry per category;
 * null skips a bar, so one rule per bar gives credit bar by bar. tol optional.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bar_heights extends rule {
    #[\Override]
    public function type(): string {
        return 'bar_heights';
    }

    #[\Override]
    protected function validate(array $elements): void {
        $this->require_element($elements, ['bars']);
        /** @var bars $bars */
        $bars = $elements[$this->config['element']];
        $heights = $this->config['heights'] ?? null;
        $n = count($bars->categories());
        if (
            !is_array($heights) || !array_is_list($heights) || count($heights) !== $n
                || !array_filter($heights, fn($h) => $h !== null)
        ) {
            throw new invalid_config_exception('errorbarsheights', (object) ['where' => $this->type() . '.heights', 'n' => $n]);
        }
        foreach ($heights as $h) {
            if ($h !== null) {
                element::validate_number_or_expression($h, $this->type() . '.heights');
            }
        }
        $this->require_numbers([]);
    }

    #[\Override]
    public function field_names(array $elements): array {
        // Only the bars this rule checks, so a wrong bar can be cleared without the right ones.
        $fields = array_keys($elements[$this->config['element']]->response_fields());
        $checked = [];
        foreach ($this->config['heights'] as $i => $h) {
            if ($h !== null) {
                $checked[] = $this->config['element'] . '_y' . $i;
            }
        }
        return array_values(array_intersect($fields, $checked));
    }

    #[\Override]
    public function passes(array $values, evaluator $ev, float $defaulttol): bool {
        $value = $values[$this->config['element']] ?? null;
        if ($value === null) {
            return false;
        }
        $tol = $this->tolerance($ev, $defaulttol) + 1e-9;
        foreach ($this->config['heights'] as $i => $h) {
            if ($h !== null && abs($value[$i] - $ev->value($h)) > $tol) {
                return false;
            }
        }
        return true;
    }
}
