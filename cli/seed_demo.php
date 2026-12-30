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
 * Seed believable at-risk demo data into an existing course.
 *
 * Adds a handful of assignments, quizzes and pages (tagged with idnumber "earlywarning-demo-*"),
 * then gives each enrolled student one of four engagement profiles and generates
 * matching course visits, log events, submissions, quiz attempts, grades and
 * activity completion. Finally it adds the block to the course and computes scores.
 *
 * Safe to re-run: demo activities are reused and the generated per-student data is
 * replaced, not duplicated. Never run it on a production site.
 *
 * Usage: php blocks/earlywarning/cli/seed_demo.php --courseid=2
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Normal install first; the fallback covers a symlinked development checkout.
require(is_file(__DIR__ . '/../../../config.php') ? __DIR__ . '/../../../config.php'
    : dirname($_SERVER['SCRIPT_FILENAME'], 4) . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

[$options, $unrecognised] = cli_get_params(['courseid' => 0, 'help' => false], ['h' => 'help']);
if ($options['help'] || !$options['courseid']) {
    cli_writeln("Seed at-risk demo data.\n\nOptions:\n  --courseid=ID  Course to seed (required)\n  -h, --help     This help");
    exit($options['help'] ? 0 : 1);
}

\core\cron::setup_user();
$course = get_course((int) $options['courseid']);
$context = context_course::instance($course->id);
$generator = new testing_data_generator();
$now = time();
mt_srand(20270103); // Same mix on every run.

// A course needs a timeline for "behind pace" to mean anything. Only fill dates that are unset.
$update = ['id' => $course->id];
if (empty($course->startdate)) {
    $update['startdate'] = $now - 8 * WEEKSECS;
}
if (empty($course->enddate)) {
    $update['enddate'] = ($update['startdate'] ?? $course->startdate) + 16 * WEEKSECS;
}
if (!$course->enablecompletion) {
    $update['enablecompletion'] = 1;
}
if (count($update) > 1) {
    $DB->update_record('course', (object) $update);
    rebuild_course_cache($course->id, true);
    $course = get_course($course->id);
    cli_writeln('Course dates/completion set.');
}

/**
 * Find a demo activity by idnumber or create it.
 *
 * @param string $modname
 * @param string $idnumber
 * @param array $record
 * @return stdClass module instance record with ->cmid
 */
function block_earlywarning_demo_module(string $modname, string $idnumber, array $record): stdClass {
    global $DB, $course, $generator;
    $cm = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => $idnumber]);
    if ($cm) {
        $instance = $DB->get_record($modname, ['id' => $cm->instance], '*', MUST_EXIST);
        // Keep dates relative to today on re-runs.
        $dates = array_intersect_key($record, array_flip(['duedate', 'allowsubmissionsfromdate', 'timeopen', 'timeclose']));
        if ($dates) {
            $DB->update_record($modname, (object) (['id' => $instance->id] + $dates));
        }
        $instance->cmid = $cm->id;
        return $instance;
    }
    $instance = $generator->create_module($modname, ['course' => $course->id, 'idnumber' => $idnumber,
        'completion' => COMPLETION_TRACKING_MANUAL] + $record);
    return $instance;
}

$assignspec = [
    ['Case study 1: Market entry', 35], ['Reflective essay: Leadership styles', 21],
    ['SWOT analysis of a local business', 10], ['Group pitch: Business plan outline', 3],
    ['Financial statements worksheet', -7],
];
$assigns = [];
foreach ($assignspec as $i => [$name, $daysago]) {
    $assigns[] = block_earlywarning_demo_module('assign', 'earlywarning-demo-assign-' . $i, [
        'name' => $name, 'duedate' => $now - $daysago * DAYSECS, 'allowsubmissionsfromdate' => $now - 42 * DAYSECS,
        'assignsubmission_onlinetext_enabled' => 1, 'nosubmissions' => 0, 'grade' => 100,
    ]);
}
$quizspec = [['Quiz 1: Business environments', 18], ['Quiz 2: Marketing mix', 5]];
$quizzes = [];
foreach ($quizspec as $i => [$name, $daysago]) {
    $quizzes[] = block_earlywarning_demo_module('quiz', 'earlywarning-demo-quiz-' . $i, [
        'name' => $name, 'timeopen' => $now - ($daysago + 7) * DAYSECS, 'timeclose' => $now - $daysago * DAYSECS,
        'grade' => 10, 'sumgrades' => 10,
    ]);
}
$pages = [];
foreach (
    ['Week 1 reading: What is a business?', 'Week 2 reading: Stakeholders', 'Week 3 reading: Marketing basics',
        'Week 4 reading: Operations', 'Week 5 reading: Finance for managers'] as $i => $name
) {
    $pages[] = block_earlywarning_demo_module('page', 'earlywarning-demo-page-' . $i, ['name' => $name]);
}
rebuild_course_cache($course->id, true);

