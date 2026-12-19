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
use qtype_graph\local\ai\backend;
use qtype_graph\local\ai\fake_ai_backend;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/graph/tests/fixtures/fake_ai_backend.php');

/**
 * Tests for the AI drafting web service.
 *
 * @package   qtype_graph
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(draft::class)]
final class draft_test extends \core_external\tests\externallib_testcase {
    #[\Override]
    protected function tearDown(): void {
        backend::set_for_testing(null);
        parent::tearDown();
    }

    /**
     * Call the service and clean the result as the web service layer would.
     *
     * @param string $description
     * @return array
     */
    protected static function call(string $description = 'A point at (2, 1)'): array {
        $result = draft::execute(\context_system::instance()->id, $description);
        return external_api::clean_returnvalue(draft::execute_returns(), $result);
    }

    public function test_draft(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        backend::set_for_testing(new fake_ai_backend([json_encode([
            'questiontext' => '<p>Plot (2, 1).</p>',
            'elements' => [['kind' => 'point', 'id' => 'p', 'label' => 'P', 'answer' => [2, 1]]],
            'rules' => [['type' => 'point_at', 'config' => ['element' => 'p', 'x' => 2, 'y' => 1], 'weight' => 100,
                'feedback' => 'Not there.']],
        ])]));
        $result = self::call();
        $this->assertSame('', $result['error']);
        $this->assertSame([], $result['problems']);
        $this->assertSame('point_at', $result['rules'][0]['type']);
        $this->assertEquals(1, $result['rules'][0]['fraction']);
        $this->assertSame('p', json_decode($result['elements'], true)[0]['id']);
    }

    public function test_turned_off(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('aidraft', 0, 'qtype_graph');
        $this->expectException(\moodle_exception::class);
        self::call();
    }

    public function test_needs_capability(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        self::call();
    }
}
