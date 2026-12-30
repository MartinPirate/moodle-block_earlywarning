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
use block_earlywarning\local\service;

/**
 * What the block shows on the course page.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_summary implements \renderable, \templatable {
    /** @var int Students listed in the block. */
    private const TOP = 5;

    /**
     * Constructor.
     *
     * @param int $courseid
     */
    public function __construct(
        /** @var int Course id. */
        private int $courseid,
    ) {
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $counts = service::level_counts($this->courseid);
        $total = array_sum($counts);
        $top = [];
        foreach (service::get_rows($this->courseid) as $row) {
            if ($row->level === scorer::LEVEL_LOW || count($top) >= self::TOP) {
                break;
            }
            $top[] = row_presenter::export($row, $output, $this->courseid);
        }
        $computed = service::last_computed($this->courseid);
        $context = \context_course::instance($this->courseid);
        return [
            'courseid' => $this->courseid,
            'hasdata' => $total > 0,
            'high' => $counts[scorer::LEVEL_HIGH],
            'medium' => $counts[scorer::LEVEL_MEDIUM],
            'low' => $counts[scorer::LEVEL_LOW],
            'total' => $total,
            'top' => $top,
            'hastop' => !empty($top),
            'dashboardurl' => (new \moodle_url('/blocks/earlywarning/dashboard.php', ['courseid' => $this->courseid]))->out(false),
            'recomputeurl' => (new \moodle_url(
                '/blocks/earlywarning/dashboard.php',
                ['courseid' => $this->courseid, 'recompute' => 1, 'sesskey' => sesskey()]
            ))->out(false),
            'cancontact' => has_capability('block/earlywarning:contact', $context),
            'computed' => $computed ? userdate($computed, get_string('strftimedatetimeshort')) : '',
        ];
    }
}
