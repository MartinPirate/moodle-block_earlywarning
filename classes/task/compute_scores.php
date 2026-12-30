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

namespace block_earlywarning\task;

use block_earlywarning\local\service;

/**
 * Nightly rebuild of the cached risk scores for every course with the block.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compute_scores extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_compute', 'block_earlywarning');
    }

    /**
     * Run.
     */
    public function execute(): void {
        global $DB;
        foreach (service::courses_with_block() as $courseid => $config) {
            $course = $DB->get_record('course', ['id' => $courseid]);
            if (!$course) {
                continue;
            }
            // One broken course must not stop the others; log it and move on.
            try {
                $count = service::compute_course($course, $config);
                mtrace("  block_earlywarning: course {$courseid}: scored {$count} students");
            } catch (\Throwable $e) {
                mtrace("  block_earlywarning: course {$courseid} failed: " . $e->getMessage());
                debugging($e->getMessage() . "\n" . $e->getTraceAsString(), DEBUG_DEVELOPER);
            }
        }
    }
}
