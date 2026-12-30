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
 * Reads and writes the cached risk scores and the contact log.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class service {
    /**
     * Courses that have an at-risk block, with that block's config.
     * If a course has several instances the first one wins.
     *
     * @return array<int, \stdClass> courseid => decoded config (may be empty)
     */
    public static function courses_with_block(): array {
        global $DB;
        $sql = "SELECT bi.id, ctx.instanceid AS courseid, bi.configdata
                   FROM {block_instances} bi
                   JOIN {context} ctx ON ctx.id = bi.parentcontextid AND ctx.contextlevel = :courselevel
                  WHERE bi.blockname = 'earlywarning' AND ctx.instanceid <> :siteid
               ORDER BY bi.id";
        $out = [];
        foreach ($DB->get_records_sql($sql, ['courselevel' => CONTEXT_COURSE, 'siteid' => SITEID]) as $r) {
            if (!isset($out[$r->courseid])) {
                $out[(int) $r->courseid] = self::decode_config($r->configdata);
            }
        }
        return $out;
    }

    /**
     * Config of the block in one course (defaults if none).
     *
     * @param int $courseid
     * @return \stdClass
     */
    public static function course_config(int $courseid): \stdClass {
        return self::courses_with_block()[$courseid] ?? new \stdClass();
    }

    /**
     * Decode block configdata safely.
     *
     * @param string|null $configdata
     * @return \stdClass
     */
    private static function decode_config(?string $configdata): \stdClass {
        if (empty($configdata)) {
            return new \stdClass();
        }
        $config = unserialize_object(base64_decode($configdata));
        return $config instanceof \stdClass ? $config : new \stdClass();
    }

    /**
     * Recompute and store the scores of every student in a course.
     *
     * @param \stdClass $course
     * @param array|\stdClass|null $config Block config.
     * @param int|null $now Override "now", for tests.
     * @return int Number of students scored.
     */
    public static function compute_course(\stdClass $course, array|\stdClass|null $config = null, ?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $scorer = new scorer($config);
        $all = (new signals($course, $now))->for_course();

        $transaction = $DB->start_delegated_transaction();
        $existing = $DB->get_records_menu('block_earlywarning_scores', ['courseid' => $course->id], '', 'userid, id');
        foreach ($all as $userid => $sig) {
            $result = $scorer->score($sig);
            $activity = $sig['activity'];
            unset($sig['activity']);
            $record = (object) [
                'courseid' => $course->id,
                'userid' => $userid,
                'score' => $result['score'],
                'level' => $result['level'],
                'signals' => json_encode($sig),
                'reasons' => json_encode($result['reasons']),
                'activity' => json_encode(array_values($activity)),
                'timecomputed' => $now,
            ];
            if (isset($existing[$userid])) {
                $record->id = $existing[$userid];
                $DB->update_record('block_earlywarning_scores', $record);
                unset($existing[$userid]);
            } else {
                $DB->insert_record('block_earlywarning_scores', $record);
            }
        }
        // Students who left the course drop off the dashboard.
        if ($existing) {
            $DB->delete_records_list('block_earlywarning_scores', 'id', array_values($existing));
        }
        $transaction->allow_commit();
        return count($all);
    }

    /**
     * Dashboard rows for a course, highest risk first.
     *
     * The caller must have checked block/earlywarning:view in the course context.
     *
     * @param int $courseid
     * @param string|null $level Only this level, or null for all.
     * @return array<int, \stdClass>
     */
    public static function get_rows(int $courseid, ?string $level = null): array {
        global $DB;
        $userfields = \core_user\fields::for_name()->with_userpic()->get_sql('u', false, '', '', false)->selects;
        $params = ['courseid' => $courseid, 'courseid2' => $courseid];
        $where = '';
        if ($level !== null && in_array($level, [scorer::LEVEL_HIGH, scorer::LEVEL_MEDIUM, scorer::LEVEL_LOW], true)) {
            $where = 'AND s.level = :level';
            $params['level'] = $level;
        }
        $sql = "SELECT s.*, $userfields, u.email, lc.lastcontact
                   FROM {block_earlywarning_scores} s
                   JOIN {user} u ON u.id = s.userid AND u.deleted = 0
              LEFT JOIN (SELECT userid, MAX(timecreated) AS lastcontact
                           FROM {block_earlywarning_contacts}
                          WHERE courseid = :courseid2
                       GROUP BY userid) lc ON lc.userid = s.userid
                  WHERE s.courseid = :courseid $where
               ORDER BY s.score DESC, u.lastname ASC, u.firstname ASC";
        return array_values($DB->get_records_sql($sql, $params));
    }

    /**
     * Count of students per level.
     *
     * @param int $courseid
     * @return array{high:int, medium:int, low:int}
     */
    public static function level_counts(int $courseid): array {
        global $DB;
        $counts = $DB->get_records_sql_menu("SELECT level, COUNT(1) FROM {block_earlywarning_scores}
                                               WHERE courseid = :courseid GROUP BY level", ['courseid' => $courseid]);
        return [
            scorer::LEVEL_HIGH => (int) ($counts[scorer::LEVEL_HIGH] ?? 0),
            scorer::LEVEL_MEDIUM => (int) ($counts[scorer::LEVEL_MEDIUM] ?? 0),
            scorer::LEVEL_LOW => (int) ($counts[scorer::LEVEL_LOW] ?? 0),
        ];
    }

    /**
     * When the scores for a course were last computed (0 if never).
     *
     * @param int $courseid
     * @return int
     */
    public static function last_computed(int $courseid): int {
        global $DB;
        return (int) $DB->get_field_sql(
            "SELECT MAX(timecomputed) FROM {block_earlywarning_scores} WHERE courseid = ?",
            [$courseid]
        );
    }

    /**
     * Log a contact (a sent nudge or a manual note).
     *
     * @param int $courseid
     * @param int $userid Student.
     * @param int $teacherid
     * @param string $type 'nudge' or 'note'
     * @param string $note
     * @return int new record id
     */
    public static function log_contact(int $courseid, int $userid, int $teacherid, string $type, string $note): int {
        global $DB;
        return $DB->insert_record('block_earlywarning_contacts', (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'teacherid' => $teacherid,
            'type' => $type === 'nudge' ? 'nudge' : 'note',
            'note' => \core_text::substr(trim($note), 0, 4000),
            'timecreated' => time(),
        ]);
    }

    /**
     * Whether a user is a scored student of the course (guards the actions against arbitrary user ids).
     *
     * @param int $courseid
     * @param int $userid
     * @return bool
     */
    public static function is_scored_student(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists('block_earlywarning_scores', ['courseid' => $courseid, 'userid' => $userid]);
    }

    /**
     * Human reason texts from a stored row.
     *
     * @param \stdClass $row
     * @return string[]
     */
    public static function reason_texts(\stdClass $row): array {
        $reasons = json_decode($row->reasons ?? '[]', true) ?: [];
        return array_map([scorer::class, 'reason_text'], $reasons);
    }
}
