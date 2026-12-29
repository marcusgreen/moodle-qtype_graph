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
use question_state;
use test_question_maker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/graph/tests/helper.php');

/**
 * Walkthrough tests for the graph question type.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\qtype_graph_question::class)]
#[CoversClass(\qtype_graph_renderer::class)]
final class walkthrough_test extends \qbehaviour_walkthrough_test_base {
    public function test_deferred_feedback(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $this->start_attempt_at_question($q, 'deferredfeedback', 2);
        $this->check_current_state(question_state::$todo);
        $this->check_current_mark(null);
        $this->check_current_output(
            new \question_pattern_expectation('/name="' . preg_quote($this->quba->get_field_prefix($this->slot), '/') . 'a_x"/'),
            // Nothing from the template's documentation comment leaks into the page.
            new \question_no_pattern_expectation('/>\s*[^<\s][^<]*<div class="qtext">/'),
        );

        $this->process_submission(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4']);
        $this->check_current_state(question_state::$complete);

        $this->finish();
        $this->check_current_state(question_state::$gradedpartial);
        $this->check_current_mark(1);
        $this->check_current_output(new \question_pattern_expectation('/B is not on the line\./'));
    }

    public function test_interactive_clears_wrong(): void {
        $q = test_question_maker::make_question('graph', 'twopoints');
        $this->start_attempt_at_question($q, 'interactive', 1);
        $this->process_submission(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '4', '-submit' => 1]);
        $this->check_current_state(question_state::$todo);

        // The hint page carries hidden fields that keep A and drop the wrong point B.
        $prefix = $this->quba->get_field_prefix($this->slot);
        $this->check_current_output(
            $this->get_contains_hidden_expectation($prefix . 'a_x', '1'),
            $this->get_does_not_contain_hidden_expectation($prefix . 'b_x'),
        );
        $this->process_submission(['-tryagain' => 1, 'a_x' => '1', 'a_y' => '-1']);

        $this->process_submission(['a_x' => '1', 'a_y' => '-1', 'b_x' => '3', 'b_y' => '3', '-submit' => 1]);
        // A was right first time; B only on the second try, so it is penalised.
        $this->check_current_state(question_state::$gradedright);
        $this->check_current_mark(0.5 + 0.5 * (1 - 0.3333333));
    }

    public function test_number_line(): void {
        $q = test_question_maker::make_question('graph', 'inequality');
        $this->start_attempt_at_question($q, 'immediatefeedback', 1);
        $prefix = preg_quote($this->quba->get_field_prefix($this->slot), '/');
        // Each end has a number box and an end-type list; there is no y column.
        $this->check_current_output(
            new \question_pattern_expectation('/<select[^>]*name="' . $prefix . 'i_e0"/'),
            new \question_no_pattern_expectation('/name="' . $prefix . 'i_y0"/'),
        );
        $this->process_submission(['i_x0' => '-2', 'i_e0' => 'open', 'i_x1' => '3', 'i_e1' => 'closed', '-submit' => 1]);
        $this->check_current_state(question_state::$gradedright);
    }

    public function test_bar_chart(): void {
        $q = test_question_maker::make_question('graph', 'bars');
        $this->start_attempt_at_question($q, 'interactive', 1);
        $prefix = preg_quote($this->quba->get_field_prefix($this->slot), '/');
        // One height box per movable bar; the fixed bar shows its height as text.
        $this->check_current_output(
            new \question_pattern_expectation('/name="' . $prefix . 'b_y1"/'),
            new \question_no_pattern_expectation('/name="' . $prefix . 'b_y0"/'),
            new \question_pattern_expectation('/<th scope="row">Mon<\/th>\s*<td>5<\/td>/'),
        );
        $this->process_submission(['b_y1' => '3', 'b_y2' => '6', 'b_y3' => '2', '-submit' => 1]);
        $this->check_current_output(new \question_pattern_expectation('/Check Wednesday\./'));
        // Try again keeps the right bars and clears Wednesday.
        $this->check_current_output(
            $this->get_contains_hidden_expectation($this->quba->get_field_prefix($this->slot) . 'b_y1', '3'),
            $this->get_does_not_contain_hidden_expectation($this->quba->get_field_prefix($this->slot) . 'b_y2'),
        );
        $this->process_submission(['-tryagain' => 1, 'b_y1' => '3', 'b_y3' => '2']);
        $this->process_submission(['b_y1' => '3', 'b_y2' => '7', 'b_y3' => '2', '-submit' => 1]);
        $this->check_current_state(question_state::$gradedright);
        $this->check_current_mark(0.75 + 0.25 * (1 - 0.3333333));
    }

    public function test_variant_is_used(): void {
        $q = test_question_maker::make_question('graph', 'variant');
        $q->questiontext = 'Plot ({a}, 2).';
        $this->start_attempt_at_question($q, 'deferredfeedback', 1, 2);
        $this->check_current_output(new \question_pattern_expectation('/Plot \(2, 2\)\./'));
        $this->process_submission(['p_x' => '2', 'p_y' => '2']);
        $this->finish();
        $this->check_current_state(question_state::$gradedright);
    }
}
