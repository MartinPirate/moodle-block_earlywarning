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

namespace block_earlywarning\privacy;

use block_earlywarning\local\service;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/course_builder.php');

/**
 * Privacy provider tests.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\privacy\provider::class)]
final class provider_test extends provider_testcase {
    use \block_earlywarning\tests\course_builder;

    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $teacher;
    /** @var \stdClass */
    private \stdClass $student;
    /** @var \stdClass */
    private \stdClass $other;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $this->create_course_with_block();
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->other = $generator->create_and_enrol($this->course, 'student');
        service::compute_course($this->course);
        service::log_contact($this->course->id, $this->student->id, $this->teacher->id, 'note', 'Phoned the student');
        service::log_contact($this->course->id, $this->other->id, $this->teacher->id, 'nudge', 'Hi there');
    }

    public function test_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('block_earlywarning'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('block_earlywarning_scores', $names);
        $this->assertContains('block_earlywarning_contacts', $names);
        $this->assertContains('core_message', $names);
    }

    public function test_contexts_for_student_and_teacher(): void {
        $context = \context_course::instance($this->course->id);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($this->student->id)->get_contextids());
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($this->teacher->id)->get_contextids());
        $stranger = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($stranger->id)->get_contextids());
    }

    public function test_users_in_context(): void {
        $context = \context_course::instance($this->course->id);
        $userlist = new userlist($context, 'block_earlywarning');
        provider::get_users_in_context($userlist);
        $ids = $userlist->get_userids();
        sort($ids);
        $expected = [$this->teacher->id, $this->student->id, $this->other->id];
        sort($expected);
        $this->assertEquals($expected, $ids);
    }

    public function test_export_student_data(): void {
        $context = \context_course::instance($this->course->id);
        $this->export_context_data_for_user($this->student->id, $context, 'block_earlywarning');
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $score = $writer->get_data([
            get_string('pluginname', 'block_earlywarning'),
            get_string('privacy:path:score', 'block_earlywarning'),
        ]);
        $this->assertTrue(property_exists($score, "score"));
        $contacts = $writer->get_data([
            get_string('pluginname', 'block_earlywarning'),
            get_string('privacy:path:contacts', 'block_earlywarning'),
        ]);
        $this->assertCount(1, $contacts->contacts);
        $this->assertSame('Phoned the student', $contacts->contacts[0]->note);
    }

    public function test_delete_for_user(): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        provider::delete_data_for_user(new approved_contextlist($this->student, 'block_earlywarning', [$context->id]));
        $this->assertFalse($DB->record_exists('block_earlywarning_scores', ['userid' => $this->student->id]));
        $this->assertFalse($DB->record_exists('block_earlywarning_contacts', ['userid' => $this->student->id]));
        $this->assertTrue($DB->record_exists('block_earlywarning_scores', ['userid' => $this->other->id]));
        $this->assertTrue($DB->record_exists('block_earlywarning_contacts', ['userid' => $this->other->id]));
    }

    public function test_delete_for_users_and_all(): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        provider::delete_data_for_users(new approved_userlist($context, 'block_earlywarning', [$this->teacher->id]));
        $this->assertSame(0, $DB->count_records('block_earlywarning_contacts', ['teacherid' => $this->teacher->id]));
        $this->assertSame(2, $DB->count_records('block_earlywarning_scores', ['courseid' => $this->course->id]));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('block_earlywarning_scores', ['courseid' => $this->course->id]));
    }
}
