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

use block_earlywarning\local\scorer;
use block_earlywarning\local\service;

/**
 * Weekly message to each teacher listing the students who need attention.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class weekly_digest extends \core\task\scheduled_task {
    /** @var int Max students listed per level in one digest. */
    private const LIST_LIMIT = 10;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_digest', 'block_earlywarning');
    }

    /**
     * Run.
     */
    public function execute(): void {
        global $DB;
        foreach (array_keys(service::courses_with_block()) as $courseid) {
            $course = $DB->get_record('course', ['id' => $courseid]);
            if (!$course || !$course->visible) {
                continue;
            }
            $sent = $this->send_for_course($course);
            mtrace("  block_earlywarning: course {$courseid}: digest sent to {$sent} teachers");
        }
    }

    /**
     * Build and send the digest for one course.
     *
     * @param \stdClass $course
     * @return int Number of teachers messaged.
     */
    public function send_for_course(\stdClass $course): int {
        $counts = service::level_counts($course->id);
        if ($counts[scorer::LEVEL_HIGH] + $counts[scorer::LEVEL_MEDIUM] === 0) {
            return 0;
        }
        $context = \context_course::instance($course->id);
        $teachers = get_enrolled_users($context, 'block/earlywarning:receivedigest', 0, 'u.*', null, 0, 0, true);
        if (!$teachers) {
            return 0;
        }
        $coursename = format_string($course->fullname, true, ['context' => $context]);
        $url = new \moodle_url('/blocks/earlywarning/dashboard.php', ['courseid' => $course->id]);

        $lines = [];
        $html = [];
        foreach ([scorer::LEVEL_HIGH, scorer::LEVEL_MEDIUM] as $level) {
            $rows = array_slice(service::get_rows($course->id, $level), 0, self::LIST_LIMIT);
            if (!$rows) {
                continue;
            }
            $heading = get_string('level_' . $level, 'block_earlywarning') . ' (' . $counts[$level] . ')';
            $lines[] = $heading;
            $items = [];
            foreach ($rows as $row) {
                $why = implode(', ', service::reason_texts($row));
                $lines[] = ' - ' . fullname($row) . " ({$row->score}): {$why}";
                $items[] = \html_writer::tag('li', s(fullname($row)) . ' <strong>' . $row->score . '</strong> - ' . s($why));
            }
            $lines[] = '';
            $html[] = \html_writer::tag('h4', s($heading)) . \html_writer::tag('ul', implode('', $items));
        }
        $a = (object) ['course' => $coursename, 'high' => $counts[scorer::LEVEL_HIGH],
            'medium' => $counts[scorer::LEVEL_MEDIUM], 'url' => $url->out(false)];
        $intro = get_string('digest_intro', 'block_earlywarning', $a);

        $sent = 0;
        foreach ($teachers as $teacher) {
            $message = new \core\message\message();
            $message->component = 'block_earlywarning';
            $message->name = 'digest';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $teacher;
            $message->courseid = $course->id;
            $message->subject = get_string('digest_subject', 'block_earlywarning', $a);
            $message->fullmessage = $intro . "\n\n" . implode("\n", $lines) . "\n" . $url->out(false);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = \html_writer::tag('p', s($intro)) . implode('', $html)
                . \html_writer::tag('p', \html_writer::link($url, get_string('opendashboard', 'block_earlywarning')));
            $message->smallmessage = get_string('digest_subject', 'block_earlywarning', $a);
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('dashboard', 'block_earlywarning');
            if (message_send($message)) {
                $sent++;
            }
        }
        return $sent;
    }
}
