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
use block_earlywarning\local\nudge;
use block_earlywarning\local\service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');
require_once(__DIR__ . '/fixtures/course_builder.php');

/**
 * "Send nudge" and "Mark as contacted".
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\local\nudge::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\external\send_nudge::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\external\mark_contacted::class)]
final class nudge_test extends \externallib_advanced_testcase {
    use \block_earlywarning\tests\course_builder;

    public function test_nudge_sends_message_as_teacher_and_logs_contact(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $this->create_course_with_block();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Amina']);
        service::compute_course($course);
        $this->setUser($teacher);

        $text = nudge::default_text($course, $student, $teacher);
        $this->assertStringContainsString('Hi Amina', $text);
        $this->assertStringContainsString(fullname($teacher), $text);

        $sink = $this->redirectMessages();
        $result = send_nudge::execute($course->id, $student->id, "Hi Amina,\nedited by the teacher.");
        $result = \core_external\external_api::clean_returnvalue(send_nudge::execute_returns(), $result);
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertTrue($result['success']);
        $this->assertCount(1, $messages);
        $this->assertEquals($teacher->id, $messages[0]->useridfrom);
        $this->assertEquals($student->id, $messages[0]->useridto);
        $this->assertSame('block_earlywarning', $messages[0]->component);
        $this->assertSame('nudge', $messages[0]->eventtype);
        $this->assertStringContainsString('edited by the teacher', $messages[0]->fullmessage);

        $log = $DB->get_records('block_earlywarning_contacts', ['courseid' => $course->id, 'userid' => $student->id]);
        $this->assertCount(1, $log);
        $entry = reset($log);
        $this->assertSame('nudge', $entry->type);
        $this->assertEquals($teacher->id, $entry->teacherid);
        $this->assertNotEmpty(service::get_rows($course->id)[0]->lastcontact);
    }

    public function test_empty_nudge_is_refused(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $this->create_course_with_block();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        service::compute_course($course);
        $this->setUser($teacher);
        $sink = $this->redirectMessages();
        try {
            send_nudge::execute($course->id, $student->id, '   ');
            $this->fail('Expected exception');
        } catch (\invalid_parameter_exception $e) {
            $this->assertCount(0, $sink->get_messages());
        }
        $sink->close();
    }

    public function test_mark_contacted_stores_note(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $this->create_course_with_block();
        $teacher = $generator->create_and_enrol($course, 'teacher');
        $student = $generator->create_and_enrol($course, 'student');
        service::compute_course($course);
        $this->setUser($teacher);

        $result = mark_contacted::execute($course->id, $student->id, 'Phoned, back on track next week');
        $this->assertTrue($result['success']);
        $entry = $DB->get_record('block_earlywarning_contacts', ['userid' => $student->id], '*', MUST_EXIST);
        $this->assertSame('note', $entry->type);
        $this->assertSame('Phoned, back on track next week', $entry->note);
    }
}
