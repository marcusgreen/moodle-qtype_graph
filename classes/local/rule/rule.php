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

use qtype_graph\local\element\element;
use qtype_graph\local\evaluator;
use qtype_graph\local\invalid_config_exception;

/**
 * Base class for grading rules.
 *
 * A rule looks at the values of one or more interactive elements and passes
 * or fails. The question grade is the sum of the fractions of passed rules.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class rule {
    /** Map of type => class name. */
    const TYPES = [
        'point_at' => point_at::class,
        'point_on_function' => point_on_function::class,
        'points_unordered' => points_unordered::class,
        'points_all_on' => points_all_on::class,
        'point_count' => point_count::class,
        'line_matches' => line_matches::class,
        'expression' => expression::class,
        'value_at' => value_at::class,
        'values_unordered' => values_unordered::class,
        'interval_matches' => interval_matches::class,
        'bar_heights' => bar_heights::class,
    ];

    /** @var array the rule configuration. */
    public readonly array $config;

    /** @var int id in qtype_graph_rules, used for feedback files. */
    public int $id = 0;

    /** @var float weight of the rule in the grade, 0..1. */
    public float $fraction = 0.0;

    /** @var string feedback shown when the rule fails. */
    public string $feedback = '';

    /** @var int format of $feedback. */
    public $feedbackformat = FORMAT_HTML;

    /**
     * Constructor.
     *
     * @param array $config decoded configuration.
     * @param element[] $elements id => element, used to check references.
     */
    public function __construct(array $config, array $elements) {
        $this->config = $config;
        $this->validate($elements);
    }

    /**
     * Factory.
     *
     * @param string $type key of TYPES.
     * @param array $config decoded configuration.
     * @param element[] $elements id => element.
     * @return rule
     */
    public static function create(string $type, array $config, array $elements): rule {
        if (!isset(self::TYPES[$type])) {
            throw new invalid_config_exception('errorruletype', s($type));
        }
        $class = self::TYPES[$type];
        return new $class($config, $elements);
    }

    /**
     * Rule type, matching a key of TYPES.
     *
     * @return string
     */
    abstract public function type(): string;

    /**
     * Check config. Throw invalid_config_exception on problems.
     *
     * @param element[] $elements id => element.
     */
    abstract protected function validate(array $elements): void;

    /**
     * Does the response pass this rule?
     *
     * @param array $values element id => value from element::read().
     * @param evaluator $ev evaluator with variant variables.
     * @param float $defaulttol tolerance to use when the rule sets none.
     * @return bool
     */
    abstract public function passes(array $values, evaluator $ev, float $defaulttol): bool;

    /**
     * Ids of elements this rule depends on. Used to clear wrong parts.
     *
     * @return string[]
     */
    public function element_ids(): array {
        return isset($this->config['element']) ? [$this->config['element']] : [];
    }

    /**
     * Response fields this rule depends on. Used to clear wrong parts.
     *
     * By default all the fields of its elements; a rule that looks at part
     * of an element (one bar of a chart) can say so.
     *
     * @param element[] $elements id => element.
     * @return string[]
     */
    public function field_names(array $elements): array {
        $fields = [];
        foreach ($this->element_ids() as $id) {
            if (isset($elements[$id])) {
                $fields = array_merge($fields, array_keys($elements[$id]->response_fields()));
            }
        }
        return $fields;
    }

    /**
     * The tolerance for this rule.
     *
     * @param evaluator $ev evaluator.
     * @param float $defaulttol fallback.
     * @return float
     */
    protected function tolerance(evaluator $ev, float $defaulttol): float {
        return isset($this->config['tol']) ? abs($ev->value($this->config['tol'])) : $defaulttol;
    }

    /**
     * Check config['element'] names an element of one of the given kinds.
     *
     * @param element[] $elements id => element.
     * @param string[] $kinds allowed kinds.
     */
    protected function require_element(array $elements, array $kinds): void {
        $id = $this->config['element'] ?? null;
        if (!is_string($id) || !isset($elements[$id]) || !in_array($elements[$id]->kind(), $kinds, true)) {
            throw new invalid_config_exception('errorruleelement', $this->type() . ': ' . s(json_encode($id)));
        }
    }

    /**
     * Check config keys hold numbers or expressions.
     *
     * @param string[] $keys required keys.
     * @param string[] $optional optional keys.
     */
    protected function require_numbers(array $keys, array $optional = ['tol']): void {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $this->config)) {
                throw new invalid_config_exception('errorrulemissing', $this->type() . '.' . $key);
            }
        }
        foreach (array_merge($keys, $optional) as $key) {
            if (array_key_exists($key, $this->config)) {
                element::validate_number_or_expression($this->config[$key], $this->type() . '.' . $key);
            }
        }
    }

    /**
     * Collect points from the element named by config['element'], whether it
     * is a single point or a point set.
     *
     * @param array $values element id => value.
     * @return array list of [x, y].
     */
    protected function points(array $values): array {
        $value = $values[$this->config['element']] ?? null;
        if ($value === null || $value === []) {
            return [];
        }
        return is_array($value[0]) ? $value : [$value];
    }
}
