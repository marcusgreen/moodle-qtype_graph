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

/**
 * A single point the student drags.
 *
 * Config: id, label, start [x, y] (optional; without it the point starts in the tray),
 * answer [x, y] (optional model answer).
 * Response fields: {id}_x, {id}_y.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class point extends element {
    #[\Override]
    public function kind(): string {
        return 'point';
    }

    #[\Override]
    public function is_interactive(): bool {
        return true;
    }

    #[\Override]
    protected function validate(): void {
        $this->validate_xy('start', false);
        $this->validate_xy('answer', false);
    }

    #[\Override]
    public function model_value(evaluator $ev) {
        return self::eval_xy($this->config['answer'] ?? null, $ev);
    }

    #[\Override]
    public function export_for_js(evaluator $ev, array $board): array {
        return parent::export_for_js($ev, $board) + [
            'start' => self::eval_xy($this->config['start'] ?? null, $ev),
            'fields' => ['x' => $this->id . '_x', 'y' => $this->id . '_y'],
        ];
    }

    #[\Override]
    public function response_fields(): array {
        return [$this->id . '_x' => PARAM_RAW_TRIMMED, $this->id . '_y' => PARAM_RAW_TRIMMED];
    }

    #[\Override]
    public function read(array $response, evaluator $ev) {
        return self::read_xy($response, $this->id . '_x', $this->id . '_y');
    }

    #[\Override]
    public function expression_vars($value): array {
        if ($value === null) {
            return [];
        }
        return [$this->id . '_x' => $value[0], $this->id . '_y' => $value[1]];
    }

    #[\Override]
    public function to_response($value): array {
        if ($value === null) {
            return [];
        }
        return [$this->id . '_x' => (string) $value[0], $this->id . '_y' => (string) $value[1]];
    }

    #[\Override]
    public function summarise($value): string {
        if ($value === null) {
            return '';
        }
        return $this->display_name() . ' ' . self::format_xy($value);
    }
}
