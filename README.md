# Early warning (block_earlywarning)

![CI](https://github.com/MartinPirate/moodle-block_earlywarning/actions/workflows/moodle-ci.yml/badge.svg)

Moodle 5.0 · PHP 8.2+ · Maturity Beta 0.1.1

![The at-risk students dashboard: level counts, the scoring model and a sorted table with reasons, activity sparklines and actions](screenshots/02-dashboard.png)

An early-warning block for Moodle teachers. Every night it scores each student in a course from 0 to 100 using data Moodle already records: course visits, missed assignments and quizzes, grades against the class average and completion pace. It shows teachers **who** is drifting away and **why** ("No login for 12 days", "2 missed assignments"). Teachers can then act in one click: send a nudge, log a phone call, or export the list.

## Contents

- [Why](#why)
- [Features](#features)
- [How it works](#how-it-works)
- [How the score works](#how-the-score-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage by role](#usage-by-role)
- [Privacy and data](#privacy-and-data)
- [Security notes](#security-notes)
- [Testing](#testing)
- [Demo data](#demo-data)
- [Status and roadmap](#status-and-roadmap)
- [Contributing and issues](#contributing-and-issues)
- [Licence](#licence)
- [Author](#author)

## Why

For an online university, drop-out is the biggest cost there is. Each student who quietly stops logging in means lost tuition and a lost graduate. It also usually means a student who could have been kept with one well-timed message. The warning signs show up weeks before the withdrawal form: visits thin out, a deadline slips, then another one, and grades fall behind the class. Moodle has all of this data, but it is spread across logs, the gradebook, assignments, quizzes and completion. A teacher with 200 students will not piece it together by hand.

This block puts that data in one sorted list and gives the reason for every flag. The teacher can then act in under a minute, and every contact is logged so the next person can see what has already been tried.

## Features

### Course block

![The Early warning block in the course page's right-hand drawer, with high / medium / on-track counts and the top students to look at](screenshots/01-block-course-page.png)

*The block in the course page drawer: level counts and the students to look at first, each with their main reason.*

- Three tiles with the number of students at **high risk**, **medium risk** and **on track**. Each tile links to the dashboard filtered to that level.
- Up to five flagged students (high or medium, highest score first), each with their badge, score and biggest reason. If nobody is flagged it says so.
- A *View all N students* button that opens the dashboard, and the time the scores were last computed.
- Before the first run it shows a *Compute now* button.
- One block per course, on course pages only. Students never see it (see [Usage by role](#usage-by-role)).

### Teacher dashboard

![Full dashboard page for the demo course, showing all 21 scored students](screenshots/02-dashboard.png)

*The dashboard at `/blocks/earlywarning/dashboard.php?courseid=N`. The page is titled "At-risk students".*

- Summary tiles with counts and the share of the class per level, a distribution bar, and the scoring model with the current weights.
- Level filters (All / High risk / Medium risk / On track) with counts.
- A table sorted by score: student, risk badge and score bar, reason chips, an 8-week activity sparkline (inline SVG, no chart library), last course access, and when the student was last contacted.
- **Export CSV** of the current filter through Moodle's dataformat API (name, email, score, level, reasons, last access, weekly activity, last contact).
- **Recompute** runs the scoring for this course straight away (protected by sesskey).

### Send a nudge

![The Nudge modal with the student's reasons and an editable, pre-filled check-in message](screenshots/03-nudge-modal.png)

*The nudge modal: the student's reasons on top, then a pre-filled message the teacher can edit. Nothing is sent until the teacher presses* Send message.

- Opens a Moodle core modal (not the browser's `confirm()`), pre-filled with a friendly check-in message that uses the student's first name, the course name and the teacher's name.
- The message is sent **as the teacher** through the Moodle message API, provider `block_earlywarning/nudge`. Messages longer than 4000 characters and empty messages are refused.
- Each sent nudge is logged as a contact, and the row's "Contacted" label updates in place.

### Mark as contacted

![The Mark as contacted modal with a free-text note field](screenshots/05-mark-contacted.png)

*Logging an offline contact, for example a phone call, with a free-text note.*

- For contact that happened outside Moodle: "Phoned, laptop broke, catching up Friday".
- The note is stored in the contact log with the teacher's name and the time. The dashboard and CSV show the date of the last contact.

### Per-course settings

![The Configure Early warning block form with signal weights and risk levels](screenshots/04-settings.png)

*The block configuration form: signal weights, risk levels and (collapsed) fine tuning.*

- Each course sets its own signal weights, high and medium thresholds, and tuning values (grace period and caps). All fields are listed under [Configuration](#configuration).
- Values are checked in the form and clamped again when the score is computed.

### Scheduled tasks and the weekly digest

- `compute_scores` runs every night (02:xx, random minute) and rebuilds the scores for every course that has the block.
- `weekly_digest` runs on Monday morning (06:xx) and messages each teacher with `block/earlywarning:receivedigest` a summary: counts per level and up to ten high and ten medium students with their reasons, plus a link to the dashboard. It sends nothing when nobody is flagged or the course is hidden. Provider: `block_earlywarning/digest`.

## How it works

```mermaid
flowchart TD
    T1["Scheduled task compute_scores<br/>(nightly, 02:xx)"] --> S
    R["Compute now / Recompute<br/>(teacher, sesskey)"] --> S
    S["signals.php<br/>one set-based query per signal per course"] --> SIG
    SIG["Signals per student<br/>inactivity · missed assignments · missed quizzes<br/>grades vs class · progress vs pace"] --> SC
    SC["scorer.php<br/>severity 0-1 per signal, per-course weights<br/>and high / medium thresholds"] --> DB1
    DB1[("block_earlywarning_scores<br/>score, level, reasons, 8-week activity")] --> B["Course block"]
    DB1 --> D["Dashboard + CSV export"]
    D --> N["Send nudge<br/>external send_nudge → Moodle message (nudge)"]
    D --> M["Mark as contacted<br/>external mark_contacted"]
    N --> DB2[("block_earlywarning_contacts<br/>nudges and notes")]
    M --> DB2
    DB2 --> D
    T2["Scheduled task weekly_digest<br/>(Monday, 06:xx)"] --> DB1
    T2 --> G["Digest message to teachers<br/>(digest provider)"]
```

The main code paths:

| Piece | File |
|---|---|
| Signal collection (database) | `classes/local/signals.php` |
| Scoring, levels and reasons (pure, no database or globals) | `classes/local/scorer.php` |
| Writing scores, reading rows, logging contacts | `classes/local/service.php` |
| Nudge message | `classes/local/nudge.php` |
| AJAX endpoints | `classes/external/send_nudge.php`, `classes/external/mark_contacted.php` |
| Scheduled tasks | `classes/task/compute_scores.php`, `classes/task/weekly_digest.php` |
| Block and dashboard output | `classes/output/*`, `templates/*.mustache`, `amd/src/actions.js` |

Who gets scored: active enrolments with `moodle/course:isincompletionreports` (the student archetype), so teachers and managers are never scored. Students who leave the course are removed from the scores table on the next run. One failing course is logged and skipped; it does not stop the task for the other courses.

## How the score works

Each signal is turned into a severity between 0 and 1:

| Signal | Source | Severity (default settings) |
|---|---|---|
| Days since last course visit | `user_lastaccess` (falls back to days since enrolment if the student never visited) | 0 inside the 3-day grace period, rising linearly to 1 at 21 days |
| Missed assignments | visible `assign` past `duedate` with no `submitted` attempt; an extension that has not run out yet does not count as missed | missed ÷ 3, capped at 1 |
| Missed quizzes | visible `quiz` past `timeclose` with no finished attempt | missed ÷ 2, capped at 1 |
| Low grades | course total as a % compared with the class average (only when at least 3 students are graded) | points below average ÷ 25, capped at 1 |
| Behind pace | activities completed ÷ tracked activities, compared with the share of the course (start to end date) that has passed | points behind ÷ 40, capped at 1 |

```
score = 100 × Σ(weightᵢ × severityᵢ) / Σ(weightᵢ)      over signals that have data
```

- Default weights are 30 / 25 / 15 / 15 / 15. They are relative to each other, and a weight of 0 turns a signal off.
- A signal **with no data** (no quiz has closed yet, no grades, no end date) is left out of the average rather than counted as 0. A course without quizzes therefore does not dilute everyone's score.
- Default levels: **high** from 60, **medium** from 30, **on track** below 30.
- Reasons are listed biggest contributor first. Gaps below a severity of 0.15 still count towards the score but get no chip, so teachers are not shown noise like "49% done, 50% expected".

## Requirements

- Moodle 5.0 (`$plugin->requires = 2025041400`, `$plugin->supported = [500, 500]`).
- PHP 8.2 or later (the Moodle 5.0 minimum). CI runs PHP 8.3.
- Moodle cron running, for the nightly scores and the weekly digest.
- For the *Behind pace* signal: completion tracking on the course and a course end date. Without them that signal is left out.

## Installation

### From the Moodle plugins directory

Once the plugin is approved it will be listed at <https://moodle.org/plugins/block_earlywarning>. Install it from *Site administration > Plugins > Install plugins*, or download it from there and follow the ZIP steps below.

### From a release ZIP

1. Download the ZIP from <https://github.com/MartinPirate/moodle-block_earlywarning/releases>. It holds a single `earlywarning/` folder.
2. Either upload it at *Site administration > Plugins > Install plugins*, or unzip it so the code sits at `blocks/earlywarning` in your Moodle directory.
3. Visit *Site administration > Notifications*, or run `php admin/cli/upgrade.php`.

### From git

From the Moodle root:

```bash
git clone https://github.com/MartinPirate/moodle-block_earlywarning.git blocks/earlywarning
php admin/cli/upgrade.php
```

### After installing

Turn editing on in a course, add the **Early warning** block, and press *Compute now* (or wait for the nightly task).

For a symlinked development checkout, `dashboard.php` and the CLI script fall back to the requesting script's path to find `config.php`.

## Configuration

There are **no site-wide settings** (`has_config()` returns false). Everything is set per course in the block's configuration form (turn editing on, then the block's actions menu > *Configure Early warning block*).

### Signal weights

Whole numbers from 0 to 100. Weights are relative, and at least one must be above 0.

| Field | Default |
|---|---|
| Days since last course visit | 30 |
| Missed assignments | 25 |
| Missed quizzes | 15 |
| Low grades vs class average | 15 |
| Completion behind pace | 15 |

### Risk levels

Whole numbers from 1 to 100. The medium threshold must be lower than the high threshold.

| Field | Default |
|---|---|
| High risk from score | 60 |
| Medium risk from score | 30 |

### Fine tuning

Collapsed by default. Each field has a help popup in the form.

| Field | Default | Meaning |
|---|---|---|
| Grace period (days) | 3 | Days without opening the course that are ignored. |
| Days inactive for full weight | 21 | After this many days the inactivity signal is maxed out. Must be larger than the grace period. |
| Missed assignments for full weight | 3 | Missed assignments that count as the worst case. |
| Missed quizzes for full weight | 2 | Closed quizzes without a finished attempt that count as the worst case. |
| Grade gap for full weight (percentage points) | 25 | How far below the class average the course total must be to max out the grade signal. |
| Pace gap for full weight (percentage points) | 40 | How far behind expected progress a student must be to max out the pace signal. |

When scores are computed every value is clamped again: weights and thresholds to 0–100, tuning values to 0–365, caps to at least 1, medium never above high, and the inactivity window never empty. A broken or hand-edited config cannot crash the task.

### Capabilities

| Capability | Context | Default roles | What it allows |
|---|---|---|---|
| `block/earlywarning:addinstance` | block | editing teacher, manager | Add the block to a course. |
| `block/earlywarning:view` | course | teacher, editing teacher, manager | See the block content and the dashboard, export CSV, recompute. |
| `block/earlywarning:contact` | course | teacher, editing teacher, manager | Send nudges and log contact notes. |
| `block/earlywarning:receivedigest` | course | teacher, editing teacher | Receive the weekly digest. |

### Message providers

Users can change how they receive these under their notification preferences. Both default to popup and email.

- `block_earlywarning/nudge`: "Check-in messages from your teachers".
- `block_earlywarning/digest`: "Weekly digest of at-risk students" (only for users with `:receivedigest`).

## Usage by role

**Administrators**

- Install the plugin and make sure cron runs. The tasks are listed under *Site administration > Server > Scheduled tasks* as "Compute at-risk student scores" and "Send weekly at-risk digest to teachers".
- Adjust the four capabilities if the default roles do not fit your site, for example to stop non-editing teachers from sending nudges.

**Teachers**

1. Add the block to the course (editing teachers).
2. Optionally tune the weights and thresholds in the block configuration.
3. Check the block on the course page, or open the dashboard to see everyone.
4. For each flagged student: read the reasons, then send a nudge or log the contact you made another way.
5. Filter by level and export the list as CSV if you need it elsewhere.
6. Read the Monday digest for a weekly summary.

**Students**

- Students see **nothing** of this plugin: the block renders no content for users without `block/earlywarning:view`, so Moodle hides it, and the dashboard and AJAX endpoints refuse them.
- The only thing a student receives is a nudge, which arrives as a normal Moodle notification (and email, by default) from their teacher.

## Privacy and data

The plugin implements the Moodle Privacy API in `classes/privacy/provider.php` (metadata provider, plugin request provider and userlist provider).

**Stored data**

| Table | What it holds |
|---|---|
| `block_earlywarning_scores` | One row per student per course: score, level, the raw signal values (days inactive, missed items, grades, progress), the reasons, 8 weeks of activity counts and when it was computed. Rebuilt by the scheduled task. |
| `block_earlywarning_contacts` | Contact log: course, student, teacher, type (`nudge` or `note`), the message or note text, and when. |

**Messages** are sent through Moodle's messaging system (`db/messages.php`); the provider declares this as a link to `core_message`.

**Export and deletion**

- Export covers the student's score and every contact row where the user is either the student or the teacher who wrote it.
- Deletion works per user, per user list and per whole course context. Deleting a user removes their scores and every contact row where they are the student or the teacher.
- Removing the block from a course deletes that course's scores. Contact notes stay until they are deleted through the Privacy API or the course context is deleted.

Contact notes can contain sensitive personal details (health, family). Tell teachers to write only what the next person needs.

## Security notes

Checked against the code:

- **Capabilities** are defined in `db/access.php`. `view` and `contact` carry `RISK_PERSONAL`; `contact` and `addinstance` also carry `RISK_SPAM`.
- **Dashboard** (`dashboard.php`): `require_login($course)` and `require_capability('block/earlywarning:view')`. The `level` parameter is checked against a fixed list. *Recompute* calls `require_sesskey()` before running.
- **External functions** (`db/services.php`): `block_earlywarning_send_nudge` and `block_earlywarning_mark_contacted` are AJAX write functions. Moodle's AJAX layer checks the session key. Each function validates its parameters, calls `validate_context()` and `require_capability('block/earlywarning:contact')` on the course, and refuses any user who is not a scored student of *that* course, so a teacher of course A cannot target a student through course B.
- **Input bounds**: nudge text is limited to 4000 characters and must not be empty; contact notes are trimmed and cut at 4000 characters. Both are `PARAM_TEXT`.
- **Output**: nudge HTML is built from escaped text (`s()`), digest names and reasons are escaped, and templates use Mustache escaping.
- **Database**: all queries use parameters or the DML API. Signal queries are set-based per course, not one per student.

## Testing

From the Moodle root:

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite block_earlywarning_testsuite
```

Result on Moodle 5.0.12: `OK (46 tests, 122 assertions)`.

What the tests cover:

- `tests/scorer_test.php`: each signal on its own, how weights combine (and that they are relative), signals with no data being left out, all-zero weights, the threshold → level mapping (including boundaries and custom thresholds), config clamping, reason texts, their order and singular forms, and the trivial-gap filter.
- `tests/task_test.php`: the task fills the table (teachers are not scored, levels and reasons are correct, a second run updates in place), students who leave the course are removed, courses without the block are skipped, per-course config is used, the weekly activity buckets come out right, and the digest goes only to teachers and only when someone is flagged.
- `tests/access_test.php`: a teacher of course A cannot nudge or log contact in course B, and cannot target a course B student through course A. Students cannot use the actions and do not see the block.
- `tests/nudge_test.php`: a nudge sends one message from the teacher to the student through the `nudge` provider and logs the contact; empty messages are refused; contact notes are stored.
- `tests/privacy/provider_test.php`: metadata, contexts for students and teachers, users in context, export, and deletion per user, per user list and per context.

**CI**: `.github/workflows/moodle-ci.yml` runs [moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) on Moodle 5.0 (`MOODLE_500_STABLE`) with PHP 8.3, against both PostgreSQL and MySQL. It runs PHP lint, the Moodle code checker (zero warnings allowed), the PHPDoc checker, plugin validation, upgrade savepoints, Mustache lint, Grunt (zero lint warnings) and PHPUnit.

## Demo data

**Test sites only. Never run this on a production site.**

```bash
php blocks/earlywarning/cli/seed_demo.php --courseid=ID
```

This adds five assignments, two quizzes and five readings (tagged with idnumber `earlywarning-demo-*`) to the course. It then gives each enrolled student one of four engagement profiles (engaged, coasting, slipping, ghost) and generates matching log events, course visits, submissions, quiz attempts, grades and completion. It sets the course start and end dates only if they are empty, adds the block, and computes the scores. The output is deterministic, and running it again replaces the generated data instead of duplicating it. The screenshots above come from this script on a test course with 21 students.

## Status and roadmap

**Status: Beta (0.1.1).** It works end to end on Moodle 5.0 and is covered by tests and CI, but it has not yet run on a large production site.

Known limitations:

- Supports Moodle 5.0 only. Other versions are untested.
- English strings only.
- The score is a weighted rule set, not a trained prediction model. It tells a teacher where to look; it does not prove a student will drop out.
- Scores are as fresh as the last run (nightly, or a manual recompute). *Recompute* runs inside the web request, so on a very large course it may be slow.
- The *Behind pace* signal needs completion tracking and a course end date; the grade signal needs at least three graded students.
- Contact notes are kept when the block is removed from a course (see [Privacy and data](#privacy-and-data)).

Ideas, not commitments:

- Site or category-level settings for default weights.
- More signals, such as forum activity.
- Support for later Moodle versions once they are tested.

## Contributing and issues

Bug reports and pull requests are welcome at <https://github.com/MartinPirate/moodle-block_earlywarning/issues>. Please include your Moodle and PHP versions, and run the PHPUnit suite and the Moodle code checker before opening a pull request.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Martin Kiragu, <https://github.com/MartinPirate>

© 2026 Martin Kiragu
