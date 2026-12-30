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

namespace block_earlywarning\output;

use block_earlywarning\local\scorer;

/**
 * Turns a stored score row into template data. Shared by the block, the dashboard and the CSV export.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class row_presenter {
    /** @var string[] Reason signal => icon (Font Awesome 6 free solid, bundled with Boost). */
    private const ICONS = [
        'inactivity' => 'fa-moon',
        'assignments' => 'fa-file-circle-xmark',
        'quizzes' => 'fa-circle-question',
        'grades' => 'fa-chart-line',
        'progress' => 'fa-person-walking',
    ];

    /**
     * Template context for one student.
     *
     * @param \stdClass $row From service::get_rows().
     * @param \renderer_base $output
     * @param int $courseid
     * @return array
     */
    public static function export(\stdClass $row, \renderer_base $output, int $courseid): array {
        $reasons = json_decode($row->reasons ?? '[]', true) ?: [];
        $activity = json_decode($row->activity ?? '[]', true) ?: [];
        $signals = json_decode($row->signals ?? '{}', true) ?: [];
        $userpic = new \user_picture($row);
        $userpic->size = 35;
        $userpic->courseid = $courseid;

        $chips = [];
        foreach ($reasons as $reason) {
            $chips[] = [
                'text' => scorer::reason_text($reason),
                'icon' => self::ICONS[$reason['signal']] ?? 'fa-circle-exclamation',
                'signal' => $reason['signal'],
            ];
        }
        $lastaccess = (int) ($signals['lastaccess'] ?? 0);
        return [
            'userid' => (int) $row->userid,
            'fullname' => fullname($row),
            'firstname' => $row->firstname,
            'email' => $row->email ?? '',
            'userpicture' => $output->render($userpic),
            'profileurl' => (new \moodle_url('/user/view.php', ['id' => $row->userid, 'course' => $courseid]))->out(false),
            'score' => (int) $row->score,
            'level' => $row->level,
            'levelname' => get_string('level_' . $row->level, 'block_earlywarning'),
            'ishigh' => $row->level === scorer::LEVEL_HIGH,
            'ismedium' => $row->level === scorer::LEVEL_MEDIUM,
            'islow' => $row->level === scorer::LEVEL_LOW,
            'reasons' => $chips,
            'hasreasons' => !empty($chips),
            'topreason' => $chips[0] ?? null,
            'sparkline' => self::sparkline($activity, $row->level),
            'activitytotal' => array_sum($activity),
            'lastaccess' => $lastaccess ? userdate($lastaccess, get_string('strftimedatefullshort')) : get_string('never'),
            'lastaccessago' => $lastaccess ? self::days_ago($lastaccess) : '',
            'lastcontact' => !empty($row->lastcontact) ? userdate($row->lastcontact, get_string('strftimedatefullshort')) : '',
        ];
    }

    /**
     * "today", "yesterday" or "12 days ago".
     *
     * @param int $time
     * @return string
     */
    private static function days_ago(int $time): string {
        $days = intdiv(max(0, time() - $time), DAYSECS);
        return match (true) {
            $days === 0 => get_string('today'),
            $days === 1 => get_string('yesterday', 'block_earlywarning'),
            default => get_string('daysago', 'block_earlywarning', $days),
        };
    }

    /**
     * Inline SVG sparkline of weekly activity. Built server-side so it needs no chart library.
     *
     * @param int[] $counts Oldest week first.
     * @param string $level Used for the stroke colour class.
     * @return string SVG markup (numbers only, no user input).
     */
    public static function sparkline(array $counts, string $level): string {
        $counts = array_map('intval', array_values($counts));
        $n = count($counts);
        if ($n < 2) {
            return '';
        }
        $w = 96;
        $h = 26;
        $pad = 3;
        $max = max(1, max($counts));
        $points = [];
        foreach ($counts as $i => $c) {
            $x = $pad + $i * (($w - 2 * $pad) / ($n - 1));
            $y = $h - $pad - ($c / $max) * ($h - 2 * $pad);
            $points[] = round($x, 1) . ',' . round($y, 1);
        }
        $line = implode(' ', $points);
        $area = $pad . ',' . ($h - $pad) . ' ' . $line . ' ' . ($w - $pad) . ',' . ($h - $pad);
        [$lx, $ly] = explode(',', end($points));
        $level = preg_replace('/[^a-z]/', '', $level);
        $label = s(get_string('sparkline_label', 'block_earlywarning', implode(', ', $counts)));
        return '<svg class="block_earlywarning-spark block_earlywarning-spark-' . $level . '"'
            . ' viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w
            . '" height="' . $h . '" role="img" aria-label="' . $label . '"><title>' . $label . '</title>'
            . '<polygon class="area" points="' . $area . '"/>'
            . '<polyline class="line" points="' . $line . '"/>'
            . '<circle class="dot" cx="' . $lx . '" cy="' . $ly . '" r="2.5"/></svg>';
    }
}
