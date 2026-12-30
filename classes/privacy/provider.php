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

namespace block_earlywarning\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: cached risk scores (about students) and contact notes (about
 * students, written by teachers), both stored per course.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe what we store.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('block_earlywarning_scores', [
            'courseid' => 'privacy:metadata:scores:courseid',
            'userid' => 'privacy:metadata:scores:userid',
            'score' => 'privacy:metadata:scores:score',
            'level' => 'privacy:metadata:scores:level',
            'signals' => 'privacy:metadata:scores:signals',
            'reasons' => 'privacy:metadata:scores:reasons',
            'activity' => 'privacy:metadata:scores:activity',
            'timecomputed' => 'privacy:metadata:scores:timecomputed',
        ], 'privacy:metadata:scores');
        $collection->add_database_table('block_earlywarning_contacts', [
            'courseid' => 'privacy:metadata:contacts:courseid',
            'userid' => 'privacy:metadata:contacts:userid',
            'teacherid' => 'privacy:metadata:contacts:teacherid',
            'type' => 'privacy:metadata:contacts:type',
            'note' => 'privacy:metadata:contacts:note',
            'timecreated' => 'privacy:metadata:contacts:timecreated',
        ], 'privacy:metadata:contacts');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Course contexts where the user has a score or appears in a contact note.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $params = ['level' => CONTEXT_COURSE, 'userid' => $userid];
        $contextlist->add_from_sql("SELECT ctx.id FROM {context} ctx
                                      JOIN {block_earlywarning_scores} s ON s.courseid = ctx.instanceid
                                     WHERE ctx.contextlevel = :level AND s.userid = :userid", $params);
        $params += ['userid2' => $userid];
        $contextlist->add_from_sql("SELECT ctx.id FROM {context} ctx
                                      JOIN {block_earlywarning_contacts} c ON c.courseid = ctx.instanceid
                                     WHERE ctx.contextlevel = :level AND (c.userid = :userid OR c.teacherid = :userid2)", $params);
        return $contextlist;
    }

    /**
     * Users with data in a course context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        $params = ['courseid' => $context->instanceid];
        $userlist->add_from_sql('userid', 'SELECT userid FROM {block_earlywarning_scores} WHERE courseid = :courseid', $params);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {block_earlywarning_contacts} WHERE courseid = :courseid', $params);
        $userlist->add_from_sql(
            'teacherid',
            'SELECT teacherid FROM {block_earlywarning_contacts} WHERE courseid = :courseid',
            $params
        );
    }

    /**
     * Export.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $courseid = $context->instanceid;
            $subcontext = [get_string('pluginname', 'block_earlywarning')];
            $score = $DB->get_record('block_earlywarning_scores', ['courseid' => $courseid, 'userid' => $userid]);
            if ($score) {
                writer::with_context($context)->export_data(
                    array_merge($subcontext, [get_string('privacy:path:score', 'block_earlywarning')]),
                    (object) [
                        'score' => $score->score,
                        'level' => $score->level,
                        'signals' => json_decode($score->signals),
                        'reasons' => json_decode($score->reasons),
                        'activity' => json_decode($score->activity),
                        'timecomputed' => transform::datetime($score->timecomputed),
                    ]
                );
            }
            $select = 'courseid = :courseid AND (userid = :userid OR teacherid = :teacherid)';
            $contacts = $DB->get_records_select(
                'block_earlywarning_contacts',
                $select,
                ['courseid' => $courseid, 'userid' => $userid, 'teacherid' => $userid],
                'timecreated ASC'
            );
            if ($contacts) {
                $data = array_values(array_map(fn($c) => (object) [
                    'about_you' => transform::yesno($c->userid == $userid),
                    'written_by_you' => transform::yesno($c->teacherid == $userid),
                    'type' => $c->type,
                    'note' => $c->note,
                    'timecreated' => transform::datetime($c->timecreated),
                ], $contacts));
                writer::with_context($context)->export_data(
                    array_merge($subcontext, [get_string('privacy:path:contacts', 'block_earlywarning')]),
                    (object) ['contacts' => $data]
                );
            }
        }
    }

    /**
     * Delete everything in a course context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if (!$context instanceof \context_course) {
            return;
        }
        $DB->delete_records('block_earlywarning_scores', ['courseid' => $context->instanceid]);
        $DB->delete_records('block_earlywarning_contacts', ['courseid' => $context->instanceid]);
    }

    /**
     * Delete one user's data in the approved contexts. Notes the user wrote as a teacher
     * are deleted too, since they cannot be meaningfully kept without an author.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                self::delete_users_in_course((int) $context->instanceid, [$userid]);
            }
        }
    }

    /**
     * Delete several users' data in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course && $userlist->get_userids()) {
            self::delete_users_in_course((int) $context->instanceid, $userlist->get_userids());
        }
    }

    /**
     * Shared delete.
     *
     * @param int $courseid
     * @param int[] $userids
     */
    private static function delete_users_in_course(int $courseid, array $userids): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        [$in2, $params2] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 't');
        $params['courseid'] = $courseid;
        $DB->delete_records_select('block_earlywarning_scores', "courseid = :courseid AND userid $in", $params);
        $DB->delete_records_select(
            'block_earlywarning_contacts',
            "courseid = :courseid AND (userid $in OR teacherid $in2)",
            $params + $params2
        );
    }
}
