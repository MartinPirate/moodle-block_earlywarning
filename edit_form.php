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
 * Per-course settings: signal weights and level thresholds.
 *
 * @package    block_atrisk
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_atrisk_edit_form extends block_edit_form {

    /**
     * Fields.
     *
     * @param MoodleQuickForm $mform
     */
    protected function specific_definition($mform) {
        $defaults = \block_atrisk\local\scorer::defaults();

        $mform->addElement('header', 'atrisk_weights', get_string('config_weights', 'block_atrisk'));
        $mform->addElement('html', '<div class="alert alert-info block_atrisk-formhelp">'
            . get_string('config_weights_desc', 'block_atrisk') . '</div>');
        foreach (['inactivity', 'assignments', 'quizzes', 'grades', 'progress'] as $signal) {
            $this->add_number($mform, 'w_' . $signal, get_string('signal_' . $signal, 'block_atrisk'), $defaults['w_' . $signal], 0, 100);
        }

        $mform->addElement('header', 'atrisk_thresholds', get_string('config_thresholds', 'block_atrisk'));
        $this->add_number($mform, 'threshold_high', get_string('config_threshold_high', 'block_atrisk'), $defaults['threshold_high'], 1, 100);
        $this->add_number($mform, 'threshold_medium', get_string('config_threshold_medium', 'block_atrisk'), $defaults['threshold_medium'], 1, 100);

        $mform->addElement('header', 'atrisk_tuning', get_string('config_tuning', 'block_atrisk'));
        foreach (['inactivity_grace', 'inactivity_critical', 'assignments_cap', 'quizzes_cap', 'grades_gap_cap', 'progress_gap_cap'] as $key) {
            $this->add_number($mform, $key, get_string('config_' . $key, 'block_atrisk'), $defaults[$key], 0, 365);
            $mform->addHelpButton('config_' . $key, 'config_' . $key, 'block_atrisk');
        }
        $mform->setExpanded('atrisk_thresholds', true);
        $mform->setExpanded('atrisk_tuning', false);
    }

    /**
     * Add a bounded integer field.
     *
     * @param MoodleQuickForm $mform
     * @param string $key
     * @param string $label
     * @param float $default
     * @param int $min
     * @param int $max
     */
    private function add_number($mform, string $key, string $label, float $default, int $min, int $max): void {
        $name = 'config_' . $key;
        $mform->addElement('text', $name, $label, ['size' => 4, 'inputmode' => 'numeric']);
        $mform->setType($name, PARAM_INT);
        $mform->setDefault($name, (int) $default);
        $mform->addRule($name, get_string('config_range', 'block_atrisk', (object) ['min' => $min, 'max' => $max]),
            'regex', '/^\d{1,3}$/', 'client');
    }

    /**
     * Server-side bounds and ordering checks.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach (['w_inactivity', 'w_assignments', 'w_quizzes', 'w_grades', 'w_progress', 'threshold_high', 'threshold_medium'] as $key) {
            $v = (int) ($data['config_' . $key] ?? 0);
            if ($v < 0 || $v > 100) {
                $errors['config_' . $key] = get_string('config_range', 'block_atrisk', (object) ['min' => 0, 'max' => 100]);
            }
        }
        if ((int) $data['config_threshold_medium'] >= (int) $data['config_threshold_high']) {
            $errors['config_threshold_medium'] = get_string('config_threshold_order', 'block_atrisk');
        }
        $total = 0;
        foreach (['w_inactivity', 'w_assignments', 'w_quizzes', 'w_grades', 'w_progress'] as $key) {
            $total += (int) ($data['config_' . $key] ?? 0);
        }
        if ($total <= 0) {
            $errors['config_w_inactivity'] = get_string('config_weights_zero', 'block_atrisk');
        }
        if ((int) $data['config_inactivity_critical'] <= (int) $data['config_inactivity_grace']) {
            $errors['config_inactivity_critical'] = get_string('config_inactivity_order', 'block_atrisk');
        }
        return $errors;
    }
}
