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
 * A line, segment or ray defined by two draggable handles.
 *
 * Config: id, label, style (line|segment|ray), start [[x0, y0], [x1, y1]] (optional),
 * answer [[x0, y0], [x1, y1]] (optional model answer).
 * Response fields: {id}_x0, {id}_y0, {id}_x1, {id}_y1.
 * Expression variables also include {id}_m (slope) and {id}_c (y intercept)
 * when the line is not vertical.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line extends element {
    /** Allowed styles. */
    const STYLES = ['line', 'segment', 'ray'];

    #[\Override]
    public function kind(): string {
        return 'line';
    }

    #[\Override]
    public function is_interactive(): bool {
        return true;
    }

    #[\Override]
    protected function validate(): void {
        $style = $this->config['style'] ?? 'line';
        if (!in_array($style, self::STYLES, true)) {
            throw new invalid_config_exception('errorlinestyle', $this->id);
        }
        foreach (['start', 'answer'] as $key) {
            $pairs = $this->config[$key] ?? null;
            if ($pairs === null) {
                continue;
            }
            if (!is_array($pairs) || count($pairs) !== 2) {
                throw new invalid_config_exception('errorelementxy', $this->id . '.' . $key);
            }
            foreach ($pairs as $pair) {
                if (!is_array($pair) || count($pair) !== 2) {
                    throw new invalid_config_exception('errorelementxy', $this->id . '.' . $key);
                }
                foreach ($pair as $v) {
                    self::validate_number_or_expression($v, $this->id . '.' . $key);
                }
            }
        }
    }

    #[\Override]
    public function model_value(evaluator $ev) {
        if (!isset($this->config['answer'])) {
            return null;
        }
        return [self::eval_xy($this->config['answer'][0], $ev), self::eval_xy($this->config['answer'][1], $ev)];
    }

    #[\Override]
    public function export_for_js(evaluator $ev, array $board): array {
        $start = null;
        if (isset($this->config['start'])) {
            $start = [self::eval_xy($this->config['start'][0], $ev), self::eval_xy($this->config['start'][1], $ev)];
        }
        return parent::export_for_js($ev, $board) + [
            'style' => $this->config['style'] ?? 'line',
            'start' => $start,
            'fields' => ['prefix' => $this->id . '_'],
        ];
    }

    #[\Override]
    public function response_fields(): array {
        $fields = [];
        foreach ([0, 1] as $i) {
            $fields[$this->id . '_x' . $i] = PARAM_RAW_TRIMMED;
            $fields[$this->id . '_y' . $i] = PARAM_RAW_TRIMMED;
        }
        return $fields;
    }

    #[\Override]
    public function read(array $response, evaluator $ev) {
        $p0 = self::read_xy($response, $this->id . '_x0', $this->id . '_y0');
        $p1 = self::read_xy($response, $this->id . '_x1', $this->id . '_y1');
        if ($p0 === null || $p1 === null || $p0 == $p1) {
            return null;
        }
        return [$p0, $p1];
    }

    /**
     * Slope and intercept of the line through the handles.
     *
     * @param array $value two points.
     * @return array ['vertical' => bool, 'm' => slope, 'c' => y intercept, 'x' => x if vertical].
     */
    public static function equation(array $value): array {
        [[$x0, $y0], [$x1, $y1]] = $value;
        if (abs($x1 - $x0) < 1e-9) {
            return ['vertical' => true, 'm' => null, 'c' => null, 'x' => $x0];
        }
        $m = ($y1 - $y0) / ($x1 - $x0);
        return ['vertical' => false, 'm' => $m, 'c' => $y0 - $m * $x0, 'x' => null];
    }

    #[\Override]
    public function expression_vars($value): array {
        if ($value === null) {
            return [];
        }
        $vars = [];
        foreach ($value as $i => $xy) {
            $vars[$this->id . '_x' . $i] = $xy[0];
            $vars[$this->id . '_y' . $i] = $xy[1];
        }
        $eq = self::equation($value);
        if (!$eq['vertical']) {
            $vars[$this->id . '_m'] = $eq['m'];
            $vars[$this->id . '_c'] = $eq['c'];
        }
        return $vars;
    }

    #[\Override]
    public function to_response($value): array {
        if ($value === null) {
            return [];
        }
        $response = [];
        foreach ($value as $i => $xy) {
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
        return $this->display_name() . ' ' . self::format_xy($value[0]) . '–' . self::format_xy($value[1]);
    }
}
