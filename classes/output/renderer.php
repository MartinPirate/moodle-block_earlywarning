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

/**
 * Renderer for block_earlywarning.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \plugin_renderer_base {
    /**
     * Block content.
     *
     * @param block_summary $summary
     * @return string
     */
    protected function render_block_summary(block_summary $summary): string {
        return $this->render_from_template('block_earlywarning/block', $summary->export_for_template($this));
    }

    /**
     * Dashboard.
     *
     * @param dashboard $dashboard
     * @return string
     */
    protected function render_dashboard(dashboard $dashboard): string {
        return $this->render_from_template('block_earlywarning/dashboard', $dashboard->export_for_template($this));
    }
}
