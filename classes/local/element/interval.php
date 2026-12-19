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

namespace qtype_graph\local\element;

use qtype_graph\local\evaluator;
use qtype_graph\local\invalid_config_exception;

/**
 * An interval on a number line, with two draggable ends.
 *
 * Each end is [x, end type]: closed (included, ●), open (not included, ○) or
 * inf (the interval runs on to infinity on that side). The end further left
 * is the lower end, whatever order the student dragged them into.
 *
 * Config: id, label, start [[x0, e0], [x1, e1]] (optional), answer (same, optional).
 * Response fields: {id}_x0, {id}_e0, {id}_x1, {id}_e1.
 * Value: ['lo' => x|null, 'loclosed' => bool, 'hi' => x|null, 'hiclosed' => bool],
 * with null for an infinite end.
 * Expression variables: {id}_lo and {id}_hi for finite ends, and {id}_loc and
 * {id}_hic (1 if that end is closed).
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class interval extends element {
    /** End types. */
    const ENDS = ['closed', 'open', 'inf'];

    #[\Override]
    public function kind(): string {
        return 'interval';
    }

    #[\Override]
    public function is_interactive(): bool {
        return true;
    }

    #[\Override]
    protected function validate(): void {
        foreach (['start', 'answer'] as $key) {
            $ends = $this->config[$key] ?? null;
            if ($ends === null) {
                continue;
            }
            if (!is_array($ends) || count($ends) !== 2) {
                throw new invalid_config_exception('errorintervalends', $this->id . '.' . $key);
            }
            foreach ($ends as $end) {
                if (!is_array($end) || count($end) !== 2 || !in_array($end[1], self::ENDS, true)) {
                    throw new invalid_config_exception('errorintervalends', $this->id . '.' . $key);
                }
                self::validate_number_or_expression($end[0], $this->id . '.' . $key);
            }
        }
    }

    /**
     * Evaluate configured ends.
     *
     * @param mixed $ends [[x, end], [x, end]] or null.
     * @param evaluator $ev
     * @return array|null [[x, end], [x, end]] with numbers.
     */
    protected static function eval_ends($ends, evaluator $ev): ?array {
        if (!is_array($ends)) {
            return null;
        }
        return [[$ev->value($ends[0][0]), $ends[0][1]], [$ev->value($ends[1][0]), $ends[1][1]]];
    }

    /**
     * The value of two ends: sorted, with infinite ends as null.
     *
     * @param array $ends [[x, end], [x, end]].
     * @return array
     */
    public static function to_value(array $ends): array {
        usort($ends, fn($a, $b) => $a[0] <=> $b[0]);
        [[$x0, $e0], [$x1, $e1]] = $ends;
        return [
            'lo' => $e0 === 'inf' ? null : $x0,
            'loclosed' => $e0 === 'closed',
            'hi' => $e1 === 'inf' ? null : $x1,
            'hiclosed' => $e1 === 'closed',
            'ends' => $ends,
        ];
    }

    #[\Override]
    public function export_for_js(evaluator $ev, array $board): array {
        return parent::export_for_js($ev, $board) + [
            'start' => self::eval_ends($this->config['start'] ?? null, $ev),
            'fields' => ['prefix' => $this->id . '_'],
        ];
    }

    #[\Override]
    public function model_value(evaluator $ev) {
        $ends = self::eval_ends($this->config['answer'] ?? null, $ev);
        return $ends ? self::to_value($ends) : null;
    }

    #[\Override]
    public function response_fields(): array {
        $fields = [];
        foreach ([0, 1] as $i) {
            $fields[$this->id . '_x' . $i] = PARAM_RAW_TRIMMED;
            $fields[$this->id . '_e' . $i] = PARAM_ALPHA;
        }
        return $fields;
    }

    #[\Override]
    public function read(array $response, evaluator $ev) {
        $ends = [];
        foreach ([0, 1] as $i) {
            $x = $response[$this->id . '_x' . $i] ?? '';
            $end = $response[$this->id . '_e' . $i] ?? '';
            if (!is_numeric($x) || !is_finite((float) $x) || !in_array($end, self::ENDS, true)) {
                return null;
            }
            $ends[] = [(float) $x, $end];
        }
        return self::to_value($ends);
    }

    #[\Override]
    public function expression_vars($value): array {
        if ($value === null) {
            return [];
        }
        $vars = [$this->id . '_loc' => (int) $value['loclosed'], $this->id . '_hic' => (int) $value['hiclosed']];
        if ($value['lo'] !== null) {
            $vars[$this->id . '_lo'] = $value['lo'];
        }
        if ($value['hi'] !== null) {
            $vars[$this->id . '_hi'] = $value['hi'];
        }
        return $vars;
    }

    #[\Override]
    public function to_response($value): array {
        if ($value === null) {
            return [];
        }
        $response = [];
        foreach ($value['ends'] as $i => [$x, $end]) {
            $response[$this->id . '_x' . $i] = (string) $x;
            $response[$this->id . '_e' . $i] = $end;
        }
        return $response;
    }

    #[\Override]
    public function summarise($value): string {
        if ($value === null) {
            return '';
        }
        return $this->display_name() . ' ' . self::describe($value);
    }

    /**
     * An interval in interval notation, e.g. (-2, 3] or [1, ∞).
     *
     * @param array $value
     * @return string
     */
    public static function describe(array $value): string {
        $lo = $value['lo'] === null ? '(−∞' : ($value['loclosed'] ? '[' : '(') . format_float($value['lo'], -1);
        $hi = $value['hi'] === null ? '∞)' : format_float($value['hi'], -1) . ($value['hiclosed'] ? ']' : ')');
        return $lo . ', ' . $hi;
    }
}
