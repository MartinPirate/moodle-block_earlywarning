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
 * Turns raw engagement signals into a 0-100 risk score, a level and a list of reasons.
 *
 * This class is pure: no database, no globals. Everything it needs comes in through
 * the signals array and the config, so it can be unit tested in isolation.
 *
 * Each signal is first normalised to a 0..1 "severity", then the score is the
 * weighted mean of those severities scaled to 100. A weight of 0 switches a signal off.
 *
 * @package    block_earlywarning
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scorer {
    /** @var string Risk level: act now. */
    public const LEVEL_HIGH = 'high';
    /** @var string Risk level: keep an eye on. */
    public const LEVEL_MEDIUM = 'medium';
    /** @var string Risk level: on track. */
    public const LEVEL_LOW = 'low';

    /** @var string[] The signals, in display order. */
    public const SIGNALS = ['inactivity', 'assignments', 'quizzes', 'grades', 'progress'];

    /** @var float Below this severity a signal still counts towards the score but gets no reason chip. */
    public const REASON_MIN_SEVERITY = 0.15;

    /** @var array Resolved configuration. */
    private array $config;

    /**
     * Constructor.
     *
     * @param array|\stdClass|null $config Block instance config; missing keys fall back to defaults.
     */
    public function __construct(array|\stdClass|null $config = null) {
        $this->config = self::resolve_config($config);
    }

    /**
     * The defaults a fresh block instance uses.
     *
     * @return array
     */
    public static function defaults(): array {
        return [
            'w_inactivity' => 30,
            'w_assignments' => 25,
            'w_quizzes' => 15,
            'w_grades' => 15,
            'w_progress' => 15,
            // Days without a course visit before inactivity starts to count, and when it is maxed out.
            'inactivity_grace' => 3,
            'inactivity_critical' => 21,
            // Number of missed items that counts as "fully missed".
            'assignments_cap' => 3,
            'quizzes_cap' => 2,
            // Percentage points below the class average that counts as fully failing.
            'grades_gap_cap' => 25,
            // Percentage points behind expected completion that counts as fully behind.
            'progress_gap_cap' => 40,
            // Level thresholds on the 0-100 score.
            'threshold_high' => 60,
            'threshold_medium' => 30,
        ];
    }

    /**
     * Merge a block config over the defaults and clamp every value to a sane range.
     *
     * @param array|\stdClass|null $config
     * @return array
     */
    public static function resolve_config(array|\stdClass|null $config): array {
        $config = (array) ($config ?? []);
        $out = [];
        foreach (self::defaults() as $key => $default) {
            $value = $config[$key] ?? $default;
            $value = is_numeric($value) ? (float) $value : (float) $default;
            $out[$key] = max(0.0, min($value, str_starts_with($key, 'w_') || str_starts_with($key, 'threshold_') ? 100.0 : 365.0));
        }
        // Keep the bands ordered and the inactivity window non-empty.
        if ($out['threshold_medium'] > $out['threshold_high']) {
            $out['threshold_medium'] = $out['threshold_high'];
        }
        if ($out['inactivity_critical'] <= $out['inactivity_grace']) {
            $out['inactivity_critical'] = $out['inactivity_grace'] + 1;
        }
        foreach (['assignments_cap', 'quizzes_cap', 'grades_gap_cap', 'progress_gap_cap'] as $cap) {
            $out[$cap] = max(1.0, $out[$cap]);
        }
        return $out;
    }

    /**
     * The resolved config.
     *
     * @return array
     */
    public function get_config(): array {
        return $this->config;
    }

    /**
     * Severity (0..1) of each signal.
     *
     * Signals with no data (for example no grades yet) return null and are left out
     * of the weighted mean rather than counted as zero, so a course without quizzes
     * does not dilute everybody's score.
     *
     * @param array $signals See {@see signals::for_course()} for the keys.
     * @return array<string, float|null>
     */
    public function severities(array $signals): array {
        $c = $this->config;

        // Inactivity. Never having visited counts from the day the student was enrolled.
        $days = $signals['daysinactive'] ?? null;
        if ($days === null && isset($signals['daysenrolled'])) {
            $days = (int) $signals['daysenrolled'];
        }
        $inactivity = $days === null ? null
            : self::clamp(($days - $c['inactivity_grace']) / ($c['inactivity_critical'] - $c['inactivity_grace']));

        $assignments = array_key_exists('missedassign', $signals) && $signals['missedassign'] !== null
            ? self::clamp($signals['missedassign'] / $c['assignments_cap']) : null;
        $quizzes = array_key_exists('missedquiz', $signals) && $signals['missedquiz'] !== null
            ? self::clamp($signals['missedquiz'] / $c['quizzes_cap']) : null;

        $grades = null;
        if (isset($signals['grade'], $signals['courseavg'])) {
            $grades = self::clamp(($signals['courseavg'] - $signals['grade']) / $c['grades_gap_cap']);
        }

        $progress = null;
        if (isset($signals['progress'], $signals['expected'])) {
            $progress = self::clamp(($signals['expected'] - $signals['progress']) / $c['progress_gap_cap']);
        }

        return [
            'inactivity' => $inactivity,
            'assignments' => $assignments,
            'quizzes' => $quizzes,
            'grades' => $grades,
            'progress' => $progress,
        ];
    }

    /**
     * Score one student.
     *
     * @param array $signals
     * @return array{score:int, level:string, reasons:array, severities:array}
     */
    public function score(array $signals): array {
        $severities = $this->severities($signals);
        $total = 0.0;
        $weights = 0.0;
        $contrib = [];
        foreach ($severities as $name => $severity) {
            $weight = $this->config['w_' . $name];
            if ($severity === null || $weight <= 0) {
                continue;
            }
            $weights += $weight;
            $total += $weight * $severity;
            $contrib[$name] = $weight * $severity;
        }
        $score = $weights > 0 ? (int) round(100 * $total / $weights) : 0;
        return [
            'score' => $score,
            'level' => $this->level($score),
            'reasons' => $this->reasons($signals, $severities, $contrib),
            'severities' => $severities,
        ];
    }

    /**
     * Map a score to a level.
     *
     * @param int $score 0-100
     * @return string One of the LEVEL_ constants.
     */
    public function level(int $score): string {
        if ($score >= $this->config['threshold_high']) {
            return self::LEVEL_HIGH;
        }
        if ($score >= $this->config['threshold_medium']) {
            return self::LEVEL_MEDIUM;
        }
        return self::LEVEL_LOW;
    }

    /**
     * Build the machine-readable reasons for the signals that actually fired,
     * biggest contributor first.
     *
     * @param array $signals
     * @param array $severities
     * @param array $contrib weight * severity per signal
     * @return array<int, array{code:string, signal:string, a:array}>
     */
    private function reasons(array $signals, array $severities, array $contrib): array {
        $reasons = [];
        foreach ($contrib as $name => $value) {
            // Trivial gaps ("49% done, 50% expected") are noise to a teacher; leave them off the list.
            if ($value <= 0 || $severities[$name] < self::REASON_MIN_SEVERITY) {
                continue;
            }
            switch ($name) {
                case 'inactivity':
                    if (($signals['daysinactive'] ?? null) === null) {
                        $reasons[] = ['code' => 'neveraccessed', 'signal' => $name,
                            'a' => ['days' => (int) ($signals['daysenrolled'] ?? 0)]];
                    } else {
                        $reasons[] = ['code' => 'inactive', 'signal' => $name,
                            'a' => ['days' => (int) $signals['daysinactive']]];
                    }
                    break;
                case 'assignments':
                    $n = (int) $signals['missedassign'];
                    $reasons[] = ['code' => $n === 1 ? 'missedassign1' : 'missedassign', 'signal' => $name,
                        'a' => ['count' => $n]];
                    break;
                case 'quizzes':
                    $n = (int) $signals['missedquiz'];
                    $reasons[] = ['code' => $n === 1 ? 'missedquiz1' : 'missedquiz', 'signal' => $name,
                        'a' => ['count' => $n]];
                    break;
                case 'grades':
                    $reasons[] = ['code' => 'lowgrade', 'signal' => $name, 'a' => [
                        'grade' => (int) round($signals['grade']),
                        'avg' => (int) round($signals['courseavg']),
                    ]];
                    break;
                case 'progress':
                    $reasons[] = ['code' => 'behindpace', 'signal' => $name, 'a' => [
                        'progress' => (int) round($signals['progress']),
                        'expected' => (int) round($signals['expected']),
                    ]];
                    break;
            }
            $reasons[array_key_last($reasons)]['weight'] = $value;
        }
        usort($reasons, fn($x, $y) => $y['weight'] <=> $x['weight']);
        return array_map(function ($r) {
            unset($r['weight']);
            return $r;
        }, $reasons);
    }

    /**
     * Human text for one reason, e.g. "No login for 12 days".
     *
     * @param array $reason One entry from score()['reasons'].
     * @return string
     */
    public static function reason_text(array $reason): string {
        return get_string('reason_' . $reason['code'], 'block_earlywarning', (object) ($reason['a'] ?? []));
    }

    /**
     * Clamp to 0..1.
     *
     * @param float $value
     * @return float
     */
    private static function clamp(float $value): float {
        return max(0.0, min(1.0, $value));
    }
}
