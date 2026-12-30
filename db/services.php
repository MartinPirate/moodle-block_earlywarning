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

/**
 * External functions for block_earlywarning (used by the dashboard over AJAX).
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'block_earlywarning_send_nudge' => [
        'classname' => '\block_earlywarning\external\send_nudge',
        'description' => 'Send a check-in message to a student, as the current teacher.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'block/earlywarning:contact',
    ],
    'block_earlywarning_mark_contacted' => [
        'classname' => '\block_earlywarning\external\mark_contacted',
        'description' => 'Log that a student was contacted, with a note.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'block/earlywarning:contact',
    ],
];
