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
 * English strings for block_earlywarning.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actions'] = 'Actions';
$string['allclear'] = 'Nobody is flagged right now. Everyone is keeping pace.';
$string['cancel'] = 'Cancel';
$string['computenow'] = 'Compute now';
$string['config_assignments_cap'] = 'Missed assignments for full weight';
$string['config_assignments_cap_help'] = 'How many missed assignments count as the worst case for this signal. One missed assignment out of 3 gives a third of the weight.';
$string['config_grades_gap_cap'] = 'Grade gap for full weight (percentage points)';
$string['config_grades_gap_cap_help'] = 'How far below the class average a student\'s course total has to be before the grade signal is maxed out. Students at or above average score zero here.';
$string['config_inactivity_critical'] = 'Days inactive for full weight';
$string['config_inactivity_critical_help'] = 'After this many days without opening the course the inactivity signal is maxed out.';
$string['config_inactivity_grace'] = 'Grace period (days)';
$string['config_inactivity_grace_help'] = 'Days without opening the course that are ignored. A weekend away should not flag anyone.';
$string['config_inactivity_order'] = 'Must be larger than the grace period.';
$string['config_progress_gap_cap'] = 'Pace gap for full weight (percentage points)';
$string['config_progress_gap_cap_help'] = 'Expected progress is the share of the course duration (start to end date) that has passed. A student this many points behind it gets the full weight. Needs completion tracking and a course end date.';
$string['config_quizzes_cap'] = 'Missed quizzes for full weight';
$string['config_quizzes_cap_help'] = 'How many closed quizzes without a finished attempt count as the worst case.';
$string['config_range'] = 'Enter a whole number from {$a->min} to {$a->max}.';
$string['config_threshold_high'] = 'High risk from score';
$string['config_threshold_medium'] = 'Medium risk from score';
$string['config_threshold_order'] = 'The medium threshold must be lower than the high threshold.';
$string['config_thresholds'] = 'Risk levels';
$string['config_tuning'] = 'Fine tuning';
$string['config_weights'] = 'Signal weights';
$string['config_weights_desc'] = 'How much each signal counts towards the 0-100 risk score. Weights are relative: 30 / 25 / 15 / 15 / 15 is the same as 6 / 5 / 3 / 3 / 3. Set a weight to 0 to ignore a signal.';
$string['config_weights_zero'] = 'At least one signal needs a weight above 0.';
$string['contact_note'] = 'Note';
$string['contact_note_placeholder'] = 'e.g. Phoned, has a family emergency, will catch up by Friday.';
$string['contact_saved'] = 'Contact with {$a} logged.';
$string['contact_title'] = 'Mark {$a} as contacted';
$string['contacted'] = 'Contacted {$a}';
$string['dashboard'] = 'At-risk students';
$string['dashboard_intro'] = 'Scores combine course visits, missed assignments and quizzes, grades against the class average and completion pace. Updated nightly.';
$string['daysago'] = '{$a} days ago';
$string['digest_intro'] = '{$a->course}: {$a->high} students at high risk and {$a->medium} at medium risk this week.';
$string['digest_subject'] = 'Weekly at-risk digest: {$a->course}';
$string['earlywarning:addinstance'] = 'Add a new Early warning block';
$string['earlywarning:contact'] = 'Send nudges and log contact with at-risk students';
$string['earlywarning:receivedigest'] = 'Receive the weekly at-risk digest';
$string['earlywarning:view'] = 'View the at-risk students dashboard';
$string['exportcsv'] = 'Export CSV';
$string['lastcomputed'] = 'Updated {$a}';
$string['lastcontact'] = 'Last contact';
$string['lastcourseaccess'] = 'Last course access';
$string['level'] = 'Risk level';
$string['level_high'] = 'High risk';
$string['level_low'] = 'On track';
$string['level_medium'] = 'Medium risk';
$string['markcontacted'] = 'Mark as contacted';
$string['messageprovider:digest'] = 'Weekly digest of at-risk students';
$string['messageprovider:nudge'] = 'Check-in messages from your teachers';
$string['nodata'] = 'No scores yet. They are computed every night, or you can compute them now.';
$string['nudge'] = 'Send nudge';
$string['nudge_help'] = 'Sent as a Moodle message from you. Edit it before sending.';
$string['nudge_send'] = 'Send message';
$string['nudge_sent'] = 'Message sent to {$a}.';
$string['nudge_subject'] = 'Checking in about {$a}';
$string['nudge_template'] = 'Hi {$a->firstname},

