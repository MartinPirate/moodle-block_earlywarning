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
 * Teacher dashboard: every student's risk score, why they were flagged and what to do.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Normal install first; the fallback covers a symlinked development checkout, where __DIR__ resolves outside dirroot.
require_once(is_file(__DIR__ . '/../../config.php') ? __DIR__ . '/../../config.php'
    : dirname($_SERVER['SCRIPT_FILENAME'], 3) . '/config.php');

use block_earlywarning\local\scorer;
use block_earlywarning\local\service;

$courseid = required_param('courseid', PARAM_INT);
$level = optional_param('level', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);
$recompute = optional_param('recompute', 0, PARAM_BOOL);

$level = in_array($level, [scorer::LEVEL_HIGH, scorer::LEVEL_MEDIUM, scorer::LEVEL_LOW], true) ? $level : null;

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('block/earlywarning:view', $context);

$url = new moodle_url('/blocks/earlywarning/dashboard.php', ['courseid' => $course->id] + ($level ? ['level' => $level] : []));
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');

if ($recompute) {
    require_sesskey();
    service::compute_course($course, service::course_config((int) $course->id));
    redirect(
        new moodle_url('/blocks/earlywarning/dashboard.php', ['courseid' => $course->id]),
        get_string('recomputed', 'block_earlywarning'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($download === 'csv') {
    $rows = service::get_rows((int) $course->id, $level);
    $columns = [
        'fullname' => get_string('student', 'block_earlywarning'),
        'email' => get_string('email'),
        'score' => get_string('score', 'block_earlywarning'),
        'level' => get_string('level', 'block_earlywarning'),
        'reasons' => get_string('why', 'block_earlywarning'),
        'lastaccess' => get_string('lastcourseaccess', 'block_earlywarning'),
        'activity' => get_string('weeklyactivity', 'block_earlywarning'),
        'lastcontact' => get_string('lastcontact', 'block_earlywarning'),
    ];
    $iterator = new ArrayIterator($rows);
    $filename = clean_filename('at-risk-' . $course->shortname . '-' . userdate(time(), '%Y-%m-%d', 99, false));
    \core\dataformat::download_data($filename, 'csv', $columns, $iterator, function ($row) {
        $signals = json_decode($row->signals ?? '{}', true) ?: [];
        return [
            'fullname' => fullname($row),
            'email' => $row->email,
            'score' => $row->score,
            'level' => get_string('level_' . $row->level, 'block_earlywarning'),
            'reasons' => implode('; ', service::reason_texts($row)),
            'lastaccess' => !empty($signals['lastaccess']) ? userdate($signals['lastaccess'], '%Y-%m-%d', 99, false) : '',
            'activity' => implode(' ', json_decode($row->activity ?? '[]', true) ?: []),
            'lastcontact' => !empty($row->lastcontact) ? userdate($row->lastcontact, '%Y-%m-%d', 99, false) : '',
        ];
    });
    die();
}

$cancontact = has_capability('block/earlywarning:contact', $context);
$title = get_string('dashboard', 'block_earlywarning');
$PAGE->set_title($title . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->navbar->add($title, $url);
if ($cancontact) {
    $PAGE->requires->js_call_amd('block_earlywarning/actions', 'init', [(int) $course->id]);
}

echo $OUTPUT->header();
echo $PAGE->get_renderer('block_earlywarning')->render(new \block_earlywarning\output\dashboard($course, $level, $cancontact));
echo $OUTPUT->footer();
