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
 * Collects the raw engagement signals for every student in a course, in a handful of
 * set-based queries (one per signal, never one per student).
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class signals {
    /** @var int Number of weeks shown in the activity sparkline. */
    public const WEEKS = 8;

    /** @var \stdClass */
    private \stdClass $course;
    /** @var int */
    private int $now;

    /**
     * Constructor.
     *
     * @param \stdClass $course Course record.
     * @param int|null $now Override "now", for tests.
     */
    public function __construct(\stdClass $course, ?int $now = null) {
        $this->course = $course;
        $this->now = $now ?? time();
    }

    /**
     * Ids of the students we score: active enrolments that land in completion reports
     * (the student archetype), so teachers and managers are never scored.
     *
     * @return int[]
     */
    public function student_ids(): array {
        global $DB;
        $context = \context_course::instance($this->course->id);
        [$sql, $params] = get_enrolled_sql($context, 'moodle/course:isincompletionreports', 0, true);
        return array_map('intval', $DB->get_fieldset_sql($sql, $params));
    }

    /**
     * Signals for every student, keyed by user id.
     *
     * @return array<int, array>
     */
    public function for_course(): array {
        $userids = $this->student_ids();
        if (!$userids) {
            return [];
        }
        $lastaccess = $this->last_access($userids);
        $enrolled = $this->enrolment_start($userids);
        $assign = $this->missed_assignments($userids);
        $quiz = $this->missed_quizzes($userids);
        [$grades, $avg] = $this->grades($userids);
        [$progress, $expected] = $this->progress($userids);
        $activity = $this->weekly_activity($userids);

        $out = [];
        foreach ($userids as $uid) {
            $out[$uid] = [
                'daysinactive' => isset($lastaccess[$uid]) ? self::days($this->now - $lastaccess[$uid]) : null,
                'daysenrolled' => isset($enrolled[$uid]) ? self::days($this->now - $enrolled[$uid]) : 0,
                'missedassign' => $assign === null ? null : ($assign[$uid] ?? 0),
                'missedquiz' => $quiz === null ? null : ($quiz[$uid] ?? 0),
                'grade' => $grades[$uid] ?? null,
                'courseavg' => isset($grades[$uid]) ? $avg : null,
                'progress' => $progress === null ? null : ($progress[$uid] ?? 0.0),
                'expected' => $expected,
                'activity' => $activity[$uid] ?? array_fill(0, self::WEEKS, 0),
                'lastaccess' => $lastaccess[$uid] ?? 0,
            ];
        }
        return $out;
    }

    /**
     * Last course access per user.
     *
     * @param int[] $userids
     * @return array<int, int>
     */
    private function last_access(array $userids): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $this->course->id;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT userid, timeaccess FROM {user_lastaccess} WHERE courseid = :courseid AND userid $in",
            $params
        ));
    }

    /**
     * Earliest enrolment start per user (falls back to when the enrolment was created).
     *
     * @param int[] $userids
     * @return array<int, int>
     */
    private function enrolment_start(array $userids): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $this->course->id;
        $sql = "SELECT ue.userid, MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE e.courseid = :courseid AND ue.userid $in
               GROUP BY ue.userid";
        return array_map('intval', $DB->get_records_sql_menu($sql, $params));
    }

    /**
     * Visible, non-deleted module instances of a type in this course.
     *
     * @param string $modname
     * @return array<int, \cm_info> keyed by instance id
     */
    private function visible_instances(string $modname): array {
        $modinfo = get_fast_modinfo((int) $this->course->id, -1);
        $out = [];
        foreach ($modinfo->get_instances_of($modname) as $instanceid => $cm) {
            if ($cm->visible && !$cm->deletioninprogress) {
                $out[$instanceid] = $cm;
            }
        }
        return $out;
    }

    /**
     * Assignments past their due date with no submitted attempt, per user.
     * Granted extensions that have not expired yet do not count as missed.
     *
     * @param int[] $userids
     * @return array<int, int>|null null when the course has no assignment that is due yet.
     */
    private function missed_assignments(array $userids): ?array {
        global $DB;
        $cms = $this->visible_instances('assign');
        if (!$cms) {
            return null;
        }
        [$ain, $aparams] = $DB->get_in_or_equal(array_keys($cms), SQL_PARAMS_NAMED, 'a');
        $aparams['now'] = $this->now;
        $due = $DB->get_fieldset_sql("SELECT id FROM {assign}
                                        WHERE id $ain AND duedate > 0 AND duedate < :now AND nosubmissions = 0", $aparams);
        if (!$due) {
            return null;
        }
        [$din, $dparams] = $DB->get_in_or_equal($due, SQL_PARAMS_NAMED, 'd');
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params = $dparams + $uparams + ['now' => $this->now];

        // Everything a user has handed in or is still allowed to hand in.
        $covered = [];
        $rs = $DB->get_recordset_sql("SELECT s.id, s.assignment, s.userid
                                         FROM {assign_submission} s
                                        WHERE s.assignment $din AND s.userid $uin
                                              AND s.latest = 1 AND s.status = 'submitted'", $params);
        foreach ($rs as $r) {
            $covered[$r->userid][$r->assignment] = true;
        }
        $rs->close();
        $rs = $DB->get_recordset_sql("SELECT f.id, f.assignment, f.userid
                                         FROM {assign_user_flags} f
                                        WHERE f.assignment $din AND f.userid $uin AND f.extensionduedate > :now", $params);
        foreach ($rs as $r) {
            $covered[$r->userid][$r->assignment] = true;
        }
        $rs->close();

        $out = [];
        foreach ($userids as $uid) {
            $out[$uid] = count($due) - count($covered[$uid] ?? []);
        }
        return $out;
    }

    /**
     * Quizzes whose close date has passed with no finished attempt, per user.
     *
     * @param int[] $userids
     * @return array<int, int>|null null when no quiz has closed yet.
     */
    private function missed_quizzes(array $userids): ?array {
        global $DB;
        $cms = $this->visible_instances('quiz');
        if (!$cms) {
            return null;
        }
        [$qin, $qparams] = $DB->get_in_or_equal(array_keys($cms), SQL_PARAMS_NAMED, 'q');
        $qparams['now'] = $this->now;
        $closed = $DB->get_fieldset_sql("SELECT id FROM {quiz} WHERE id $qin AND timeclose > 0 AND timeclose < :now", $qparams);
        if (!$closed) {
            return null;
        }
        [$cin, $cparams] = $DB->get_in_or_equal($closed, SQL_PARAMS_NAMED, 'c');
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT userid, COUNT(DISTINCT quiz)
                   FROM {quiz_attempts}
                  WHERE quiz $cin AND userid $uin AND state = 'finished' AND preview = 0
               GROUP BY userid";
        $done = $DB->get_records_sql_menu($sql, $cparams + $uparams);
        $out = [];
        foreach ($userids as $uid) {
            $out[$uid] = count($closed) - (int) ($done[$uid] ?? 0);
        }
        return $out;
    }

    /**
     * Course total as a percentage per user, plus the class average of those percentages.
     *
     * @param int[] $userids
     * @return array{0: array<int, float>, 1: float|null}
     */
    private function grades(array $userids): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        grade_regrade_final_grades_if_required($this->course);

        [$uin, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $this->course->id;
        // With Natural aggregation and "exclude empty grades" each user's maximum differs (items not yet
        // graded drop out), and Moodle stores it in grade_grades.rawgrademax; fall back to the item range.
        $sql = "SELECT gg.userid, gg.finalgrade,
                       CASE WHEN gg.rawgrademax > gg.rawgrademin THEN gg.rawgrademin ELSE gi.grademin END AS grademin,
                       CASE WHEN gg.rawgrademax > gg.rawgrademin THEN gg.rawgrademax ELSE gi.grademax END AS grademax
                   FROM {grade_items} gi
                   JOIN {grade_grades} gg ON gg.itemid = gi.id
                  WHERE gi.courseid = :courseid AND gi.itemtype = 'course'
                        AND gg.finalgrade IS NOT NULL AND gg.userid $uin";
        $out = [];
        foreach ($DB->get_records_sql($sql, $params) as $r) {
            $range = (float) $r->grademax - (float) $r->grademin;
            if ($range <= 0) {
                continue;
            }
            $out[(int) $r->userid] = 100 * ((float) $r->finalgrade - (float) $r->grademin) / $range;
        }
        // The average needs at least three graded students to mean anything.
        $avg = count($out) >= 3 ? array_sum($out) / count($out) : null;
        if ($avg === null) {
            return [[], null];
        }
        return [$out, $avg];
    }

    /**
     * Percentage of tracked activities each user completed, and the percentage they should
     * have completed by now if they worked through the course at an even pace.
     *
     * @param int[] $userids
     * @return array{0: array<int, float>|null, 1: float|null}
     */
    private function progress(array $userids): array {
        global $DB;
        $completion = new \completion_info($this->course);
        if (!$completion->is_enabled() || empty($this->course->enddate) || $this->course->enddate <= $this->course->startdate) {
            return [null, null];
        }
        $cmids = [];
        foreach (get_fast_modinfo((int) $this->course->id, -1)->get_cms() as $cm) {
            if ($cm->completion != COMPLETION_TRACKING_NONE && $cm->visible && !$cm->deletioninprogress) {
                $cmids[] = $cm->id;
            }
        }
        if (!$cmids) {
            return [null, null];
        }
        [$cin, $cparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'c');
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT userid, COUNT(1)
                   FROM {course_modules_completion}
                  WHERE coursemoduleid $cin AND userid $uin AND completionstate IN (1, 2)
               GROUP BY userid";
        $done = $DB->get_records_sql_menu($sql, $cparams + $uparams);
        $out = [];
        foreach ($userids as $uid) {
            $out[$uid] = 100 * (int) ($done[$uid] ?? 0) / count($cmids);
        }
        $elapsed = ($this->now - $this->course->startdate) / ($this->course->enddate - $this->course->startdate);
        $expected = 100 * max(0.0, min(1.0, $elapsed));
        return [$out, $expected];
    }

    /**
     * Log events per user per week for the last WEEKS weeks, oldest week first.
     *
     * @param int[] $userids
     * @return array<int, int[]>
     */
    private function weekly_activity(array $userids): array {
        global $DB;
        $start = $this->now - self::WEEKS * WEEKSECS;
        [$uin, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params += ['courseid' => $this->course->id, 'start' => $start, 'now' => $this->now];
        // The bucket expression uses an integer literal (computed here, never user input) so the
        // SELECT and GROUP BY expressions are identical, which PostgreSQL requires.
        $bucket = 'FLOOR((timecreated - ' . (int) $start . ') / ' . WEEKSECS . ')';
        $sql = "SELECT " . $DB->sql_concat('userid', "'-'", 'wk') . " AS id, userid, wk, cnt
                  FROM (SELECT userid, $bucket AS wk, COUNT(1) AS cnt
                          FROM {logstore_standard_log}
                         WHERE courseid = :courseid AND userid $uin AND timecreated >= :start AND timecreated <= :now
                      GROUP BY userid, $bucket) w";
        $out = [];
        foreach ($DB->get_records_sql($sql, $params) as $r) {
            $wk = min(self::WEEKS - 1, max(0, (int) $r->wk));
            $out[(int) $r->userid] ??= array_fill(0, self::WEEKS, 0);
            $out[(int) $r->userid][$wk] += (int) $r->cnt;
        }
        return $out;
    }

    /**
     * Whole days in a number of seconds.
     *
     * @param int $seconds
     * @return int
     */
    private static function days(int $seconds): int {
        return max(0, intdiv($seconds, DAYSECS));
    }
}
