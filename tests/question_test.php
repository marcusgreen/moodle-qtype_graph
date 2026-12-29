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

namespace qtype_graph;

use PHPUnit\Framework\Attributes\CoversClass;
use question_attempt_step;
use question_state;
use test_question_maker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/graph/tests/helper.php');

/**
 * Unit tests for the graph question definition class.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\qtype_graph_question::class)]
final class question_test extends \advanced_testcase {
    public function test_expected_data(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $this->assertSame(['a_x', 'a_y', 'b_x', 'b_y'], array_keys($q->get_expected_data()));

        $q = test_question_maker::make_question('graph', 'roots');
        $this->assertSame(
            ['s_n', 's_x0', 's_y0', 's_x1', 's_y1', 's_x2', 's_y2', 's_x3', 's_y3'],
            array_keys($q->get_expected_data())
        );
    }

    public function test_number_line(): void {
        $q = test_question_maker::make_question('graph', 'inequality');
        $this->assertSame(['i_x0', 'i_e0', 'i_x1', 'i_e1'], array_keys($q->get_expected_data()));
        $right = ['i_x0' => '3', 'i_e0' => 'closed', 'i_x1' => '-2', 'i_e1' => 'open'];
        $this->assertTrue($q->is_complete_response($right));
        $this->assertEquals(1, $q->grade_response($right)[0]);
        $this->assertEquals(0, $q->grade_response(['i_e1' => 'closed'] + $right)[0]);
        $this->assertFalse($q->is_complete_response(['i_x0' => '3', 'i_e0' => 'closed']));
        $this->assertSame('I (-2, 3]', $q->summarise_response($right));
        $this->assertEquals(1, $q->grade_response($q->get_correct_response())[0]);
        $this->assertSame('numberline', $q->export_board(false)['board']['type']);
    }

    public function test_bar_chart(): void {
        $q = test_question_maker::make_question('graph', 'bars');
        $this->assertSame(['b_y1', 'b_y2', 'b_y3'], array_keys($q->get_expected_data()));
        $this->assertFalse($q->is_gradable_response([]));
        // Tuesday right only: half marks; Monday is fixed and needs no answer.
        $this->assertEquals(0.5, $q->grade_response(['b_y1' => '3', 'b_y2' => '0', 'b_y3' => '0'])[0]);
        $this->assertEquals(1, $q->grade_response($q->get_correct_response())[0]);
        $this->assertSame(['b_y1' => '3', 'b_y2' => '7', 'b_y3' => '2'], $q->get_correct_response());
        $this->assertSame('Visits: Mon 5, Tue 3, Wed 7, Thu 2', $q->summarise_response($q->get_correct_response()));
        $this->assertSame([1, 3], $q->get_num_parts_right(['b_y1' => '3', 'b_y2' => '1', 'b_y3' => '1']));
        $this->assertSame('bar', $q->export_board(false)['board']['type']);
    }

    public function test_complete_and_gradable(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $this->assertFalse($q->is_gradable_response([]));
        $this->assertFalse($q->is_complete_response(['a_x' => '1', 'a_y' => '-1']));
        $this->assertTrue($q->is_gradable_response(['a_x' => '1', 'a_y' => '-1']));
        $this->assertTrue($q->is_complete_response(['a_x' => '1', 'a_y' => '-1', 'b_x' => '2', 'b_y' => '1']));
        $this->assertFalse($q->is_complete_response(['a_x' => 'abc', 'a_y' => '-1', 'b_x' => '2', 'b_y' => '1']));
        $this->assertNotEmpty($q->get_validation_error([]));
    }

    public function test_grade_response(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $this->assertEquals(
            [1, question_state::$gradedright],
            $q->grade_response(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '3'])
        );
        $this->assertEquals(
            [0.5, question_state::$gradedpartial],
            $q->grade_response(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4'])
        );
        $this->assertEquals(
            [0, question_state::$gradedwrong],
            $q->grade_response(['a_x' => '1', 'a_y' => '0', 'b_x' => '3', 'b_y' => '4'])
        );
        $this->assertEquals([1, 2], $q->get_num_parts_right(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4']));
    }

    public function test_pointset(): void {
        $q = test_question_maker::make_question('graph', 'roots');
        $right = ['s_n' => '2', 's_x0' => '2', 's_y0' => '0', 's_x1' => '-2', 's_y1' => '0'];
        $this->assertEquals(1, $q->grade_response($right)[0]);
        $this->assertEquals(0, $q->grade_response(['s_n' => '1'] + $right)[0]);
        // Zero points is a complete (if wrong) answer for a set with min 0.
        $this->assertTrue($q->is_complete_response(['s_n' => '0']));
        $this->assertSame(
            ['s_n' => '2', 's_x0' => '-2', 's_y0' => '0', 's_x1' => '2', 's_y1' => '0'],
            $q->get_correct_response()
        );
    }

    public function test_correct_response_scores_full_marks(): void {
        foreach (['twopoints', 'variant', 'roots'] as $which) {
            $q = test_question_maker::make_question('graph', $which);
            $q->start_attempt(new question_attempt_step(), 2);
            $this->assertEquals(1, $q->grade_response($q->get_correct_response())[0], $which);
        }
    }

    public function test_variants(): void {
        $q = test_question_maker::make_question('graph', 'variant');
        $this->assertSame(3, $q->get_num_variants());
        $step = new question_attempt_step();
        $q->start_attempt($step, 3);
        $this->assertSame(['a' => 3], $q->vars);
        $this->assertEquals(1, $q->grade_response(['p_x' => '3', 'p_y' => '2'])[0]);
        $this->assertEquals(0, $q->grade_response(['p_x' => '1', 'p_y' => '2'])[0]);

        // State survives reload.
        $q2 = test_question_maker::make_question('graph', 'variant');
        $q2->apply_attempt_state($step);
        $this->assertSame(['a' => 3], $q2->vars);
    }

    public function test_clear_wrong(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $response = ['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4'];
        $this->assertSame(['a_x' => '1', 'a_y' => '-1'], $q->clear_wrong_from_response($response));
    }

    public function test_compute_final_grade(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $q->penalty = 0.25;
        $responses = [
            ['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4'],
            ['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '3'],
        ];
        // A right first try (0.5), B right on second try (0.5 * 0.75).
        $this->assertEqualsWithDelta(0.875, $q->compute_final_grade($responses, 2), 1e-9);
    }

    public function test_summarise_response(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $this->assertSame(
            'A (1, -1); B (3, 4)',
            $q->summarise_response(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4'])
        );
        $this->assertNull($q->summarise_response([]));
    }

    public function test_classify_response(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $classified = $q->classify_response(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4']);
        $this->assertCount(2, $classified);
        $this->assertSame(1, $classified[0]->responseclassid);
        $this->assertSame(0, $classified[1]->responseclassid);
    }
}