I noticed you haven\'t been as active in {$a->coursename} lately, and I wanted to check in. Is anything getting in the way? If you\'re stuck on an assignment or need more time, send me a message and we\'ll work something out together.

Best,
{$a->teacher}';
$string['nudge_title'] = 'Nudge {$a}';
$string['opendashboard'] = 'Open dashboard';
$string['pctofclass'] = '{$a}% of class';
$string['pluginname'] = 'Early warning';
$string['privacy:metadata:contacts'] = 'Log of teachers contacting students flagged as at risk.';
$string['privacy:metadata:contacts:courseid'] = 'The course.';
$string['privacy:metadata:contacts:note'] = 'The message sent or the note the teacher wrote.';
$string['privacy:metadata:contacts:teacherid'] = 'The teacher who made contact.';
$string['privacy:metadata:contacts:timecreated'] = 'When the contact happened.';
$string['privacy:metadata:contacts:type'] = 'Whether it was a nudge message or a manual note.';
$string['privacy:metadata:contacts:userid'] = 'The student who was contacted.';
$string['privacy:metadata:core_message'] = 'Nudges and digests are sent through the messaging system.';
$string['privacy:metadata:scores'] = 'Cached risk scores computed from course activity.';
$string['privacy:metadata:scores:activity'] = 'Number of logged actions per week for the last 8 weeks.';
$string['privacy:metadata:scores:courseid'] = 'The course.';
$string['privacy:metadata:scores:level'] = 'The risk level (high, medium or low).';
$string['privacy:metadata:scores:reasons'] = 'Why the student was flagged.';
$string['privacy:metadata:scores:score'] = 'The 0-100 risk score.';
$string['privacy:metadata:scores:signals'] = 'The raw values the score was computed from (days inactive, missed items, grades, progress).';
$string['privacy:metadata:scores:timecomputed'] = 'When the score was computed.';
$string['privacy:metadata:scores:userid'] = 'The student.';
$string['privacy:path:contacts'] = 'Contact log';
$string['privacy:path:score'] = 'Risk score';
$string['reason_behindpace'] = '{$a->progress}% done, {$a->expected}% expected';
$string['reason_inactive'] = 'No login for {$a->days} days';
$string['reason_lowgrade'] = 'Grade {$a->grade}% vs class {$a->avg}%';
$string['reason_missedassign'] = '{$a->count} missed assignments';
$string['reason_missedassign1'] = '1 missed assignment';
$string['reason_missedquiz'] = '{$a->count} missed quizzes';
$string['reason_missedquiz1'] = '1 missed quiz';
$string['reason_neveraccessed'] = 'Never opened the course ({$a->days} days enrolled)';
$string['recompute'] = 'Recompute';
$string['recomputed'] = 'Risk scores recomputed.';
$string['score'] = 'Score';
$string['scoringmodel'] = 'Scoring model';
$string['signal_assignments'] = 'Missed assignments';
$string['signal_grades'] = 'Low grades vs class average';
$string['signal_inactivity'] = 'Days since last course visit';
$string['signal_progress'] = 'Completion behind pace';
$string['signal_quizzes'] = 'Missed quizzes';
$string['sparkline_label'] = 'Weekly activity, last 8 weeks: {$a}';
$string['student'] = 'Student';
$string['students'] = 'students';
$string['task_compute'] = 'Compute at-risk student scores';
$string['task_digest'] = 'Send weekly at-risk digest to teachers';
$string['thresholds_summary'] = 'High from {$a->high}, medium from {$a->medium}';
$string['viewall'] = 'View all {$a} students';
$string['weeklyactivity'] = 'Activity (8 wks)';
$string['why'] = 'Why flagged';
$string['yesterday'] = 'yesterday';
