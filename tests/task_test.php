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

use block_earlywarning\local\scorer;
use block_earlywarning\local\service;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/course_builder.php');

/**
 * The scheduled tasks fill the cache table and send the digest.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\task\compute_scores::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\task\weekly_digest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\local\signals::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\local\service::class)]
final class task_test extends \advanced_testcase {
    use \block_earlywarning\tests\course_builder;

    public function test_task_populates_scores_table(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $this->create_course_with_block();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $active = $generator->create_and_enrol($course, 'student');
        $dropping = $generator->create_and_enrol($course, 'student');
        $ghost = $generator->create_and_enrol($course, 'student');

        // Two assignments already due; the active student handed both in.
        $assigns = [];
        foreach ([10, 3] as $daysago) {
            $assigns[] = $generator->create_module('assign', ['course' => $course->id,
                'duedate' => time() - $daysago * DAYSECS, 'assignsubmission_onlinetext_enabled' => 1, 'nosubmissions' => 0]);
        }
        foreach ($assigns as $assign) {
            $DB->insert_record('assign_submission', (object) ['assignment' => $assign->id, 'userid' => $active->id,
                'status' => 'submitted', 'latest' => 1, 'attemptnumber' => 0, 'groupid' => 0,
                'timecreated' => time(), 'timemodified' => time()]);
        }
        $this->set_last_access($active->id, $course->id, time() - HOURSECS);
        $this->set_last_access($dropping->id, $course->id, time() - 16 * DAYSECS);
        // The ghost never opened the course in the 20 days since enrolling.
        $DB->execute('UPDATE {user_enrolments} SET timestart = ? WHERE userid = ?', [time() - 20 * DAYSECS, $ghost->id]);

        $task = new \block_earlywarning\task\compute_scores();
        ob_start();
        $task->execute();
        $output = ob_get_clean();
        $this->assertStringContainsString('scored 3 students', $output);

        $rows = $DB->get_records('block_earlywarning_scores', ['courseid' => $course->id], '', 'userid, score, level, reasons');
        $this->assertCount(3, $rows, 'teachers are not scored');
        $this->assertArrayNotHasKey($teacher->id, $rows);
        $this->assertSame(scorer::LEVEL_LOW, $rows[$active->id]->level);
        $this->assertSame(scorer::LEVEL_HIGH, $rows[$dropping->id]->level);
        $this->assertGreaterThan($rows[$active->id]->score, $rows[$dropping->id]->score);

        $reasons = array_column(json_decode($rows[$dropping->id]->reasons, true), 'code');
        $this->assertContains('missedassign', $reasons);
        $this->assertContains('inactive', $reasons);
        $this->assertContains('neveraccessed', array_column(json_decode($rows[$ghost->id]->reasons, true), 'code'));

        // Running it again updates in place rather than duplicating.
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertSame(3, $DB->count_records('block_earlywarning_scores', ['courseid' => $course->id]));
    }

    public function test_unenrolled_students_are_removed_on_next_run(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $this->create_course_with_block();
        $student = $generator->create_and_enrol($course, 'student');
        $leaver = $generator->create_and_enrol($course, 'student');
        service::compute_course($course);
        $this->assertSame(2, $DB->count_records('block_earlywarning_scores', ['courseid' => $course->id]));

        $enrol = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
        $enrol->unenrol_user($instance, $leaver->id);
        service::compute_course($course);
        $this->assertEquals([$student->id], array_keys($DB->get_records_menu(
            'block_earlywarning_scores',
            ['courseid' => $course->id],
            '',
            'userid, id'
        )));
    }

    public function test_courses_without_block_are_skipped_and_config_is_used(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $plain = $generator->create_course();
        $generator->create_and_enrol($plain, 'student');
        // Only inactivity counts, and anything above 10 is high.
        $course = $this->create_course_with_block(['w_inactivity' => 10, 'w_assignments' => 0, 'w_quizzes' => 0,
            'w_grades' => 0, 'w_progress' => 0, 'threshold_high' => 10, 'threshold_medium' => 5]);
        $student = $generator->create_and_enrol($course, 'student');
        $this->set_last_access($student->id, $course->id, time() - 6 * DAYSECS);

        ob_start();
        (new \block_earlywarning\task\compute_scores())->execute();
        ob_end_clean();

        $this->assertSame(0, $DB->count_records('block_earlywarning_scores', ['courseid' => $plain->id]));
        $row = $DB->get_record('block_earlywarning_scores', ['courseid' => $course->id, 'userid' => $student->id]);
        // Expected: (6 - 3) / 18 = 17.
        $this->assertEquals(17, $row->score);
        $this->assertSame(scorer::LEVEL_HIGH, $row->level);
    }

    public function test_weekly_activity_is_bucketed_from_the_log(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $this->create_course_with_block();
        $student = $generator->create_and_enrol($course, 'student');
        $now = time();
        $context = \context_course::instance($course->id);
        // 3 events this week, 1 event five weeks ago.
        foreach ([HOURSECS, 2 * HOURSECS, DAYSECS, 5 * WEEKSECS - DAYSECS] as $ago) {
            $DB->insert_record('logstore_standard_log', (object) [
                'eventname' => '\core\event\course_viewed', 'component' => 'core', 'action' => 'viewed',
                'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => $context->id,
                'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $course->id, 'userid' => $student->id,
                'courseid' => $course->id, 'anonymous' => 0, 'timecreated' => $now - $ago,
            ]);
        }
        service::compute_course($course, null, $now);
        $activity = json_decode($DB->get_field('block_earlywarning_scores', 'activity', ['userid' => $student->id]), true);
        $this->assertCount(8, $activity);
        $this->assertSame(3, $activity[7]);
        $this->assertSame(1, $activity[3]);
        $this->assertSame(4, array_sum($activity));
    }

    public function test_digest_goes_to_teachers_only_when_someone_is_flagged(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $this->create_course_with_block();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $this->set_last_access($student->id, $course->id, time());
        service::compute_course($course);

        $sink = $this->redirectMessages();
        $this->assertSame(0, (new \block_earlywarning\task\weekly_digest())->send_for_course($course), 'nobody flagged');
        $this->set_last_access($student->id, $course->id, time() - 40 * DAYSECS);
        service::compute_course($course);
        $this->assertSame(1, (new \block_earlywarning\task\weekly_digest())->send_for_course($course));
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertCount(1, $messages);
        $this->assertEquals($teacher->id, $messages[0]->useridto);
        $this->assertSame('digest', $messages[0]->eventtype);
        $this->assertStringContainsString(fullname($student), $messages[0]->fullmessage);
        $this->assertStringContainsString('No login for 40 days', $messages[0]->fullmessage);
    }
}
