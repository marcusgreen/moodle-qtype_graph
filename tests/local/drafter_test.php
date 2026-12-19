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

namespace qtype_graph\local\ai;

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/graph/tests/fixtures/fake_ai_backend.php');

/**
 * Tests for drafting questions with AI.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(drafter::class)]
final class drafter_test extends \advanced_testcase {
    /**
     * A good reply for "two points on y = 2x - 3".
     *
     * @param array $changes values to change in the draft.
     * @return string
     */
    protected static function reply(array $changes = []): string {
        return json_encode($changes + [
            'questiontext' => '<p>Plot two points on y = 2x − 3.</p><script>alert(1)</script>',
            'board' => ['xmin' => -5, 'xmax' => 5, 'ymin' => -5, 'ymax' => 5, 'xstep' => 1, 'ystep' => 1, 'snap' => 1],
            'variables' => '',
            'numvariants' => 1,
            'elements' => [
                ['kind' => 'point', 'id' => 'a', 'label' => 'A', 'answer' => [0, -3]],
                ['kind' => 'point', 'id' => 'b', 'label' => 'B', 'answer' => [2, 1]],
            ],
            'rules' => [
                ['type' => 'point_on_function', 'config' => ['element' => 'a', 'expr' => '2*x - 3'], 'weight' => 50,
                    'feedback' => 'A is off the line.'],
                ['type' => 'point_on_function', 'config' => ['element' => 'b', 'expr' => '2*x - 3'], 'weight' => 50,
                    'feedback' => '<b>B</b> is off the line.'],
            ],
        ]);
    }

    /**
     * Draft with canned replies.
     *
     * @param array $replies
     * @return array [result, backend]
     */
    protected function draft(array $replies): array {
        $backend = new fake_ai_backend($replies);
        $result = (new drafter($backend, \context_system::instance()))->draft('Two points on y = 2x - 3');
        return [$result, $backend];
    }

    public function test_good_reply(): void {
        // A reply wrapped in a Markdown code fence, as models often send.
        $fence = str_repeat(chr(96), 3);
        [$result, $backend] = $this->draft(["Here you are:\n{$fence}json\n" . self::reply() . "\n{$fence}"]);
        $this->assertSame('', $result['error']);
        $this->assertSame([], $result['problems']);
        $this->assertSame(1, $result['requests']);
        $this->assertCount(2, $result['elements']);
        $this->assertSame([0.5, 0.5], array_column($result['rules'], 'fraction'));
        $this->assertSame('B is off the line.', $result['rules'][1]['feedback']);
        $this->assertStringNotContainsString('<script', $result['questiontext']);
        $this->assertEquals(-5, $result['board']['xmin']);
        $this->assertStringContainsString('Two points on y = 2x - 3', $backend->prompts[0]);
    }

    public function test_problems_are_sent_back_once(): void {
        $bad = self::reply(['elements' => [['kind' => 'point', 'id' => 'a', 'label' => 'A', 'answer' => [0, -3]]]]);
        [$result, $backend] = $this->draft([$bad, self::reply()]);
        $this->assertSame(2, $result['requests']);
        $this->assertSame([], $result['problems']);
        $this->assertStringContainsString('It had these problems', $backend->prompts[1]);
        $this->assertStringContainsString('ruleconfig[1]', $backend->prompts[1]);
    }

    public function test_problems_left_are_reported(): void {
        // The model answer for B is not on the line, twice.
        $wrong = self::reply(['elements' => [
            ['kind' => 'point', 'id' => 'a', 'label' => 'A', 'answer' => [0, -3]],
            ['kind' => 'point', 'id' => 'b', 'label' => 'B', 'answer' => [2, 2]],
        ]]);
        [$result] = $this->draft([$wrong, $wrong]);
        $this->assertSame(2, $result['requests']);
        $this->assertArrayHasKey('elementsjson', $result['problems']);
        $this->assertCount(2, $result['elements']);
    }

    public function test_not_json(): void {
        $this->resetAfterTest();
        [$result] = $this->draft(['Sorry, I cannot help.', 'Still no.']);
        $this->assertNotSame('', $result['error']);
    }

    public function test_ai_error(): void {
        [$result] = $this->draft([[null, 'Rate limit reached']]);
        $this->assertSame('Rate limit reached', $result['error']);
        $this->assertSame(1, $result['requests']);
    }

    public function test_parse(): void {
        $this->assertSame(['a' => 1], drafter::parse('<think>{"x": 2}</think> answer: {"a": 1}'));
        $this->assertNull(drafter::parse('no json'));
        $this->assertNull(drafter::parse('[1, 2]'));
    }

    public function test_fractions(): void {
        $this->assertSame([0.5, 0.5], drafter::fractions([50, 50]));
        $this->assertSame([0.4, 0.4, 0.2], drafter::fractions([40, 40, 20]));
        // Not matching the allowed weights, or not given: shared evenly.
        $this->assertSame([0.3333333, 0.3333333, 0.3333333], drafter::fractions([30, 30, 30]));
        $this->assertSame([0.5, 0.5], drafter::fractions([null, 70]));
        $this->assertSame([], drafter::fractions([]));
    }
}
