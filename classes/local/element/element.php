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
 * Base class for anything drawn on the board.
 *
 * Config is the decoded JSON stored in qtype_graph_elements.config. Numeric
 * config values may be expressions using question variables.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class element {
    /** Map of kind => class name. */
    const KINDS = [
        'point' => point::class,
        'pointset' => pointset::class,
        'line' => line::class,
        'function' => fixed_function::class,
        'fixedpoint' => fixed_point::class,
        'interval' => interval::class,
        'bars' => bars::class,
    ];

    /** Marker shapes. The first is the default. */
    const SHAPES = ['circle', 'square', 'triangle', 'diamond', 'star', 'cross'];

    /** Colours, matching COLOURS in amd/src/renderer/svg.js. */
    const COLOURS = ['red', 'blue', 'green', 'purple', 'orange', 'black'];

    /** Marker sizes. */
    const SIZES = ['small', 'medium', 'large'];

    /** @var string unique id, lower case, used in response field names and expressions. */
    public readonly string $id;

    /** @var array the element configuration. */
    public readonly array $config;

    /**
     * Constructor.
     *
     * @param array $config decoded configuration including 'id'.
     */
    public function __construct(array $config) {
        $id = $config['id'] ?? '';
        if (!is_string($id) || !preg_match('~^[a-z][a-z0-9]{0,15}$~', $id)) {
            throw new invalid_config_exception('errorelementid', s(json_encode($id)));
        }
        $this->id = $id;
        $this->config = $config;
        $this->validate_look();
        $this->validate();
    }

    /**
     * Factory.
     *
     * @param array $config decoded configuration including 'kind'.
     * @return element
     */
    public static function create(array $config): element {
        $kind = $config['kind'] ?? '';
        if (!is_string($kind) || !isset(self::KINDS[$kind])) {
            throw new invalid_config_exception('errorelementkind', s(json_encode($kind)));
        }
        $class = self::KINDS[$kind];
        return new $class($config);
    }

    /**
     * Element kind, matching a key of KINDS.
     *
     * @return string
     */
    abstract public function kind(): string;

    /**
     * Whether the student can move this element.
     *
     * @return bool
     */
    abstract public function is_interactive(): bool;

    /**
     * Check config. Throw invalid_config_exception on problems.
     */
    protected function validate(): void {
    }

    /**
     * Check the optional look settings: shape, colour and size.
     */
    protected function validate_look(): void {
        foreach (['shape' => self::SHAPES, 'colour' => self::COLOURS, 'size' => self::SIZES] as $key => $allowed) {
            if (isset($this->config[$key]) && !in_array($this->config[$key], $allowed, true)) {
                throw new invalid_config_exception('errorelementlook', (object) ['where' => $this->id . '.' . $key,
                    'allowed' => implode(', ', $allowed)]);
            }
        }
    }

    /**
     * Data passed to the JavaScript renderer, with expressions evaluated.
     *
     * @param evaluator $ev evaluator holding the variant's variables.
     * @param array $board board settings.
     * @return array
     */
    public function export_for_js(evaluator $ev, array $board): array {
        $data = [
            'id' => $this->id,
            'kind' => $this->kind(),
            'label' => (string) ($this->config['label'] ?? ''),
            'interactive' => $this->is_interactive(),
        ];
        foreach (['shape', 'colour', 'size'] as $key) {
            if (isset($this->config[$key])) {
                $data[$key] = $this->config[$key];
            }
        }
        return $data;
    }

    /**
     * Response fields this element uses.
     *
     * @return array field name => PARAM_ type.
     */
    public function response_fields(): array {
        return [];
    }

    /**
     * Extract this element's value from a response.
     *
     * @param array $response the response.
     * @param evaluator $ev evaluator, for start positions that use variables.
     * @return mixed null if the element has no value.
     */
    public function read(array $response, evaluator $ev) {
        return null;
    }

    /**
     * The teacher's model answer for this element, from config['answer'].
     *
     * Used for the right answer in review and for get_correct_response().
     *
     * @param evaluator $ev evaluator holding the variant's variables.
     * @return mixed value in the same form as read(), or null.
     */
    public function model_value(evaluator $ev) {
        return null;
    }

    /**
     * Variables this element contributes to expression rules.
     *
     * @param mixed $value as returned by read().
     * @return array name => number.
     */
    public function expression_vars($value): array {
        return [];
    }

    /**
     * Convert a value back into response fields.
     *
     * @param mixed $value as returned by read().
     * @return array field => string.
     */
    public function to_response($value): array {
        return [];
    }

    /**
     * Human readable summary of the value.
     *
     * @param mixed $value as returned by read().
     * @return string
     */
    public function summarise($value): string {
        return '';
    }

    /**
     * Name to show students.
     *
     * @return string
     */
    public function display_name(): string {
        return (string) ($this->config['label'] ?? '') ?: $this->id;
    }

    /**
     * Read a coordinate pair from response fields.
     *
     * @param array $response the response.
     * @param string $xfield name of x field.
     * @param string $yfield name of y field.
     * @return array|null [x, y] or null if either is missing or not numeric.
     */
    protected static function read_xy(array $response, string $xfield, string $yfield): ?array {
        $x = $response[$xfield] ?? '';
        $y = $response[$yfield] ?? '';
        if (!is_numeric($x) || !is_numeric($y)) {
            return null;
        }
        $x = (float) $x;
        $y = (float) $y;
        if (!is_finite($x) || !is_finite($y)) {
            return null;
        }
        return [$x, $y];
    }

    /**
     * Evaluate a configured [x, y] pair.
     *
     * @param mixed $pair config value expected to be [x, y].
     * @param evaluator $ev the evaluator.
     * @return array|null [x, y] or null if not set.
     */
    protected static function eval_xy($pair, evaluator $ev): ?array {
        if (!is_array($pair) || count($pair) !== 2) {
            return null;
        }
        return [$ev->value($pair[0]), $ev->value($pair[1])];
    }

    /**
     * Format a point for summaries.
     *
     * @param array $xy [x, y].
     * @return string
     */
    protected static function format_xy(array $xy): string {
        return '(' . format_float($xy[0], -1) . ', ' . format_float($xy[1], -1) . ')';
    }

    /**
     * Check a config value is a pair of numbers or expressions.
     *
     * @param string $key config key.
     * @param bool $required whether the key must be present.
     */
    protected function validate_xy(string $key, bool $required): void {
        $pair = $this->config[$key] ?? null;
        if ($pair === null && !$required) {
            return;
        }
        if (!is_array($pair) || count($pair) !== 2) {
            throw new invalid_config_exception('errorelementxy', $this->id . '.' . $key);
        }
        foreach ($pair as $v) {
            self::validate_number_or_expression($v, $this->id . '.' . $key);
        }
    }

    /**
     * Check a value is a number or a valid expression.
     *
     * @param mixed $value the value.
     * @param string $where description for error messages.
     */
    public static function validate_number_or_expression($value, string $where): void {
        if (is_int($value) || is_float($value) || is_numeric($value)) {
            return;
        }
        if (!is_string($value) || evaluator::syntax_error($value) !== null) {
            throw new invalid_config_exception('errorelementnumber', $where);
        }
    }
}
