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

namespace qtype_graph\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/graph/tests/helper.php');

/**
 * Tests for the editor preview web service.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(preview::class)]
final class preview_test extends \core_external\tests\externallib_testcase {
    /**
     * Call the service and clean the result as the web service layer would.
     *
     * @param int $contextid
     * @param array $overrides
     * @return array
     */
    protected static function call(int $contextid, array $overrides = []): array {
        $v = $overrides + [
            'questionid' => 0,
            'board' => '{}',
            'variables' => 'k = {1, 2, 3}',
            'variantcondition' => '',
            'numvariants' => 3,
            'elements' => json_encode([
                ['kind' => 'function', 'id' => 'f', 'expr' => 'k*x'],
                ['kind' => 'point', 'id' => 'a', 'answer' => [1, 'k']],
            ]),
            'rules' => [['index' => 0, 'type' => 'point_on_function', 'config' => '{"element":"a","expr":"k*x"}', 'fraction' => 1]],
            'variant' => 2,
            'response' => '',
        ];
        $result = preview::execute(
            $contextid,
            $v['questionid'],
            $v['board'],
            $v['variables'],
            $v['variantcondition'],
            $v['numvariants'],
            $v['elements'],
            $v['rules'],
            $v['variant'],
            $v['response']
        );
        return external_api::clean_returnvalue(preview::execute_returns(), $result);
    }

    public function test_preview_draws_variant(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $result = self::call($context->id);
        $this->assertSame([], $result['errors']);
        $this->assertSame(3, $result['numvariants']);
        $this->assertSame(2, $result['variant']);
        $k = json_decode($result['vars'], true)['k'];
        $board = json_decode($result['board'], true);
        $byid = array_column($board['elements'], null, 'id');
        // The curve is sampled for this variant, and the model answer evaluated.
        $this->assertEqualsWithDelta($k * 10, end($byid['f']['points'])[1], 1e-6);
        $this->assertEquals([1, $k], $byid['a']['model']);
        // Repeatable: same definition, same variants.
        $this->assertSame($result['vars'], self::call($context->id)['vars']);
    }

    public function test_try_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $k = json_decode(self::call($context->id)['vars'], true)['k'];
        $right = self::call($context->id, ['response' => json_encode(['a_x' => '2', 'a_y' => (string) (2 * $k)])]);
        $this->assertEquals(1, $right['fraction']);
        $this->assertTrue($right['results'][0]['passed']);
        $wrong = self::call($context->id, ['response' => json_encode(['a_x' => '2', 'a_y' => '100'])]);
        $this->assertEquals(0, $wrong['fraction']);
        $this->assertFalse($wrong['results'][0]['passed']);
    }

    public function test_errors_reported(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $result = self::call($context->id, ['rules' => [['index' => 4, 'type' => 'point_at',
            'config' => '{"element":"zz","x":1,"y":1}', 'fraction' => 1]]]);
        $this->assertContains('ruleconfig[4]', array_column($result['errors'], 'field'));
        $this->assertNotEmpty($result['board']);
    }

    public function test_uses_saved_variants(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $saved = $generator->create_question('graph', 'variant', ['category' => $category->id]);
        $context = \context::instance_by_id($category->contextid);
        $stored = $DB->get_field('qtype_graph_variants', 'vars', ['questionid' => $saved->id, 'variantno' => 3]);
        $form = \test_question_maker::get_question_form_data('graph', 'variant');
        $result = self::call($context->id, ['questionid' => $saved->id, 'variables' => $form->variables,
            'numvariants' => $form->numvariants, 'variant' => 3, 'elements' => $form->elementsjson,
            'rules' => [['index' => 0, 'type' => 'point_at', 'config' => $form->ruleconfig[0], 'fraction' => 1]]]);
        $this->assertSame(json_decode($stored, true), json_decode($result['vars'], true));
    }

    public function test_needs_capability(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        self::call(\context_system::instance()->id);
    }
}
