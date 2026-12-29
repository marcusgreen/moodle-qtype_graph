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

/**
 * Tests for building a definition from raw form values.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(definition::class)]
final class definition_test extends \advanced_testcase {
    /**
     * Build with defaults for anything not given.
     *
     * @param array $overrides
     * @return definition
     */
    protected static function build(array $overrides = []): definition {
        $v = $overrides + [
            'board' => [],
            'variables' => '',
            'condition' => '',
            'numvariants' => 1,
            'elements' => json_encode([['kind' => 'point', 'id' => 'a', 'answer' => [2, 1]]]),
            'rules' => [0 => ['type' => 'point_on_function', 'config' => ['element' => 'a', 'expr' => '2*x - 3'], 'fraction' => 1]],
            'seed' => null,
        ];
        return definition::build(
            $v['board'],
            $v['variables'],
            $v['condition'],
            $v['numvariants'],
            $v['elements'],
            $v['rules'],
            null,
            $v['seed']
        );
    }

    public function test_valid(): void {
        $def = self::build();
        $def->check_variants();
        $this->assertSame([], $def->errors);
        $this->assertSame(['a'], array_keys($def->elements));
        $this->assertCount(1, $def->rules);
    }

    public function test_errors_are_keyed_by_field(): void {
        $this->assertArrayHasKey('xmin', self::build(['board' => ['xmin' => 5, 'xmax' => 1]])->errors);
        $this->assertArrayHasKey('variables', self::build(['variables' => 'x = [1, 2]'])->errors);
        $this->assertArrayHasKey('elementsjson', self::build(['elements' => '[{'])->errors);
        $this->assertArrayHasKey('ruleconfig[3]', self::build(['rules' => [3 => ['type' => 'point_at',
            'config' => ['element' => 'zz', 'x' => 1, 'y' => 1], 'fraction' => 1]]])->errors);
        $this->assertArrayHasKey('rulefraction[0]', self::build(['rules' => [0 => ['type' => 'point_on_function',
            'config' => ['element' => 'a', 'expr' => '2*x - 3'], 'fraction' => 0.5]]])->errors);
        $this->assertArrayHasKey('ruletype[0]', self::build(['rules' => []])->errors);
    }

    public function test_board_allows_kinds(): void {
        // A line cannot go on a number line, and an interval needs one.
        $def = self::build(['board' => ['type' => 'numberline'], 'elements' => json_encode([
            ['kind' => 'line', 'id' => 'a'],
        ]), 'rules' => [0 => ['type' => 'line_matches', 'config' => ['element' => 'a', 'x' => 1], 'fraction' => 1]]]);
        $this->assertArrayHasKey('elementsjson', $def->errors);
        $def = self::build(['elements' => json_encode([['kind' => 'interval', 'id' => 'a']]),
            'rules' => [0 => ['type' => 'interval_matches', 'config' => ['element' => 'a', 'from' => 1,
                'from_closed' => true, 'to' => null], 'fraction' => 1]]]);
        $this->assertArrayHasKey('elementsjson', $def->errors);
        $def = self::build(['board' => ['type' => 'numberline'], 'elements' => json_encode([
            ['kind' => 'interval', 'id' => 'a', 'answer' => [[1, 'closed'], [5, 'inf']]],
        ]), 'rules' => [0 => ['type' => 'interval_matches', 'config' => ['element' => 'a', 'from' => 1,
            'from_closed' => true, 'to' => null], 'fraction' => 1]]]);
        $def->check_variants();
        $this->assertSame([], $def->errors);
        $this->assertEquals(1, $def->board['ymax']);
    }

    public function test_bar_chart_has_one_bars_element(): void {
        $bars = ['kind' => 'bars', 'id' => 'b', 'categories' => ['A', 'B'], 'answer' => [2, 3]];
        $rule = [0 => ['type' => 'bar_heights', 'config' => ['element' => 'b', 'heights' => [2, 3]], 'fraction' => 1]];
        $def = self::build(['board' => ['type' => 'bar', 'ymin' => 0], 'elements' => json_encode([$bars]), 'rules' => $rule]);
        $def->check_variants();
        $this->assertSame([], $def->errors);
        // The x settings are not used on a bar chart.
        $this->assertEquals([0, 1], [$def->board['xmin'], $def->board['xmax']]);
        // No bars, two sets of bars, or anything else on the board are all refused.
        $def = self::build(['board' => ['type' => 'bar'], 'elements' => json_encode([$bars, ['id' => 'c'] + $bars]),
            'rules' => $rule]);
        $this->assertArrayHasKey('elementsjson', $def->errors);
        $def = self::build(['board' => ['type' => 'bar'], 'elements' => json_encode([$bars, ['kind' => 'point', 'id' => 'a']]),
            'rules' => $rule]);
        $this->assertArrayHasKey('elementsjson', $def->errors);
        // And bars only go on a bar chart.
        $def = self::build(['elements' => json_encode([$bars]), 'rules' => $rule]);
        $this->assertArrayHasKey('elementsjson', $def->errors);
    }

    public function test_model_answer_must_score_full_marks(): void {
        $def = self::build(['elements' => json_encode([['kind' => 'point', 'id' => 'a', 'answer' => [2, 2]]])]);
        $def->check_variants();
        $this->assertArrayHasKey('elementsjson', $def->errors);
    }

    public function test_seeded_variants_repeat(): void {
        $a = self::build(['variables' => "a = [1, 100]", 'numvariants' => 5, 'seed' => 42])->datasets;
        $b = self::build(['variables' => "a = [1, 100]", 'numvariants' => 5, 'seed' => 42])->datasets;
        $this->assertSame($a, $b);
        $this->assertCount(5, $a);
    }

    public function test_question_for_variant(): void {
        $def = self::build(['variables' => "k = {1, 2, 3}", 'numvariants' => 3, 'seed' => 1,
            'rules' => [0 => ['type' => 'point_at', 'config' => ['element' => 'a', 'x' => 'k', 'y' => 1], 'fraction' => 1]],
            'elements' => json_encode([['kind' => 'point', 'id' => 'a']])]);
        $this->assertSame([], $def->errors);
        $q = $def->question(2);
        $k = $def->datasets[1]['k'];
        $this->assertEquals(1, $q->grade_response(['a_x' => (string) $k, 'a_y' => '1'])[0]);
    }
}
