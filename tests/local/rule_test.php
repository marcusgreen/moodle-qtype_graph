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

namespace qtype_graph\local;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_graph\local\element\element;
use qtype_graph\local\element\interval;
use qtype_graph\local\rule\rule;

/**
 * Tests for grading rules and element validation.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\qtype_graph\local\rule\rule::class)]
#[CoversClass(\qtype_graph\local\element\element::class)]
final class rule_test extends \advanced_testcase {
    /**
     * Elements used by the tests.
     *
     * @return element[]
     */
    protected static function elements(): array {
        $elements = [];
        foreach (
            [
            ['kind' => 'point', 'id' => 'a'],
            ['kind' => 'pointset', 'id' => 's', 'min' => 0, 'max' => 5],
            ['kind' => 'line', 'id' => 'l'],
            ['kind' => 'function', 'id' => 'f', 'expr' => 'x^2'],
            ['kind' => 'interval', 'id' => 'i'],
            ['kind' => 'bars', 'id' => 'b', 'categories' => ['A', 'B', 'C']],
            ] as $config
        ) {
            $element = element::create($config);
            $elements[$element->id] = $element;
        }
        return $elements;
    }

    /**
     * Rule cases.
     *
     * @return array
     */
    public static function rule_provider(): array {
        return [
            'point_at pass' => ['point_at', ['element' => 'a', 'x' => 2, 'y' => 'k'], ['a' => [2.2, 3]], true],
            'point_at fail' => ['point_at', ['element' => 'a', 'x' => 2, 'y' => 3], ['a' => [2.6, 3]], false],
            'point_at custom tol' => ['point_at', ['element' => 'a', 'x' => 2, 'y' => 3, 'tol' => 1], ['a' => [2.9, 3]], true],
            'point_at unplaced' => ['point_at', ['element' => 'a', 'x' => 2, 'y' => 3], ['a' => null], false],
            'on function pass' => ['point_on_function', ['element' => 'a', 'expr' => '2*x - 3'], ['a' => [2, 1]], true],
            'on function fail' => ['point_on_function', ['element' => 'a', 'expr' => '2*x - 3'], ['a' => [2, 2]], false],
            'on function undefined' => ['point_on_function', ['element' => 'a', 'expr' => '1/x'], ['a' => [0, 0]], false],
            'unordered pass' => ['points_unordered', ['element' => 's', 'targets' => [[-2, 0], [2, 0]]],
                ['s' => [[2, 0], [-2, 0]]], true],
            'unordered duplicate' => ['points_unordered', ['element' => 's', 'targets' => [[-2, 0], [2, 0]]],
                ['s' => [[2, 0], [2, 0]]], false],
            'unordered count' => ['points_unordered', ['element' => 's', 'targets' => [[-2, 0], [2, 0]]],
                ['s' => [[2, 0], [-2, 0], [0, 0]]], false],
            'all on pass' => ['points_all_on', ['element' => 's', 'expr' => 'x^2'], ['s' => [[1, 1], [2, 4], [-3, 9]]], true],
            'all on fail' => ['points_all_on', ['element' => 's', 'expr' => 'x^2'], ['s' => [[1, 1], [2, 5]]], false],
            'all on empty' => ['points_all_on', ['element' => 's', 'expr' => 'x^2'], ['s' => []], false],
            'count pass' => ['point_count', ['element' => 's', 'min' => 2, 'max' => 3], ['s' => [[0, 0], [1, 1]]], true],
            'count fail' => ['point_count', ['element' => 's', 'min' => 2, 'max' => 3], ['s' => [[0, 0]]], false],
            'line pass' => ['line_matches', ['element' => 'l', 'slope' => 2, 'intercept' => -3],
                ['l' => [[0, -3], [2, 1]]], true],
            'line fail' => ['line_matches', ['element' => 'l', 'slope' => 2, 'intercept' => -3],
                ['l' => [[0, -3], [2, 2]]], false],
            'vertical pass' => ['line_matches', ['element' => 'l', 'x' => 4], ['l' => [[4, 0], [4, 3]]], true],
            'vertical fail' => ['line_matches', ['element' => 'l', 'x' => 4], ['l' => [[4, 0], [5, 3]]], false],
            'expression pass' => ['expression', ['expr' => 'abs(a_y - 2*a_x + 3) < 0.1'], ['a' => [2, 1]], true],
            'expression fail' => ['expression', ['expr' => 'abs(a_y - 2*a_x + 3) < 0.1'], ['a' => [2, 2]], false],
            'expression missing' => ['expression', ['expr' => 'a_x > 0'], ['a' => null], false],
            'value_at pass' => ['value_at', ['element' => 'a', 'value' => 3], ['a' => [3.2, 0]], true],
            'value_at fail' => ['value_at', ['element' => 'a', 'value' => 3], ['a' => [3.4, 0]], false],
            'values pass' => ['values_unordered', ['element' => 's', 'values' => [-2, 3]], ['s' => [[3, 0], [-2, 0]]], true],
            'values extra point' => ['values_unordered', ['element' => 's', 'values' => [-2, 3]],
                ['s' => [[3, 0], [-2, 0], [1, 0]]], false],
            'interval pass' => ['interval_matches', ['element' => 'i', 'from' => -2, 'from_closed' => false, 'to' => 3,
                'to_closed' => true], ['i' => interval::to_value([[3, 'closed'], [-2, 'open']])], true],
            'interval wrong end type' => ['interval_matches', ['element' => 'i', 'from' => -2, 'from_closed' => false,
                'to' => 3, 'to_closed' => true], ['i' => interval::to_value([[-2, 'closed'], [3, 'closed']])], false],
            'interval ray pass' => ['interval_matches', ['element' => 'i', 'from' => 1, 'from_closed' => false, 'to' => null],
                ['i' => interval::to_value([[1, 'open'], [10, 'inf']])], true],
            'interval ray needs infinity' => ['interval_matches', ['element' => 'i', 'from' => 1, 'from_closed' => false,
                'to' => null], ['i' => interval::to_value([[1, 'open'], [10, 'closed']])], false],
            'interval unanswered' => ['interval_matches', ['element' => 'i', 'from' => 1, 'from_closed' => false,
                'to' => null], ['i' => null], false],
            'bars pass' => ['bar_heights', ['element' => 'b', 'heights' => [1, 'k', 0]], ['b' => [1.2, 3, 0]], true],
            'bars fail' => ['bar_heights', ['element' => 'b', 'heights' => [1, 3, 0]], ['b' => [1, 3, 1]], false],
            'bars one bar' => ['bar_heights', ['element' => 'b', 'heights' => [null, 3, null]], ['b' => [9, 3, 9]], true],
            'bars unanswered' => ['bar_heights', ['element' => 'b', 'heights' => [null, 3, null]], ['b' => null], false],
            'bars total' => ['expression', ['expr' => 'b_total == 10 && b_y1 > b_y0'], ['b' => [2, 5, 3]], true],
            'expression precedence' => ['expression', ['expr' => 'a_x + a_y > 2 && a_x != 0'], ['a' => [2, 1]], true],
        ];
    }

    /**
     * Test rule evaluation.
     *
     * @param string $type rule type.
     * @param array $config rule config.
     * @param array $values element values.
     * @param bool $expected whether the rule passes.
     */
    #[DataProvider('rule_provider')]
    public function test_rule(string $type, array $config, array $values, bool $expected): void {
        $elements = self::elements();
        $rule = rule::create($type, $config, $elements);
        $vars = [];
        foreach ($values as $id => $value) {
            $vars += $elements[$id]->expression_vars($value);
        }
        $ev = (new evaluator(['k' => 3]))->with($vars);
        $this->assertSame($expected, $rule->passes($values, $ev, 0.25));
    }

    /**
     * Invalid rule configs.
     *
     * @return array
     */
    public static function bad_rule_provider(): array {
        return [
            'unknown type' => ['nonsense', ['element' => 'a']],
            'missing element' => ['point_at', ['element' => 'zz', 'x' => 1, 'y' => 1]],
            'wrong kind' => ['point_count', ['element' => 'a', 'min' => 1, 'max' => 2]],
            'missing x' => ['point_at', ['element' => 'a', 'y' => 1]],
            'bad expression' => ['expression', ['expr' => '1 +']],
            'no slope' => ['line_matches', ['element' => 'l']],
            'interval closedness missing' => ['interval_matches', ['element' => 'i', 'from' => 1, 'to' => 2, 'to_closed' => true]],
            'interval both infinite' => ['interval_matches', ['element' => 'i', 'from' => null, 'to' => null]],
            'value_at on a set' => ['value_at', ['element' => 's', 'value' => 1]],
            'bar heights wrong count' => ['bar_heights', ['element' => 'b', 'heights' => [1, 2]]],
            'bar heights all skipped' => ['bar_heights', ['element' => 'b', 'heights' => [null, null, null]]],
            'bar heights on a point' => ['bar_heights', ['element' => 'a', 'heights' => [1]]],
        ];
    }

    /**
     * Test rule validation.
     *
     * @param string $type rule type.
     * @param array $config rule config.
     */
    #[DataProvider('bad_rule_provider')]
    public function test_bad_rule(string $type, array $config): void {
        $this->resetAfterTest();
        $this->expectException(invalid_config_exception::class);
        rule::create($type, $config, self::elements());
    }

    /**
     * Invalid element configs.
     *
     * @return array
     */
    public static function bad_element_provider(): array {
        return [
            'unknown kind' => [['kind' => 'blob', 'id' => 'a']],
            'bad id' => [['kind' => 'point', 'id' => 'A']],
            'bad start' => [['kind' => 'point', 'id' => 'a', 'start' => [1]]],
            'set min > max' => [['kind' => 'pointset', 'id' => 's', 'min' => 3, 'max' => 2]],
            'line style' => [['kind' => 'line', 'id' => 'l', 'style' => 'curve']],
            'function expr' => [['kind' => 'function', 'id' => 'f', 'expr' => 'x +']],
            'interval end type' => [['kind' => 'interval', 'id' => 'i', 'answer' => [[1, 'half'], [2, 'open']]]],
            'interval one end' => [['kind' => 'interval', 'id' => 'i', 'start' => [[1, 'open']]]],
            'unknown shape' => [['kind' => 'point', 'id' => 'a', 'shape' => 'hexagon']],
            'unknown colour' => [['kind' => 'fixedpoint', 'id' => 'q', 'at' => [1, 1], 'colour' => 'pink']],
            'unknown size' => [['kind' => 'line', 'id' => 'l', 'size' => 'huge']],
            'bars no categories' => [['kind' => 'bars', 'id' => 'b', 'categories' => []]],
            'bars blank category' => [['kind' => 'bars', 'id' => 'b', 'categories' => ['A', ' ']]],
            'bars short answer' => [['kind' => 'bars', 'id' => 'b', 'categories' => ['A', 'B'], 'answer' => [1]]],
            'bars fixed out of range' => [['kind' => 'bars', 'id' => 'b', 'categories' => ['A', 'B'], 'fixed' => [2]]],
            'bars all fixed' => [['kind' => 'bars', 'id' => 'b', 'categories' => ['A', 'B'], 'fixed' => [0, 1]]],
        ];
    }

    /**
     * Test element validation.
     *
     * @param array $config element config.
     */
    #[DataProvider('bad_element_provider')]
    public function test_bad_element(array $config): void {
        $this->resetAfterTest();
        $this->expectException(invalid_config_exception::class);
        element::create($config);
    }

    public function test_interval_element(): void {
        $element = element::create(['kind' => 'interval', 'id' => 'i', 'label' => 'I',
            'answer' => [[3, 'closed'], ['k', 'open']]]);
        $ev = new evaluator(['k' => -2]);
        // The ends are sorted, whatever order they were given in.
        $value = $element->model_value($ev);
        $this->assertSame([-2.0, false, 3.0, true], [$value['lo'], $value['loclosed'], $value['hi'], $value['hiclosed']]);
        $this->assertSame('I (-2, 3]', $element->summarise($value));
        $response = $element->to_response($value);
        $this->assertEquals($value, $element->read($response, $ev));
        $this->assertNull($element->read(['i_x0' => '1', 'i_e0' => 'open', 'i_x1' => '2'], $ev));
        $ray = interval::to_value([[1, 'closed'], [9, 'inf']]);
        $this->assertSame('I [1, ∞)', $element->summarise($ray));
        $this->assertSame(['i_loc' => 1, 'i_hic' => 0, 'i_lo' => 1], $element->expression_vars($ray));
    }

    public function test_bars_element(): void {
        $element = element::create(['kind' => 'bars', 'id' => 'b', 'label' => 'Pets', 'categories' => ['Cat', 'Dog', 'Fish'],
            'start' => [4, 0, 0], 'fixed' => [0], 'answer' => [1, 'k', 2]]);
        $ev = new evaluator(['k' => 6]);
        // Fixed bars have no field, and always count at their start height.
        $this->assertSame(['b_y1', 'b_y2'], array_keys($element->response_fields()));
        $value = $element->model_value($ev);
        $this->assertSame([4.0, 6.0, 2.0], $value);
        $this->assertSame(['b_y1' => '6', 'b_y2' => '2'], $element->to_response($value));
        $this->assertSame($value, $element->read($element->to_response($value), $ev));
        // No answer until a bar is set; then untouched bars count at their start height.
        $this->assertNull($element->read([], $ev));
        $this->assertSame([4.0, 3.0, 0.0], $element->read(['b_y1' => '3'], $ev));
        $this->assertSame('Pets: Cat 4, Dog 6, Fish 2', $element->summarise($value));
        $this->assertSame(['b_total' => 12.0, 'b_y0' => 4.0, 'b_y1' => 6.0, 'b_y2' => 2.0], $element->expression_vars($value));
        $data = $element->export_for_js($ev, \qtype_graph\local\board::normalise(['type' => 'bar']));
        $this->assertSame(
            [['Cat', 'Dog', 'Fish'], [4.0, 0.0, 0.0], [0], false],
            [$data['categories'], $data['start'], $data['fixed'], $data['touching']]
        );
    }

    public function test_look_is_exported(): void {
        $element = element::create(['kind' => 'point', 'id' => 'a', 'shape' => 'star', 'colour' => 'blue', 'size' => 'large']);
        $data = $element->export_for_js(new evaluator(), \qtype_graph\local\board::normalise([]));
        $this->assertSame(['star', 'blue', 'large'], [$data['shape'], $data['colour'], $data['size']]);
        // Defaults are left out.
        $plain = element::create(['kind' => 'point', 'id' => 'b'])
            ->export_for_js(new evaluator(), \qtype_graph\local\board::normalise([]));
        $this->assertArrayNotHasKey('shape', $plain);
    }

    public function test_expression_element_ids(): void {
        $rule = rule::create('expression', ['expr' => 'a_x + l_m > s_n'], self::elements());
        $this->assertEqualsCanonicalizing(['a', 'l', 's'], $rule->element_ids());
    }
}