// The block itself.
if (!$DB->record_exists('block_instances', ['blockname' => 'earlywarning', 'parentcontextid' => $context->id])) {
    $generator->create_block('earlywarning', ['parentcontextid' => $context->id, 'pagetypepattern' => 'course-view-*',
        'defaultregion' => 'side-pre', 'defaultweight' => -10]);
    cli_writeln('Block added to the course page.');
}

// Engagement profiles: [last visit days ago range, events per week (oldest..newest), submit rate, quiz rate,
// grade range %, completion rate].
$profiles = [
    'engaged' => [[0, 1], [9, 11, 10, 12, 11, 13, 12, 14], 1.0, 1.0, [72, 94], 0.95],
    'coasting' => [[1, 4], [7, 6, 8, 6, 5, 6, 5, 4], 0.8, 0.5, [58, 75], 0.65],
    'slipping' => [[9, 15], [8, 7, 6, 4, 3, 1, 0, 0], 0.45, 0.5, [38, 55], 0.35],
    'ghost' => [[19, 26], [5, 3, 1, 0, 0, 0, 0, 0], 0.0, 0.0, [15, 30], 0.05],
];
[$sql, $params] = get_enrolled_sql($context, 'moodle/course:isincompletionreports', 0, true);
$students = $DB->get_records_sql("SELECT u.* FROM {user} u WHERE u.id IN ($sql) ORDER BY u.id", $params);
// Mostly healthy class with a believable tail: 45% engaged, 25% coasting, 20% slipping, 10% ghost.
$plan = [];
$n = count($students);
foreach (array_values($students) as $i => $s) {
    $f = $i / max(1, $n);
    $plan[$s->id] = $f < 0.45 ? 'engaged' : ($f < 0.70 ? 'coasting' : ($f < 0.90 ? 'slipping' : 'ghost'));
}
// Shuffle profile assignment deterministically so the risky students are not simply the last ids.
$keys = array_keys($plan);
$vals = array_values($plan);
for ($i = count($vals) - 1; $i > 0; $i--) {
    $j = mt_rand(0, $i);
    [$vals[$i], $vals[$j]] = [$vals[$j], $vals[$i]];
}
$plan = array_combine($keys, $vals);

$assignids = array_map(fn($a) => $a->id, $assigns);
$quizids = array_map(fn($q) => $q->id, $quizzes);
$cmids = array_merge(
    array_map(fn($a) => $a->cmid, $assigns),
    array_map(fn($q) => $q->cmid, $quizzes),
    array_map(fn($p) => $p->cmid, $pages)
);
$coursestart = (int) $course->startdate;

