# At-risk students (block_atrisk)

An early-warning dashboard for Moodle teachers. Every night it scores each student in a course from 0 to 100 using signals Moodle already records. It shows teachers **who** is drifting away, **why** ("No login for 12 days", "2 missed assignments"), and gives them one-click ways to act: send a nudge, log a phone call, export the list.

![Dashboard](screenshots/02-dashboard.png)

## Why

For an online university, drop-out is the biggest cost there is. Each student who quietly stops logging in means lost tuition and a lost graduate. It also usually means a student who could have been kept with one well-timed message. The warning signs show up weeks before the withdrawal form: visits thin out, a deadline slips, then another one, and grades fall behind the class. Moodle has all of this data, but it is spread across logs, the gradebook, assignments, quizzes and completion. A teacher with 200 students will not piece it together by hand.

This block puts that data in one sorted list and gives the reason for every flag. The teacher can then act in under a minute, and every contact is logged so the next person can see what has already been tried.

## Features

- **Course block**: counts of high / medium / on-track students and the top five to look at, each with their main reason. Teachers only. Students never see the block.
- **Dashboard** (`/blocks/atrisk/dashboard.php?courseid=N`):
  - A sorted table with risk badges, a score bar, reason chips, an 8-week activity sparkline (inline SVG, no chart library), last course access and when the student was last contacted.
  - Level filters, the scoring model shown with its weights, and the class distribution.
  - **Send nudge**: a modal with an editable message, sent as the teacher through the Moodle message API (provider `block_atrisk/nudge`). Nothing is sent until the teacher presses *Send message*. The modal uses the core modal, not the browser's native `confirm()`.
  - **Mark as contacted**: a modal with a free-text note ("Phoned, laptop broke, catching up Friday").
  - **CSV export** of the current filter, through Moodle's dataformat API.
  - **Recompute** on demand (protected by sesskey).
- **Per-course settings** in the block config: the weight of each signal, the high and medium thresholds, and fine tuning (grace period, caps). All values are validated and clamped.
- **Scheduled tasks**: `compute_scores` runs nightly and fills the cache table. `weekly_digest` runs on Monday morning and messages each teacher a summary through the `block_atrisk/digest` provider.
- **Capabilities**: `block/atrisk:view`, `:contact`, `:receivedigest` and `:addinstance`. The scored students are the active enrolments that appear in completion reports (the student archetype), so teachers are never scored.
- **Privacy API**: the provider covers scores and contact notes, with export and deletion per user and per context. Notes are linked to both the student and the teacher who wrote them.

## How the score works

Each signal is turned into a severity between 0 and 1:

| Signal | Source | Severity |
|---|---|---|
| Days since last course visit | `user_lastaccess` (falls back to days since enrolment if the student never visited) | 0 inside the 3-day grace period, rising linearly to 1 at 21 days |
| Missed assignments | `assign` past `duedate` with no `submitted` attempt; an extension that has not run out yet does not count as missed | missed ÷ 3, capped at 1 |
| Missed quizzes | `quiz` past `timeclose` with no finished attempt | missed ÷ 2, capped at 1 |
| Low grades | course total as a % compared with the class average (only when at least 3 students are graded) | points below average ÷ 25, capped at 1 |
| Behind pace | activities completed ÷ tracked activities, compared with the share of the course (start to end date) that has passed | points behind ÷ 40, capped at 1 |

```
score = 100 × Σ(weightᵢ × severityᵢ) / Σ(weightᵢ)      over signals that have data
```

- Default weights are 30 / 25 / 15 / 15 / 15. They are relative to each other, and a weight of 0 turns a signal off.
- A signal **with no data** (no quiz has closed yet, no grades, no end date) is left out of the average rather than counted as 0. A course without quizzes therefore does not dilute everyone's score.
- Default levels: **high** from 60, **medium** from 30, **on track** below 30.
- Reasons are listed biggest contributor first. Gaps below a severity of 0.15 still count towards the score but get no chip, so teachers are not shown noise like "49% done, 50% expected".

The scoring code (`classes/local/scorer.php`) is pure: no database access and no globals. Signal collection (`classes/local/signals.php`) runs one set-based query per signal per course, never one per student.

## Install

Requires Moodle 5.0 or later.

```bash
git clone <this repo> /path/to/moodle/blocks/atrisk
php admin/cli/upgrade.php --non-interactive
```

Turn editing on in a course, add the **At-risk students** block, and press *Compute now* (or wait for the nightly task).

For a symlinked development checkout, `dashboard.php` and the CLI script fall back to the requesting script's path to find `config.php`.

### Demo data

```bash
php blocks/atrisk/cli/seed_demo.php --courseid=2
```

This adds five assignments, two quizzes and five readings (tagged with idnumber `atrisk-demo-*`) to the course. It then gives each enrolled student one of four engagement profiles (engaged, coasting, slipping, ghost) and generates matching log events, course visits, submissions, quiz attempts, grades and completion. It sets the course start and end dates only if they are empty, adds the block, and computes the scores. The output is deterministic, and running it again replaces the generated data instead of duplicating it. Do not run it on a production site.

## Screenshots

| | |
|---|---|
| Block on the course page | ![Block](screenshots/01-block-course-page.png) |
| Dashboard with reasons | ![Dashboard](screenshots/02-dashboard.png) |
| Nudge modal (editable, sent as the teacher) | ![Nudge](screenshots/03-nudge-modal.png) |
| Mark as contacted | ![Contacted](screenshots/05-mark-contacted.png) |
| Per-course settings | ![Settings](screenshots/04-settings.png) |

## Tests

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite block_atrisk_testsuite
```

46 tests in five files:

- `tests/scorer_test.php`: each signal on its own, how weights combine (and that they are relative), signals with no data being left out, all-zero weights, the threshold → level mapping (including boundaries and custom thresholds), config clamping, reason texts, their order and singular forms, and the trivial-gap filter.
- `tests/task_test.php`: the task fills the table (teachers are not scored, levels and reasons are correct, a second run updates in place), students who leave the course are removed, courses without the block are skipped, per-course config is used, the weekly activity buckets come out right, and the digest goes only to teachers and only when someone is flagged.
- `tests/access_test.php`: a teacher of course A cannot nudge or log contact in course B, and cannot target a course B student through course A. Students cannot use the actions and do not see the block.
- `tests/nudge_test.php`: a nudge sends one message from the teacher to the student through the `nudge` provider and logs the contact; empty messages are refused; contact notes are stored.
- `tests/privacy/provider_test.php`: metadata, contexts for students and teachers, users in context, export, and deletion per user, per user list and per context.

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).

© 2026 Martin Kiragu
