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

use block_earlywarning\local\nudge;
use block_earlywarning\local\scorer;
use block_earlywarning\local\service;

/**
 * The full teacher dashboard.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param string|null $level Filter.
     * @param bool $cancontact
     */
    public function __construct(
        /** @var \stdClass Course record. */
        private \stdClass $course,
        /** @var string|null Risk level filter. */
        private ?string $level,
        /** @var bool Whether the viewer may contact students. */
        private bool $cancontact,
    ) {
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $USER;
        $courseid = (int) $this->course->id;
        $counts = service::level_counts($courseid);
        $rows = [];
        foreach (service::get_rows($courseid, $this->level) as $row) {
            $data = row_presenter::export($row, $output, $courseid);
            $data['nudgetext'] = nudge::default_text($this->course, $row, $USER);
            $rows[] = $data;
        }
        $base = new \moodle_url('/blocks/earlywarning/dashboard.php', ['courseid' => $courseid]);
        $filters = [];
        foreach ([null, scorer::LEVEL_HIGH, scorer::LEVEL_MEDIUM, scorer::LEVEL_LOW] as $lvl) {
            $url = new \moodle_url($base, $lvl ? ['level' => $lvl] : []);
            $filters[] = [
                'url' => $url->out(false),
                'label' => $lvl ? get_string('level_' . $lvl, 'block_earlywarning') : get_string('all'),
                'count' => $lvl ? $counts[$lvl] : array_sum($counts),
                'active' => $this->level === $lvl,
                'level' => $lvl ?? 'all',
            ];
        }
        $total = array_sum($counts);
        $computed = service::last_computed($courseid);
        $config = (new scorer(service::course_config($courseid)))->get_config();
        $weights = [];
        $maxweight = max(1, ...array_map(fn($s) => (int) $config['w_' . $s], scorer::SIGNALS));
        foreach (scorer::SIGNALS as $signal) {
            $weight = (int) $config['w_' . $signal];
            $weights[] = ['name' => get_string('signal_' . $signal, 'block_earlywarning'), 'weight' => $weight,
                'barpct' => (int) round(100 * $weight / $maxweight)];
        }
        return [
            'courseid' => $courseid,
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'hasdata' => $total > 0,
            'total' => $total,
            'high' => $counts[scorer::LEVEL_HIGH],
            'medium' => $counts[scorer::LEVEL_MEDIUM],
            'low' => $counts[scorer::LEVEL_LOW],
            'highpct' => $total ? round(100 * $counts[scorer::LEVEL_HIGH] / $total) : 0,
            'mediumpct' => $total ? round(100 * $counts[scorer::LEVEL_MEDIUM] / $total) : 0,
            'lowpct' => $total ? round(100 * $counts[scorer::LEVEL_LOW] / $total) : 0,
            'filters' => $filters,
            'cancontact' => $this->cancontact,
            'computed' => $computed ? userdate($computed, get_string('strftimedatetimeshort')) : get_string('never'),
            'csvurl' => (new \moodle_url(
                $base,
                ['download' => 'csv'] + ($this->level ? ['level' => $this->level] : [])
            ))->out(false),
            'recomputeurl' => (new \moodle_url($base, ['recompute' => 1, 'sesskey' => sesskey()]))->out(false),
            'weights' => $weights,
            'thresholdhigh' => (int) $config['threshold_high'],
            'thresholdmedium' => (int) $config['threshold_medium'],
        ];
    }
}
