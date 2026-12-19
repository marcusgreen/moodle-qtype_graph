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

/**
 * Tests for variable parsing, variant generation and the evaluator.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\qtype_graph\local\variants::class)]
#[CoversClass(\qtype_graph\local\evaluator::class)]
final class variants_test extends \advanced_testcase {
    public function test_parse(): void {
        $defs = variants::parse("# comment\na = {1, 2, 5}\nb = [1, 10]\nc = [0, 2, 0.5]\nd = a*b + c\n");
        $this->assertSame(['a', 'b', 'c', 'd'], array_column($defs, 'name'));
        $this->assertSame('set', $defs[0]['type']);
        $this->assertSame([1.0, 2.0, 5.0], $defs[0]['values']);
        $this->assertSame(0.5, $defs[2]['step']);
        $this->assertSame('expr', $defs[3]['type']);
    }

    /**
     * Invalid definitions.
     *
     * @return array
     */
    public static function bad_definitions_provider(): array {
        return [
            'reserved name' => ['x = [1, 2]'],
            'duplicate' => ["a = [1, 2]\na = [3, 4]"],
            'upper case' => ['A = [1, 2]'],
            'bad set' => ['a = {1, b}'],
            'reversed range' => ['a = [5, 1]'],
            'bad expression' => ['a = 2 *'],
        ];
    }

    /**
     * Test parse errors.
     *
     * @param string $text definitions.
     */
    #[DataProvider('bad_definitions_provider')]
    public function test_parse_errors(string $text): void {
        $this->resetAfterTest();
        $this->expectException(\moodle_exception::class);
        variants::parse($text);
    }

    public function test_generate_distinct_with_condition(): void {
        $defs = variants::parse("a = [1, 4]\nb = [1, 4]\nc = a + b");
        $sets = variants::generate($defs, 8, 'abs(a - b) > 0');
        $this->assertNotEmpty($sets);
        $this->assertLessThanOrEqual(8, count($sets));
        $seen = [];
        foreach ($sets as $vars) {
            $this->assertNotEquals($vars['a'], $vars['b']);
            $this->assertEquals($vars['a'] + $vars['b'], $vars['c']);
            $key = json_encode($vars);
            $this->assertArrayNotHasKey($key, $seen);
            $seen[$key] = true;
        }
    }

    public function test_generate_without_variables(): void {
        $this->assertSame([[]], variants::generate([], 10));
    }

    public function test_generate_impossible_condition(): void {
        $this->resetAfterTest();
        $this->expectException(\moodle_exception::class);
        variants::generate(variants::parse('a = [1, 3]'), 3, 'a > 5');
    }

    public function test_substitute(): void {
        $this->assertSame('Plot y = 3x + {z}', variants::substitute('Plot y = {a}x + {z}', ['a' => 3]));
    }

    public function test_evaluator(): void {
        $ev = new evaluator(['a' => 2]);
        $this->assertEqualsWithDelta(7.0, $ev->evaluate('a*x + 1', ['x' => 3]), 1e-9);
        $this->assertEqualsWithDelta(pi(), $ev->evaluate('pi'), 1e-9);
        $this->assertSame(4.0, $ev->value('a^2'));
        $this->assertSame(1.5, $ev->value(1.5));
        $this->assertNull(evaluator::syntax_error('sin(x) + 1'));
        $this->assertNotNull(evaluator::syntax_error('sin(x +'));
    }

    public function test_sample_breaks_at_undefined(): void {
        $points = (new evaluator())->sample('1/x', -1, 1, 2);
        $this->assertCount(3, $points);
        $this->assertNull($points[1]);
        $this->assertEqualsWithDelta(-1.0, $points[0][1], 1e-9);
    }
}
