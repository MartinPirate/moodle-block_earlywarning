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
 * Early-warning block: shows teachers which students are drifting away from the course.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_earlywarning extends block_base {
    /**
     * Init.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_earlywarning');
    }

    /**
     * Course pages only; the score is meaningless anywhere else.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['course-view' => true, 'site' => false, 'my' => false, 'mod' => false];
    }

    /**
     * One block per course.
     *
     * @return bool
     */
    public function instance_allow_multiple() {
        return false;
    }

    /**
     * Has per-instance (per-course) settings.
     *
     * @return bool
     */
    public function instance_allow_config() {
        return true;
    }

    /**
     * No site-wide settings page.
     *
     * @return bool
     */
    public function has_config() {
        return false;
    }

    /**
     * Content: level counts, the top students to look at and a link to the dashboard.
     * Students and anyone without block/earlywarning:view get nothing, which hides the block.
     *
     * @return stdClass
     */
    public function get_content() {
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object) ['text' => '', 'footer' => ''];
        $context = context_course::instance($this->page->course->id);
        if (!has_capability('block/earlywarning:view', $context)) {
            return $this->content;
        }
        $renderable = new \block_earlywarning\output\block_summary((int) $this->page->course->id);
        $this->content->text = $this->page->get_renderer('block_earlywarning')->render($renderable);
        return $this->content;
    }

    /**
     * Wipe cached data when the block is removed from a course.
     *
     * @return bool
     */
    public function instance_delete() {
        global $DB;
        $DB->delete_records('block_earlywarning_scores', ['courseid' => $this->page->course->id]);
        return true;
    }
}