$transaction = $DB->start_delegated_transaction();
foreach ($students as $student) {
    [$range, $weekly, $submitrate, $quizrate, $graderange, $completionrate] = $profiles[$plan[$student->id]];
    $uid = (int) $student->id;

    // Wipe what a previous run generated for this student.
    [$ain, $ap] = $DB->get_in_or_equal($assignids, SQL_PARAMS_NAMED);
    $DB->delete_records_select('assign_submission', "assignment $ain AND userid = :uid", $ap + ['uid' => $uid]);
    [$qin, $qp] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
    foreach ($DB->get_records_select('quiz_attempts', "quiz $qin AND userid = :uid", $qp + ['uid' => $uid]) as $a) {
        $DB->delete_records('question_usages', ['id' => $a->uniqueid]);
        $DB->delete_records('quiz_attempts', ['id' => $a->id]);
    }
    [$cin, $cp] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED);
    $DB->delete_records_select('course_modules_completion', "coursemoduleid $cin AND userid = :uid", $cp + ['uid' => $uid]);
    $DB->delete_records_select(
        'logstore_standard_log',
        "courseid = :cid AND userid = :uid AND origin = 'ewdemo'",
        ['cid' => $course->id, 'uid' => $uid]
    );

    // Last visit.
    $lastaccess = $now - mt_rand($range[0] * DAYSECS, $range[1] * DAYSECS + DAYSECS - 1);
    $DB->delete_records('user_lastaccess', ['userid' => $uid, 'courseid' => $course->id]);
    $DB->insert_record('user_lastaccess', (object) ['userid' => $uid, 'courseid' => $course->id, 'timeaccess' => $lastaccess]);
    $DB->set_field('user', 'lastaccess', max($lastaccess, (int) $student->lastaccess), ['id' => $uid]);

    // Weekly log events, never after the last visit.
    $logs = [];
    foreach ($weekly as $w => $count) {
        $count = max(0, $count + mt_rand(-2, 2));
        $weekstart = $now - (8 - $w) * WEEKSECS;
        for ($k = 0; $k < $count; $k++) {
            $t = min($lastaccess, $weekstart + mt_rand(0, WEEKSECS - 1));
            if ($t < $coursestart) {
                continue;
            }
            $logs[] = (object) ['eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed',
                'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => $context->id,
                'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $course->id, 'userid' => $uid,
                'courseid' => $course->id, 'anonymous' => 0, 'origin' => 'ewdemo', 'timecreated' => $t];
        }
    }
    $DB->insert_records('logstore_standard_log', $logs);

    // Submissions and assignment grades for the assignments that are already due.
    foreach ($assigns as $assign) {
        if ($assign->duedate > $now || mt_rand(1, 100) > $submitrate * 100) {
            continue;
        }
        $DB->insert_record('assign_submission', (object) ['assignment' => $assign->id, 'userid' => $uid,
            'status' => 'submitted', 'latest' => 1, 'attemptnumber' => 0, 'groupid' => 0,
            'timecreated' => $assign->duedate - DAYSECS, 'timemodified' => $assign->duedate - HOURSECS]);
        $grade = mt_rand($graderange[0], $graderange[1]);
        grade_update(
            'mod/assign',
            $course->id,
            'mod',
            'assign',
            $assign->id,
            0,
            ['userid' => $uid, 'rawgrade' => $grade]
        );
        $DB->insert_record('course_modules_completion', (object) ['coursemoduleid' => $assign->cmid, 'userid' => $uid,
            'completionstate' => COMPLETION_COMPLETE, 'timemodified' => $assign->duedate - HOURSECS]);
    }
    // Missed work counts as zero in the gradebook for the ones that were never handed in.
    foreach ($assigns as $assign) {
        if ($assign->duedate < $now && !$DB->record_exists('assign_submission', ['assignment' => $assign->id, 'userid' => $uid])) {
            grade_update('mod/assign', $course->id, 'mod', 'assign', $assign->id, 0, ['userid' => $uid, 'rawgrade' => 0]);
        }
    }

    // Finished quiz attempts (a minimal usage row so the attempt is self-consistent).
    $quizcontextcache = [];
    foreach ($quizzes as $quiz) {
        if (mt_rand(1, 100) > $quizrate * 100) {
            continue;
        }
        $quizcontext = context_module::instance($quiz->cmid);
        $usageid = $DB->insert_record('question_usages', (object) ['contextid' => $quizcontext->id,
            'component' => 'mod_quiz', 'preferredbehaviour' => 'deferredfeedback']);
        $finish = $quiz->timeclose - mt_rand(1, 5) * DAYSECS;
        $score = round(10 * mt_rand($graderange[0], $graderange[1]) / 100, 2);
        $DB->insert_record('quiz_attempts', (object) ['quiz' => $quiz->id, 'userid' => $uid, 'attempt' => 1,
            'uniqueid' => $usageid, 'layout' => '', 'currentpage' => 0, 'preview' => 0, 'state' => 'finished',
            'timestart' => $finish - 1800, 'timefinish' => $finish, 'timemodified' => $finish, 'sumgrades' => $score]);
        grade_update('mod/quiz', $course->id, 'mod', 'quiz', $quiz->id, 0, ['userid' => $uid, 'rawgrade' => $score]);
        $DB->insert_record('course_modules_completion', (object) ['coursemoduleid' => $quiz->cmid, 'userid' => $uid,
            'completionstate' => COMPLETION_COMPLETE, 'timemodified' => $finish]);
    }

    // Readings ticked off.
    foreach ($pages as $page) {
        if (mt_rand(1, 100) <= $completionrate * 100) {
            $DB->insert_record('course_modules_completion', (object) ['coursemoduleid' => $page->cmid, 'userid' => $uid,
                'completionstate' => COMPLETION_COMPLETE, 'timemodified' => min($lastaccess, $now - DAYSECS)]);
        }
    }
}
$transaction->allow_commit();

// Make the gradebook recompute course totals, then score everybody.
grade_force_full_regrading($course->id);
grade_regrade_final_grades($course->id);
\cache_helper::purge_by_event('changesincompletion');
$count = \block_earlywarning\local\service::compute_course(
    $course,
    \block_earlywarning\local\service::course_config((int) $course->id)
);
$levels = \block_earlywarning\local\service::level_counts((int) $course->id);
cli_writeln("Scored {$count} students: {$levels['high']} high, {$levels['medium']} medium, {$levels['low']} low.");
