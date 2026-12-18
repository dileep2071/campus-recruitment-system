# CampusConnect Verification Guide

The project is verified with four complementary suites. Run them against **disposable, freshly installed databases** because the workflows intentionally create, modify, suspend, and accept demo records.

## Verified result summary

The clean source and extracted-release verification runs cover:

| Suite | Checks | What is proved |
|---|---:|---|
| Direct integration | 45 | Schema/seeds, eligibility, validation, pipeline transitions, resumes, approvals, offer rules |
| HTTP workflows | 92 | Registration, approvals, drive/job creation, PDF upload, application, interview, offer, reports, security |
| Multi-process concurrency | 17 | Duplicate application, idempotent review, panel/student conflicts, competing offers, limited openings |
| Chromium | 1,193 | Responsive routes, accessible names, labels, images, target sizes, overflow, keyboard flows, real interactions |
| **Total** | **1,347** | **Zero failures in the final clean run** |

PHP lint, JavaScript syntax, Python syntax, fresh installation, archive CRC, and extracted-source hash verification are additional checks.

## 1. Static syntax checks

```bash
cd campus-recruitment-system
find . -type f -name '*.php' -print0 | xargs -0 -n1 php -l
node --check public/assets/js/app.js
python3 -m py_compile tests/http_workflows.py tests/browser_checks.py
```

In the supplied sandbox, replace `php` with `/home/user/.tools/runtime/php`.

## 2. Fresh installation

```bash
DB_SOCKET=/home/user/.tools/runtime/mysql.sock \
DB_NAME=campus_recruitment \
DB_ADMIN_USER=root \
DB_ADMIN_PASS='' \
/home/user/.tools/runtime/php scripts/install.php --fresh
```

Expected result: `15 tables` and successful demo seed installation. The installer refuses to run without `--fresh`.

Start a separate development server; do not reuse another project's port or database:

```bash
PHP_CLI_SERVER_WORKERS=6 \
DB_SOCKET=/home/user/.tools/runtime/mysql.sock \
DB_NAME=campus_recruitment \
DB_USER=root \
DB_PASS='' \
APP_DEBUG=true \
/home/user/.tools/runtime/php -S 0.0.0.0:8090 -t public
```

`APP_DEBUG=true` is only for disposable local testing. Use `false` in the release/default configuration.

## 3. Direct integration suite

Reinstall first, then run:

```bash
DB_SOCKET=/home/user/.tools/runtime/mysql.sock \
DB_NAME=campus_recruitment \
DB_USER=root \
DB_PASS='' \
/home/user/.tools/runtime/php tests/integration.php
```

Coverage includes:

- Exactly 15 tables and consistent seed records.
- Every seeded application's academic/resume eligibility.
- Pending recruiter and job-approval restrictions.
- Invalid CGPA, branch, salary, and drive dates.
- Duplicate applications and shortlist/idempotency behaviour.
- Panel and student interview overlap rejection.
- Past/short interviews, cancellation, slot release, and rescheduling.
- Interview completion, offer creation/decline, and one accepted offer per student.
- Branch/resume requirements and private-resume authorisation.
- Explicit recruiter approval followed by job approval.

Expected: **45 checks, 0 failures**.

## 4. Real HTTP workflow suite

Reinstall and ensure the server is running, then:

```bash
CAMPUS_TEST_BASE=http://127.0.0.1:8090 \
python3 tests/http_workflows.py
```

The test uses unique suffixes but a fresh database is still recommended. It drives actual forms and redirects through registration, recruiter approval, drive/job creation, student PDF upload, eligible/ineligible applications, shortlisting, interview scheduling/completion, offer acceptance, support triage, settings, CSV exports, job closing, and suspension.

Security assertions include missing CSRF, unsupported methods, SQL-injection login attempts, cross-role/cross-owner reads and writes, private storage paths, invalid PDF uploads, stored-XSS escaping, and CSV formula neutralisation.

Expected: **92 checks, 0 failures**.

## 5. Independent-process concurrency suite

Reinstall first. Each worker is a separate PHP process and database connection; this is not a simulated single-thread test.

```bash
CAMPUS_PHP_BINARY=/home/user/.tools/runtime/php \
DB_SOCKET=/home/user/.tools/runtime/mysql.sock \
DB_NAME=campus_recruitment \
DB_USER=root \
DB_PASS='' \
/home/user/.tools/runtime/php tests/concurrency.php
```

`CAMPUS_PHP_BINARY` is only needed for the sandbox's wrapper runtime. On a normal PHP installation, omit it and the suite uses `PHP_BINARY`.

Expected: **17 checks, 0 failures**. Each race has exactly one winner where required, and the final database row counts prove that duplicates, double-bookings, multiple accepted offers, and overfilled openings did not occur.

## 6. Chromium responsive/accessibility suite

Reinstall first. Install Playwright and Chromium if they are not already available:

```bash
python3 -m pip install playwright
python3 -m playwright install chromium
```

Run:

```bash
PLAYWRIGHT_BROWSERS_PATH=/home/user/.tools/playwright-browsers \
CAMPUS_TEST_BASE=http://127.0.0.1:8090 \
SCREENSHOT_DIR=/home/user/.tools/runtime/campus-screenshots \
python3 tests/browser_checks.py
```

On a normal workstation, omit `PLAYWRIGHT_BROWSERS_PATH` if Playwright's default browser location is used.

The suite uses separate browser contexts for each role and audits public, student, recruiter, and administrator routes at 320, 390, 768, 1024, and 1440 pixels. It checks:

- HTTP success and no page-level horizontal overflow.
- Duplicate IDs, missing alt text, broken images, and PHP error text.
- Form labels and accessible button/link names.
- Minimum 24px button targets, one H1, and one main landmark.
- Computed CTA styling to prevent invisible-button regressions.
- Public/mobile menus, outside click, Escape, and focus return.
- Demo quick-fill, password visibility, and role-specific registration fields.
- Contact submission and flash dismissal.
- Off-canvas navigation, resume filename preview, and confirmation cancellation.
- Real offer acceptance, interview end-time helper, CSV download, and contained mobile tables.
- No browser console errors or uncaught page errors.

Expected: **1,193 checks, 0 failures**. The suite intentionally avoids string-based `wait_for_function`, which is incompatible with the application's CSP; it uses locator polling and normal Playwright evaluation instead.

## 7. Release-archive verification

The release process also:

1. Lints every source file and checks JavaScript/Python syntax.
2. Builds a ZIP without actual `.env`, sessions, logs, uploaded resumes, caches, or test artifacts.
3. Checks every ZIP CRC and compares every extracted file hash with the source.
4. Installs the **extracted archive** into a separate database and port.
5. Repeats all four suites against that extracted copy.
6. Stops only the temporary CampusConnect verification server, drops only its verification database, removes the extracted copy, and restores clean main demo seeds.

The delivered archive therefore contains source and fictional seed assets—not a prebuilt database, private session data, or test uploads.
