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
 * The bars of a bar chart, one per category; students drag the bar tops.
 *
 * The categories belong to the element rather than the board, so the
 * response fields are known without the board. A bar board has exactly one
 * bars element. Bar i stands at x = i + 1.
 *
 * Config: id, label, categories ["A", "B", ...], start [h, ...] (optional,
 * default 0), answer [h, ...] (optional model answer), fixed [i, ...]
 * (optional: bars students cannot move, shown at their start height),
 * touching (optional: no gaps between bars, as in a histogram), colour.
 * Response fields: {id}_y{i} for each bar that is not fixed.
 * Value: list of heights, one per category.
 * Expression variables: {id}_y0 ... {id}_y{n-1} and {id}_total.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bars extends element {
    /** Most categories on one chart. */
    const MAX_CATEGORIES = 20;

    #[\Override]
    public function kind(): string {
        return 'bars';
    }

    #[\Override]
    public function is_interactive(): bool {
        return true;
    }

    #[\Override]
    protected function validate(): void {
        $categories = $this->config['categories'] ?? null;
        if (
            !is_array($categories) || !array_is_list($categories) || !$categories
            || count($categories) > self::MAX_CATEGORIES
            || array_filter($categories, fn($c) => !is_string($c) || trim($c) === '')
        ) {
            throw new invalid_config_exception('errorbarscategories', (object) ['id' => $this->id,
                'max' => self::MAX_CATEGORIES]);
        }
        $n = count($categories);
        foreach (['start', 'answer'] as $key) {
            $heights = $this->config[$key] ?? null;
            if ($heights === null) {
                continue;
            }
            if (!is_array($heights) || !array_is_list($heights) || count($heights) !== $n) {
                throw new invalid_config_exception('errorbarsheights', (object) ['where' => $this->id . '.' . $key, 'n' => $n]);
            }
            foreach ($heights as $h) {
                self::validate_number_or_expression($h, $this->id . '.' . $key);
            }
        }
        $fixed = $this->config['fixed'] ?? [];
        if (!is_array($fixed) || array_filter($fixed, fn($i) => !is_int($i) || $i < 0 || $i >= $n)) {
            throw new invalid_config_exception('errorbarsfixed', $this->id);
        }
        if (count(array_unique($fixed)) >= $n) {
            throw new invalid_config_exception('errorbarsallfixed', $this->id);
        }
        $this->validate_look();
    }

    /**
     * Category names.
     *
     * @return string[]
     */
    public function categories(): array {
        return $this->config['categories'];
    }

    /**
     * Indexes of the bars students can move.
     *
     * @return int[]
     */
    public function movable(): array {
        return array_values(array_diff(array_keys($this->categories()), $this->config['fixed'] ?? []));
    }

    /**
     * Evaluate a list of heights, or the start heights (default 0).
     *
     * @param mixed $heights list or null.
     * @param evaluator $ev
     * @return float[]|null
     */
    protected function eval_heights($heights, evaluator $ev): ?array {
        if (!is_array($heights)) {
            return null;
        }
        return array_map(fn($h) => $ev->value($h), $heights);
    }

    /**
     * Start heights, 0 where none is given.
     *
     * @param evaluator $ev
     * @return float[]
     */
    protected function start(evaluator $ev): array {
        return $this->eval_heights($this->config['start'] ?? null, $ev) ?? array_fill(0, count($this->categories()), 0.0);
    }

    #[\Override]
    public function export_for_js(evaluator $ev, array $board): array {
        return parent::export_for_js($ev, $board) + [
            'categories' => $this->categories(),
            'start' => $this->start($ev),
            'fixed' => array_values($this->config['fixed'] ?? []),
            'touching' => !empty($this->config['touching']),
            'fields' => ['prefix' => $this->id . '_'],
        ];
    }

    #[\Override]
    public function model_value(evaluator $ev) {
        $answer = $this->eval_heights($this->config['answer'] ?? null, $ev);
        if ($answer === null) {
            return null;
        }
        // Fixed bars cannot be moved, so their height is always the start height.
        $start = $this->start($ev);
        foreach ($this->config['fixed'] ?? [] as $i) {
            $answer[$i] = $start[$i];
        }
        return $answer;
    }

    #[\Override]
    public function response_fields(): array {
        $fields = [];
        foreach ($this->movable() as $i) {
            $fields[$this->id . '_y' . $i] = PARAM_RAW_TRIMMED;
        }
        return $fields;
    }

    #[\Override]
    public function read(array $response, evaluator $ev) {
        $heights = $this->start($ev);
        $any = false;
        foreach ($this->movable() as $i) {
            $v = $response[$this->id . '_y' . $i] ?? '';
            if (is_numeric($v) && is_finite((float) $v)) {
                $heights[$i] = (float) $v;
                $any = true;
            }
        }
        // Untouched bars are no answer yet; once any bar is set, the rest count at their start height.
        return $any ? $heights : null;
    }

    #[\Override]
    public function expression_vars($value): array {
        if ($value === null) {
            return [];
        }
        $vars = [$this->id . '_total' => array_sum($value)];
        foreach ($value as $i => $h) {
            $vars[$this->id . '_y' . $i] = $h;
        }
        return $vars;
    }

    #[\Override]
    public function to_response($value): array {
        if ($value === null) {
            return [];
        }
        $response = [];
        foreach ($this->movable() as $i) {
            $response[$this->id . '_y' . $i] = (string) $value[$i];
        }
        return $response;
    }

    #[\Override]
    public function summarise($value): string {
        if ($value === null) {
            return '';
        }
        $parts = [];
        foreach ($this->categories() as $i => $name) {
            $parts[] = $name . ' ' . format_float($value[$i], -1);
        }
        $label = (string) ($this->config['label'] ?? '');
        return ($label !== '' ? $label . ': ' : '') . implode(', ', $parts);
    }
}
