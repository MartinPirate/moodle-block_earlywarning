<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace block_earlywarning;

use block_earlywarning\external\mark_contacted;
use block_earlywarning\external\send_nudge;
use block_earlywarning\local\service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');
require_once(__DIR__ . '/fixtures/course_builder.php');

/**
 * Only teachers of a course see or act on its students.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\external\send_nudge::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\external\mark_contacted::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning::class)]
final class access_test extends \externallib_advanced_testcase {
    use \block_earlywarning\tests\course_builder;

    /** @var \stdClass */
    private \stdClass $coursea;
    /** @var \stdClass */
    private \stdClass $courseb;
    /** @var \stdClass */
    private \stdClass $teachera;
    /** @var \stdClass */
    private \stdClass $studenta;
    /** @var \stdClass */
    private \stdClass $studentb;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->coursea = $this->create_course_with_block();
        $this->courseb = $this->create_course_with_block();
        $this->teachera = $generator->create_and_enrol($this->coursea, 'editingteacher');
        $generator->create_and_enrol($this->courseb, 'editingteacher');
        $this->studenta = $generator->create_and_enrol($this->coursea, 'student');
        $this->studentb = $generator->create_and_enrol($this->courseb, 'student');
        service::compute_course($this->coursea);
        service::compute_course($this->courseb);
    }

    public function test_capabilities_follow_course_enrolment(): void {
        $contexta = \context_course::instance($this->coursea->id);
        $contextb = \context_course::instance($this->courseb->id);
        $this->assertTrue(has_capability('block/earlywarning:view', $contexta, $this->teachera));
        $this->assertTrue(has_capability('block/earlywarning:contact', $contexta, $this->teachera));
        $this->assertFalse(has_capability('block/earlywarning:view', $contextb, $this->teachera));
        $this->assertFalse(has_capability('block/earlywarning:contact', $contextb, $this->teachera));
        $this->assertFalse(has_capability('block/earlywarning:view', $contexta, $this->studenta), 'students never see scores');
    }

    public function test_teacher_of_a_cannot_nudge_in_b(): void {
        $this->setUser($this->teachera);
        $this->expectException(\require_login_exception::class);
        send_nudge::execute($this->courseb->id, $this->studentb->id, 'Hello');
    }

    public function test_teacher_of_a_cannot_log_contact_in_b(): void {
        $this->setUser($this->teachera);
        $this->expectException(\require_login_exception::class);
        mark_contacted::execute($this->courseb->id, $this->studentb->id, 'Called');
    }

    public function test_teacher_cannot_target_student_of_another_course_through_own_course(): void {
        $this->setUser($this->teachera);
        $this->expectException(\invalid_parameter_exception::class);
        send_nudge::execute($this->coursea->id, $this->studentb->id, 'Hello');
    }

    public function test_student_cannot_use_actions(): void {
        $this->setUser($this->studenta);
        $this->expectException(\required_capability_exception::class);
        mark_contacted::execute($this->coursea->id, $this->studenta->id, 'x');
    }

    public function test_block_content_is_empty_for_students(): void {
        $this->setUser($this->studenta);
        $page = new \moodle_page();
        $page->set_course($this->coursea);
        $block = block_instance('earlywarning');
        $block->page = $page;
        $this->assertSame('', $block->get_content()->text);
    }

    public function test_block_content_shows_for_teacher(): void {
        $this->setUser($this->teachera);
        $page = new \moodle_page();
        $page->set_url('/course/view.php', ['id' => $this->coursea->id]);
        $page->set_course($this->coursea);
        $block = block_instance('earlywarning');
        $block->page = $page;
        $this->assertStringContainsString('block_earlywarning-summary', $block->get_content()->text);
    }
}
