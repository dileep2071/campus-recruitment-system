# CampusConnect — Campus Recruitment Management System

CampusConnect is a separate, complete **PHP 8 + MySQL/MariaDB** campus recruitment application. It provides public placement-drive discovery and three authenticated workspaces for students, recruiters, and placement administrators.

> **Educational simulation only.** Every seeded person, company, job, resume, interview, and offer is fictional. The application does not send external email, create real meetings, verify credentials with an external service, or create an employment commitment.

RTO Connect and the other reference projects are not required and are not modified by this project.

## Included workflows

### Public

- Responsive campus website with locally generated navy/teal/brass imagery.
- Open placement drives and approved job listings.
- Job descriptions, requirements, eligibility criteria, package ranges, and deadlines.
- Student/recruiter registration and a placement-office contact form.
- Pending jobs and private records are never exposed publicly.

### Students

- Academic profile: roll number, branch, graduation year, CGPA, skills, and bio.
- Private PDF resume upload, history, and authorised preview.
- Personalised eligibility explanation for every approved job.
- Eligibility-checked applications with an optional cover letter.
- Application withdrawal while in an allowed state.
- Interview schedule, panel/venue details, outcomes, and feedback.
- Offer package/joining-date review with accept or decline actions.
- Notifications and a timestamped application-event history.

### Recruiters

- Recruiter registration remains **pending** until administrator approval.
- Create and edit jobs; edits return an approved job to pending for reapproval.
- Recruiter-owned applicant pipelines with search and status filters.
- Shortlist/reject decisions with notes and audit events.
- Conflict-checked interview scheduling, cancellation, completion, no-show, and feedback.
- Offer creation after a completed interview, pending-offer withdrawal, and response tracking.
- Job closing without deleting historical applications.

### Placement administrators

- Recruiter approval, rejection, suspension, and restoration.
- Job approval/rejection and opportunity moderation.
- Placement-drive creation, editing, opening, and closing.
- Application, interview, and offer moderation.
- Support-inbox triage with internal notes.
- Live reports and CSV exports for applications, offers, and users.
- Office, resume, and interview-scheduling settings.
- Authentication, workflow, moderation, export, and configuration activity logs.

## Demonstration accounts

| Role | Email | Password | Notes |
|---|---|---|---|
| Placement administrator | `admin@campusconnect.local` | `Admin@123` | Full approval and reporting access |
| Student | `aarav@student.local` | `Student@123` | Three applications and a pending demo offer |
| Student | `meera@student.local` | `Student@123` | Scheduled demo interview |
| Recruiter | `talent@nexora.local` | `Recruit@123` | Approved Nexora recruiter workspace |
| Recruiter | `hr@quantel.local` | `Recruit@123` | Approved Quantel recruiter workspace |
| Pending recruiter | `pending@brighthire.local` | `Recruit@123` | Cannot sign in until approved |

The sign-in page also has quick-fill buttons for the administrator, Aarav, and the approved Nexora recruiter. Demo credentials are intentionally public only for local evaluation; change them before any shared deployment.

## Requirements

- PHP 8.1 or newer (developed and verified with PHP 8.4).
- PDO MySQL, fileinfo, session, and standard PHP extensions.
- MySQL 8 or MariaDB 10.6+ with InnoDB.
- A web server whose **document root is `public/`**.
- Write permission for the web user on `storage/sessions/` and `storage/resumes/`.
- Optional for the test suites: Python 3, `requests`, and Playwright Chromium.

No Composer packages, CDN scripts, external fonts, external images, or JavaScript frameworks are required by the application.

## Installation

### 1. Create an isolated database and least-privilege application user

Use a database dedicated to CampusConnect. For a local demonstration, the default name is `campus_recruitment`.

Example application-user grants after the database exists:

```sql
CREATE USER 'campus_app'@'localhost' IDENTIFIED BY 'replace-with-a-long-random-password';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_recruitment.* TO 'campus_app'@'localhost';
FLUSH PRIVILEGES;
```

The CLI installer needs a separate administrator account with permission to create the database and alter its tables. Do not use that administrator account as the web application user.

### 2. Configure the environment

CampusConnect reads real environment variables; it does **not** automatically load `.env`. `.env.example` is documentation only.

| Variable | Default | Purpose |
|---|---|---|
| `APP_DEBUG` | `false` | Show detailed errors only in a disposable development environment |
| `DB_HOST` | `127.0.0.1` | MySQL host when not using a socket |
| `DB_PORT` | `3306` | MySQL port |
| `DB_SOCKET` | empty | Optional Unix socket; takes precedence over host/port |
| `DB_NAME` | `campus_recruitment` | Isolated campus database |
| `DB_USER` | `root` | Web application DB user; change for deployment |
| `DB_PASS` | empty | Web application DB password |
| `DB_ADMIN_USER` | installer only | CLI schema administrator |
| `DB_ADMIN_PASS` | installer only | CLI schema administrator password |

