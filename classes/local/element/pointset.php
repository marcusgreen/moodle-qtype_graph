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
 * A set of points. With min < max the student may add and remove points.
 *
 * Config: id, label, min, max, start [[x, y], ...] (optional), answer [[x, y], ...] (optional).
 * Response fields: {id}_n, {id}_x0, {id}_y0 ... {id}_x{max-1}, {id}_y{max-1}.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pointset extends element {
    /** Hard limit on points in a set. */
    const MAX_POINTS = 50;

    #[\Override]
    public function kind(): string {
        return 'pointset';
    }

    #[\Override]
    public function is_interactive(): bool {
        return true;
    }

    #[\Override]
    protected function validate(): void {
        $min = $this->config['min'] ?? 0;
        $max = $this->config['max'] ?? null;
        if (!is_int($min) || !is_int($max) || $min < 0 || $max < 1 || $min > $max || $max > self::MAX_POINTS) {
            throw new invalid_config_exception('errorpointsetcount', $this->id);
        }
        foreach (['start', 'answer'] as $key) {
            $list = $this->config[$key] ?? [];
            if (!is_array($list) || count($list) > $max) {
                throw new invalid_config_exception('errorpointsetcount', $this->id);
            }
            foreach ($list as $i => $pair) {
                if (!is_array($pair) || count($pair) !== 2) {
                    throw new invalid_config_exception('errorelementxy', $this->id . '.' . $key . '.' . $i);
                }
                foreach ($pair as $v) {
                    self::validate_number_or_expression($v, $this->id . '.' . $key . '.' . $i);
                }
            }
        }
    }

    #[\Override]
    public function model_value(evaluator $ev) {
        if (!isset($this->config['answer'])) {
            return null;
        }
        return array_map(fn($pair) => self::eval_xy($pair, $ev), array_values($this->config['answer']));
    }

    /**
     * Maximum number of points.
     *
     * @return int
     */
    public function max(): int {
        return $this->config['max'];
    }

    /**
     * Minimum number of points.
     *
     * @return int
     */
    public function min(): int {
        return $this->config['min'] ?? 0;
    }

    #[\Override]
    public function export_for_js(evaluator $ev, array $board): array {
        $start = [];
        foreach ($this->config['start'] ?? [] as $pair) {
            $start[] = self::eval_xy($pair, $ev);
        }
        return parent::export_for_js($ev, $board) + [
            'min' => $this->min(),
            'max' => $this->max(),
            'start' => $start,
            'fields' => ['n' => $this->id . '_n', 'prefix' => $this->id . '_'],
        ];
    }

    #[\Override]
    public function response_fields(): array {
        $fields = [$this->id . '_n' => PARAM_INT];
        for ($i = 0; $i < $this->max(); $i++) {
            $fields[$this->id . '_x' . $i] = PARAM_RAW_TRIMMED;
            $fields[$this->id . '_y' . $i] = PARAM_RAW_TRIMMED;
        }
        return $fields;
    }

    #[\Override]
    public function read(array $response, evaluator $ev) {
        if (!isset($response[$this->id . '_n']) || $response[$this->id . '_n'] === '') {
            return null;
        }
        $n = max(0, min((int) $response[$this->id . '_n'], $this->max()));
        $points = [];
        for ($i = 0; $i < $n; $i++) {
            $xy = self::read_xy($response, $this->id . '_x' . $i, $this->id . '_y' . $i);
            if ($xy !== null) {
                $points[] = $xy;
            }
        }
        return $points;
    }

    #[\Override]
    public function expression_vars($value): array {
        if ($value === null) {
            return [];
        }
        $vars = [$this->id . '_n' => count($value)];
        foreach ($value as $i => $xy) {
            $vars[$this->id . '_x' . $i] = $xy[0];
            $vars[$this->id . '_y' . $i] = $xy[1];
        }
        return $vars;
    }

    #[\Override]
    public function to_response($value): array {
        if ($value === null) {
            return [];
        }
        $response = [$this->id . '_n' => (string) count($value)];
        foreach (array_values($value) as $i => $xy) {
            $response[$this->id . '_x' . $i] = (string) $xy[0];
            $response[$this->id . '_y' . $i] = (string) $xy[1];
        }
        return $response;
    }

    #[\Override]
    public function summarise($value): string {
        if ($value === null) {
            return '';
        }
        return $this->display_name() . ' {' . implode(', ', array_map([self::class, 'format_xy'], $value)) . '}';
    }
}
