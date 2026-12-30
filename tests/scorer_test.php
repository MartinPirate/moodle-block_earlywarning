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

namespace block_earlywarning;

use block_earlywarning\local\scorer;

/**
 * Unit tests for the pure scoring function.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\block_earlywarning\local\scorer::class)]
final class scorer_test extends \basic_testcase {
    /**
     * Config with only one signal switched on.
     *
     * @param string $signal
     * @param array $extra
     * @return array
     */
    private function only(string $signal, array $extra = []): array {
        $config = [];
        foreach (scorer::SIGNALS as $s) {
            $config['w_' . $s] = $s === $signal ? 10 : 0;
        }
        return $extra + $config;
    }

    /**
     * Signals of a student doing everything right.
     *
     * @return array
     */
    private function healthy(): array {
        return [
            'daysinactive' => 1, 'daysenrolled' => 60,
            'missedassign' => 0, 'missedquiz' => 0,
            'grade' => 80.0, 'courseavg' => 70.0,
            'progress' => 60.0, 'expected' => 50.0,
        ];
    }

    public function test_healthy_student_scores_zero_with_no_reasons(): void {
        $result = (new scorer())->score($this->healthy());
        $this->assertSame(0, $result['score']);
        $this->assertSame(scorer::LEVEL_LOW, $result['level']);
        $this->assertSame([], $result['reasons']);
    }

    /**
     * Inactivity: linear between grace (3) and critical (21) days.
     * @param int $days
     * @param int $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('inactivity_provider')]
    public function test_inactivity_signal(int $days, int $expected): void {
        $signals = ['daysinactive' => $days] + $this->healthy();
        $this->assertSame($expected, (new scorer($this->only('inactivity')))->score($signals)['score']);
    }

    /**
     * Data for test_inactivity_signal.
     *
     * @return array
     */
    public static function inactivity_provider(): array {
        return [
            'inside grace' => [3, 0],
            'half way' => [12, 50],
            'at critical' => [21, 100],
            'way past critical is capped' => [90, 100],
        ];
    }

    public function test_never_accessed_counts_days_since_enrolment(): void {
        $signals = ['daysinactive' => null, 'daysenrolled' => 30] + $this->healthy();
        $result = (new scorer($this->only('inactivity')))->score($signals);
        $this->assertSame(100, $result['score']);
        $this->assertSame('neveraccessed', $result['reasons'][0]['code']);
    }

    public function test_missed_assignments_signal(): void {
        $scorer = new scorer($this->only('assignments'));
        $this->assertSame(33, $scorer->score(['missedassign' => 1] + $this->healthy())['score']);
        $this->assertSame(67, $scorer->score(['missedassign' => 2] + $this->healthy())['score']);
        $this->assertSame(100, $scorer->score(['missedassign' => 5] + $this->healthy())['score']);
    }

    public function test_missed_quizzes_signal(): void {
        $scorer = new scorer($this->only('quizzes'));
        $this->assertSame(50, $scorer->score(['missedquiz' => 1] + $this->healthy())['score']);
        $this->assertSame(100, $scorer->score(['missedquiz' => 2] + $this->healthy())['score']);
    }

    public function test_low_grade_signal_is_relative_to_class_average(): void {
        $scorer = new scorer($this->only('grades'));
        // 25 points below average = full weight; 12.5 below = half.
        $this->assertSame(100, $scorer->score(['grade' => 45.0, 'courseavg' => 70.0] + $this->healthy())['score']);
        $this->assertSame(50, $scorer->score(['grade' => 57.5, 'courseavg' => 70.0] + $this->healthy())['score']);
        // Above average never adds risk.
        $this->assertSame(0, $scorer->score(['grade' => 95.0, 'courseavg' => 70.0] + $this->healthy())['score']);
    }

    public function test_progress_signal_against_expected_pace(): void {
        $scorer = new scorer($this->only('progress'));
        $this->assertSame(50, $scorer->score(['progress' => 30.0, 'expected' => 50.0] + $this->healthy())['score']);
        $this->assertSame(100, $scorer->score(['progress' => 0.0, 'expected' => 80.0] + $this->healthy())['score']);
        $this->assertSame(0, $scorer->score(['progress' => 70.0, 'expected' => 50.0] + $this->healthy())['score']);
    }

    public function test_weights_combine_as_weighted_mean(): void {
        // Inactivity maxed (weight 30), assignments half (weight 10, 1.5 of 3 missed is impossible so use cap 2).
        $config = ['w_inactivity' => 30, 'w_assignments' => 10, 'w_quizzes' => 0, 'w_grades' => 0, 'w_progress' => 0,
            'assignments_cap' => 2];
        $signals = ['daysinactive' => 30, 'missedassign' => 1] + $this->healthy();
        // Expected: (30 * 1 + 10 * 0.5) / 40 = 0.875.
        $this->assertSame(88, (new scorer($config))->score($signals)['score']);

        // Doubling every weight changes nothing: weights are relative.
        $double = array_map(fn($v) => $v * 2, $config);
        $double['assignments_cap'] = 2;
        $this->assertSame(88, (new scorer($double))->score($signals)['score']);
    }

    public function test_signal_without_data_is_left_out_not_counted_as_zero(): void {
        $config = ['w_inactivity' => 50, 'w_assignments' => 0, 'w_quizzes' => 50, 'w_grades' => 0, 'w_progress' => 0];
        // No quiz has closed yet (null) so the score is inactivity alone.
        $signals = ['daysinactive' => 21, 'missedquiz' => null] + $this->healthy();
        $this->assertSame(100, (new scorer($config))->score($signals)['score']);
    }

    public function test_all_weights_zero_gives_zero(): void {
        $config = ['w_inactivity' => 0, 'w_assignments' => 0, 'w_quizzes' => 0, 'w_grades' => 0, 'w_progress' => 0];
        $signals = ['daysinactive' => 50, 'missedassign' => 3] + $this->healthy();
        $this->assertSame(0, (new scorer($config))->score($signals)['score']);
    }

    /**
     * Threshold to level mapping, with the defaults (60 / 30).
     * @param int $score
     * @param string $level
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('level_provider')]
    public function test_level_mapping(int $score, string $level): void {
        $this->assertSame($level, (new scorer())->level($score));
    }

    /**
     * Data for test_level_mapping.
     *
     * @return array
     */
    public static function level_provider(): array {
        return [
            [0, scorer::LEVEL_LOW],
            [29, scorer::LEVEL_LOW],
            [30, scorer::LEVEL_MEDIUM],
            [59, scorer::LEVEL_MEDIUM],
            [60, scorer::LEVEL_HIGH],
            [100, scorer::LEVEL_HIGH],
        ];
    }

    public function test_custom_thresholds(): void {
        $scorer = new scorer(['threshold_high' => 80, 'threshold_medium' => 50]);
        $this->assertSame(scorer::LEVEL_MEDIUM, $scorer->level(79));
        $this->assertSame(scorer::LEVEL_HIGH, $scorer->level(80));
        $this->assertSame(scorer::LEVEL_LOW, $scorer->level(49));
    }

    public function test_config_is_clamped_and_ordered(): void {
        $config = (new scorer(['w_inactivity' => 500, 'w_grades' => -5, 'threshold_high' => 40,
            'threshold_medium' => 70, 'inactivity_grace' => 10, 'inactivity_critical' => 5, 'quizzes_cap' => 'abc']))->get_config();
        $this->assertEquals(100, $config['w_inactivity']);
        $this->assertEquals(0, $config['w_grades']);
        $this->assertEquals(40, $config['threshold_medium'], 'medium may not exceed high');
        $this->assertEquals(11, $config['inactivity_critical'], 'critical must be after grace');
        $this->assertEquals(2, $config['quizzes_cap'], 'non-numeric falls back to default');
    }

    public function test_reasons_text_and_order(): void {
        $signals = [
            'daysinactive' => 12, 'daysenrolled' => 60,
            'missedassign' => 2, 'missedquiz' => 1,
            'grade' => 48.4, 'courseavg' => 71.6,
            'progress' => 20.0, 'expected' => 55.0,
        ];
        $result = (new scorer())->score($signals);
        $texts = array_map([scorer::class, 'reason_text'], $result['reasons']);

        $this->assertContains('No login for 12 days', $texts);
        $this->assertContains('2 missed assignments', $texts);
        $this->assertContains('1 missed quiz', $texts);
        $this->assertContains('Grade 48% vs class 72%', $texts);
        $this->assertContains('20% done, 55% expected', $texts);
        // Biggest contributor first: assignments 25 * 0.67 = 16.7 beats inactivity 30 * 0.5 = 15.
        $this->assertSame('assignments', $result['reasons'][0]['signal']);
        $this->assertSame(scorer::LEVEL_HIGH, $result['level']);
    }

    public function test_singular_reason_strings(): void {
        $result = (new scorer())->score(['missedassign' => 1, 'missedquiz' => 1] + $this->healthy());
        $texts = array_map([scorer::class, 'reason_text'], $result['reasons']);
        $this->assertContains('1 missed assignment', $texts);
        $this->assertContains('1 missed quiz', $texts);
    }

    public function test_trivial_gaps_score_but_give_no_reason(): void {
        // 2 points below average = 0.08 severity: counts, but is not worth a chip.
        $result = (new scorer($this->only('grades')))->score(['grade' => 68.0, 'courseavg' => 70.0] + $this->healthy());
        $this->assertSame(8, $result['score']);
        $this->assertSame([], $result['reasons']);
    }

    public function test_zero_weight_signal_gives_no_reason(): void {
        $config = ['w_inactivity' => 0];
        $result = (new scorer($config))->score(['daysinactive' => 40] + $this->healthy());
        $this->assertSame([], $result['reasons']);
    }
}