Set these in the PHP-FPM pool, Apache virtual host, systemd service, or shell used to start PHP. Keep credentials outside the public document root.

### 3. Run the CLI installer

```bash
cd campus-recruitment-system
DB_NAME=campus_recruitment \
DB_USER=campus_app \
DB_PASS='replace-with-a-long-random-password' \
DB_ADMIN_USER=root \
DB_ADMIN_PASS='your-admin-password' \
php scripts/install.php --fresh
```

For the provided local socket-based runtime, the equivalent form is:

```bash
DB_SOCKET=/home/user/.tools/runtime/mysql.sock \
DB_NAME=campus_recruitment \
DB_ADMIN_USER=root \
DB_ADMIN_PASS='' \
/home/user/.tools/runtime/php scripts/install.php --fresh
```

The installer creates exactly **15 tables**, loads fictional seeds, and copies the two demo PDF resumes into private storage. It records their actual file sizes.

> **Destructive operation:** `--fresh` drops and recreates all CampusConnect tables in the selected database and deletes existing `storage/resumes/*.pdf` uploads. Back up first and verify `DB_NAME`. Running without `--fresh` intentionally refuses to reset anything.

### 4. Serve `public/`

Local PHP development server:

```bash
DB_NAME=campus_recruitment DB_USER=campus_app DB_PASS='your-password' \
php -S 127.0.0.1:8090 -t public
```

Open <http://127.0.0.1:8090/index.php?r=home>.

For Apache/Nginx, point the document root at `/path/to/campus-recruitment-system/public`, not the repository root. The root `index.php` is only a convenience redirect. Apache users also have deny rules for sensitive directories, but a public document root remains the recommended deployment.

## Workflow and security rules

- **Eligibility is server-side:** job approval, drive status/dates, deadline, CGPA, branch, graduation year, current resume, and remaining openings are checked inside the application transaction.
- **One application per student/job:** enforced by application logic and a unique database key.
- **Role and ownership checks:** students see their own records; recruiters see only their jobs/applicants/resumes; administrators have explicit moderation access.
- **Conflict-safe interviews:** a shared scheduling lock serialises slot creation; panel and student overlap checks run before insertion. Panel slots have unique keys and active-interview linkage. Cancellation releases the slot.
- **Offer safeguards:** offers require an interviewed application; only one pending offer per application is allowed; a student cannot accept two offers; hired counts are rechecked against openings during acceptance.
- **Private resumes:** random filenames live outside `public/`. Uploads require a `.pdf` filename, fileinfo MIME `application/pdf`, a `%PDF-` signature, and a configurable size limit. Downloads require ownership, an application-pipeline relationship, or administrator access.
- **Transactional writes:** prepared statements, InnoDB transactions, row locks, unique constraints, and rollback on failure protect workflow changes.
- **Session/security headers:** HttpOnly and SameSite=Lax cookies, Secure cookies on HTTPS, session ID regeneration, CSRF tokens on every POST, login/contact/registration throttling, CSP, nosniff, same-origin framing, and same-origin referrer policy.
- **Output/report safety:** HTML is escaped, stored markup is not rendered, and CSV cells beginning with spreadsheet-formula characters are neutralised.
- **Accessibility:** responsive layouts, contained table scrolling, skip links, labelled controls, visible focus, keyboard/Escape navigation, focus return, reduced-motion support, and checked colour contrast.

## Project structure

```text
app/
  Core/                 Database, authentication, helpers, transactional service
  Controllers/          Public, auth, workspace, student, recruiter, admin controllers
  Views/                Public, auth, dashboard, workflow, admin, and error views
config/                 Application and environment-based database configuration
database/
  schema.sql            15-table schema and fictional seeds
  seed-resumes/         Valid fictional PDF resumes used by the installer
public/
  index.php             Allowlisted HTTP front controller
  assets/               Responsive CSS, vanilla JS, generated images, favicon
scripts/install.php     Protective CLI installer
storage/
  resumes/              Private uploads; never part of the public document root
  sessions/             Private PHP sessions
  logs/                 Private log location
tests/                  Integration, HTTP, concurrency, and Chromium suites
```

## Testing

See [TESTING.md](TESTING.md) for exact commands and verification evidence. The suites cover direct service rules, real HTTP workflows, independent-process races, responsive/accessibility audits, and browser interactions.

## Deployment notes

- Disable `APP_DEBUG` outside disposable development.
- Change all demo passwords and use a least-privilege DB account.
- Use HTTPS so session cookies receive the Secure flag.
- Back up both the database and `storage/resumes/` together; application rows reference resume filenames.
- Set appropriate retention limits before using real personal data. This demo is intended for fictional data only.
- Do not expose `storage/`, `config/`, `database/`, `app/`, `scripts/`, `.env`, or test artifacts through the web server.
