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

namespace block_earlywarning\external;

use block_earlywarning\local\nudge;
use block_earlywarning\local\service;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Send a nudge to a student from the dashboard.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_nudge extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'userid' => new external_value(PARAM_INT, 'Student id'),
            'message' => new external_value(PARAM_TEXT, 'Message text, as edited by the teacher'),
        ]);
    }

    /**
     * Send it.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $message
     * @return array
     */
    public static function execute(int $courseid, int $userid, string $message): array {
        global $DB, $USER;
        ['courseid' => $courseid, 'userid' => $userid, 'message' => $message] = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'userid' => $userid, 'message' => $message]
        );

        $context = \context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/earlywarning:contact', $context);

        if (\core_text::strlen($message) > 4000) {
            throw new \invalid_parameter_exception('Message too long');
        }
        if (!service::is_scored_student($courseid, $userid)) {
            throw new \invalid_parameter_exception('Not a student of this course');
        }
        $course = get_course($courseid);
        $student = \core_user::get_user($userid, '*', MUST_EXIST);
        $messageid = nudge::send($course, $student, $USER, $message);
        return ['success' => (bool) $messageid, 'lastcontact' => userdate(time(), get_string('strftimedatefullshort'))];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the message was accepted'),
            'lastcontact' => new external_value(PARAM_TEXT, 'Formatted date of this contact'),
        ]);
    }
}
