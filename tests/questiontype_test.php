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
use question_bank;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/graph/tests/helper.php');

/**
 * Tests for saving and loading graph questions.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\qtype_graph::class)]
final class questiontype_test extends \advanced_testcase {
    /**
     * Create a question with the generator.
     *
     * @param string $which test question name.
     * @return \stdClass question record.
     */
    protected function create(string $which): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        return $generator->create_question('graph', $which, ['category' => $category->id]);
    }

    public function test_name(): void {
        $this->assertSame('graph', question_bank::get_qtype('graph')->name());
    }

    public function test_save_and_load(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('twopoints');

        $this->assertSame(3, $DB->count_records('qtype_graph_elements', ['questionid' => $saved->id]));
        $this->assertSame(2, $DB->count_records('qtype_graph_rules', ['questionid' => $saved->id]));
        $this->assertSame(1, $DB->count_records('qtype_graph_variants', ['questionid' => $saved->id]));

        $q = question_bank::load_question($saved->id);
        $this->assertInstanceOf(\qtype_graph_question::class, $q);
        $this->assertSame(['f', 'a', 'b'], array_keys($q->elements));
        $this->assertCount(2, $q->rules);
        $this->assertEqualsWithDelta(0.5, $q->rules[1]->fraction, 1e-7);
        $this->assertSame('B is not on the line.', $q->rules[1]->feedback);
        $this->assertEquals(-10, $q->board['xmin']);
    }

    public function test_variants_generated_and_stable(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('variant');
        $rows = $DB->get_records('qtype_graph_variants', ['questionid' => $saved->id], 'variantno');
        $this->assertCount(3, $rows);
        $values = array_map(fn($r) => json_decode($r->vars, true)['a'], $rows);
        $this->assertEqualsCanonicalizing([1, 2, 3], array_values($values));

        $q = question_bank::load_question($saved->id);
        $this->assertSame(3, $q->get_num_variants());

        // Re-saving without changing the variables keeps the same rows.
        $formdata = \test_question_maker::get_question_form_data('graph', 'variant');
        $formdata->id = $saved->id;
        $formdata->context = \context_system::instance();
        question_bank::get_qtype('graph')->save_question_options($formdata);
        $this->assertEquals(
            array_keys($rows),
            array_keys($DB->get_records('qtype_graph_variants', ['questionid' => $saved->id], 'variantno'))
        );
    }

    public function test_number_line_save_and_load(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('inequality');
        $this->assertSame('numberline', $DB->get_field('qtype_graph_options', 'boardtype', ['questionid' => $saved->id]));
        $q = question_bank::load_question($saved->id);
        $this->assertSame('numberline', $q->board['type']);
        $this->assertEquals(-5, $q->board['xmin']);
        $this->assertSame('interval', $q->elements['i']->kind());
    }

    public function test_bar_chart_save_and_load(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('bars');
        $q = question_bank::load_question($saved->id);
        $this->assertSame('bar', $q->board['type']);
        $this->assertSame(['Mon', 'Tue', 'Wed', 'Thu'], $q->elements['b']->categories());
        $this->assertCount(3, $q->rules);
        $this->assertEquals(1, $q->grade_response($q->get_correct_response())[0]);
    }

    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('roots');
        question_delete_question($saved->id);
        foreach (['options', 'elements', 'rules', 'variants'] as $table) {
            $this->assertSame(0, $DB->count_records('qtype_graph_' . $table, ['questionid' => $saved->id]));
        }
    }

    public function test_possible_responses(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $this->create('twopoints');
        $questiondata = question_bank::load_question_data($saved->id);
        $responses = question_bank::get_qtype('graph')->get_possible_responses($questiondata);
        $this->assertCount(2, $responses);
        $this->assertEqualsWithDelta(0.5, $responses[0][1]->fraction, 1e-7);
    }
}
