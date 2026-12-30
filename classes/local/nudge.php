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

namespace block_earlywarning\local;

/**
 * Builds and sends the teacher-to-student check-in message.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class nudge {
    /**
     * The editable default text shown in the nudge modal.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param \stdClass $teacher
     * @return string
     */
    public static function default_text(\stdClass $course, \stdClass $student, \stdClass $teacher): string {
        return get_string('nudge_template', 'block_earlywarning', (object) [
            'firstname' => $student->firstname,
            'coursename' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            'teacher' => fullname($teacher),
        ]);
    }

    /**
     * Send the message as the teacher and log it in the contact history.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param \stdClass $teacher
     * @param string $text Plain text, as edited by the teacher.
     * @return int|false Message id, or false if the message API refused it.
     */
    public static function send(\stdClass $course, \stdClass $student, \stdClass $teacher, string $text): int|false {
        $text = trim($text);
        if ($text === '') {
            throw new \invalid_parameter_exception('Empty message');
        }
        $coursename = format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]);

        $message = new \core\message\message();
        $message->component = 'block_earlywarning';
        $message->name = 'nudge';
        $message->userfrom = $teacher;
        $message->userto = $student;
        $message->courseid = $course->id;
        $message->subject = get_string('nudge_subject', 'block_earlywarning', $coursename);
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false, false, true);
        $message->smallmessage = shorten_text($text, 200);
        // Moodle only allows non-notification messages from moodle/instantmessage, so the nudge goes
        // out as a notification from the teacher's account through our own provider.
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $message->contexturlname = $coursename;

        $messageid = message_send($message);
        if ($messageid) {
            service::log_contact((int) $course->id, (int) $student->id, (int) $teacher->id, 'nudge', $text);
        }
        return $messageid;
    }
}
