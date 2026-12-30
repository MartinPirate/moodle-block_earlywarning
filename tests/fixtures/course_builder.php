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

namespace block_earlywarning\tests;

/**
 * Builds a course with the block, a teacher and students for the integration tests.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait course_builder {
    /**
     * Course with the at-risk block added to its page.
     *
     * @param array $config Block config.
     * @return \stdClass
     */
    protected function create_course_with_block(array $config = []): \stdClass {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['startdate' => time() - 30 * DAYSECS, 'enddate' => time() + 30 * DAYSECS]);
        $generator->create_block('earlywarning', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object) $config)),
        ]);
        return $course;
    }

    /**
     * Record a course visit.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $time
     */
    protected function set_last_access(int $userid, int $courseid, int $time): void {
        global $DB;
        $DB->delete_records('user_lastaccess', ['userid' => $userid, 'courseid' => $courseid]);
        $DB->insert_record('user_lastaccess', (object) ['userid' => $userid, 'courseid' => $courseid, 'timeaccess' => $time]);
    }
}
