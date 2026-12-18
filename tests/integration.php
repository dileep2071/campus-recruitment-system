<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$_SESSION = [];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$checks = 0;
$failures = [];
$service = new CampusService();
$suffix = bin2hex(random_bytes(4));

function checkResult(bool $condition, string $name, string $detail = ''): void
{
    global $checks, $failures;
    $checks++;
    if ($condition) echo "PASS {$name}\n";
    else { $failures[] = $name . ($detail !== '' ? ': ' . $detail : ''); echo "FAIL {$name} {$detail}\n"; }
}

function expectDomain(callable $callback, string $needle, string $name): void
{
    try {
        $callback();
        checkResult(false, $name, 'Expected DomainException was not thrown');
    } catch (DomainException $exception) {
        checkResult(str_contains(strtolower($exception->getMessage()), strtolower($needle)), $name, $exception->getMessage());
    } catch (Throwable $exception) {
        checkResult(false, $name, get_class($exception) . ': ' . $exception->getMessage());
    }
}

function actor(int $id): array
{
    $user = Database::fetchOne('SELECT id, name, email, phone, role, status FROM users WHERE id = ?', [$id]);
    if (!$user) throw new RuntimeException('Missing actor ' . $id);
    return $user;
}

function jobInput(string $title, array $overrides = []): array
{
    return array_merge([
        'drive_id' => 1,
        'title' => $title,
        'location' => 'Tirupati',
        'job_type' => 'full_time',
        'work_mode' => 'hybrid',
        'min_cgpa' => '6.00',
        'eligible_branches' => ['CSE', 'IT', 'ECE'],
        'graduation_year' => 2026,
        'openings' => 3,
        'salary_min' => '4.00',
        'salary_max' => '6.00',
        'description' => 'A fictional integration-test opportunity with a complete description.',
        'requirements' => 'Programming, databases, communication and teamwork.',
        'deadline' => date('Y-m-d', strtotime('+30 days')),
    ], $overrides);
}

function createApprovedJob(CampusService $service, array $recruiter, array $admin, string $title, array $overrides = []): array
{
    $job = $service->createJob(jobInput($title, $overrides), $recruiter);
    $service->reviewJob($job['id'], 'approved', $admin, 'Integration test approval');
    return $job;
}

function interviewInput(string $panel, string $start, string $end): array
{
    return ['panel_name' => 'Integration Panel', 'panel_email' => $panel, 'start_at' => $start, 'end_at' => $end, 'mode' => 'online', 'location' => 'Fictional integration meeting room'];
}

$admin = actor(1);
$recruiter = actor(4);
$otherRecruiter = actor(7);
$aarav = actor(2);
$meera = actor(3);
$pendingRecruiter = actor(5);

try {
    $tables = (int) Database::fetchOne('SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE()')['total'];
    checkResult($tables === 15, 'Schema contains exactly 15 tables', (string) $tables);
    checkResult((int) Database::fetchOne('SELECT COUNT(*) AS total FROM users')['total'] === 7, 'Seed user count');
    checkResult((int) Database::fetchOne('SELECT COUNT(*) AS total FROM interviews')['total'] === 2, 'Seed interview count includes scheduled and completed');

    // Every seeded application must satisfy the current academic and document rules.
    $seedApplications = Database::fetchAll('SELECT id AS application_id, student_id, job_id FROM applications ORDER BY id');
    foreach ($seedApplications as $row) {
        $student = actor((int) $row['student_id']);
        $application = Database::fetchOne('SELECT * FROM applications WHERE id = ?', [$row['application_id']]);
        $job = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$row['job_id']]);
        $eligibility = $service->eligibility($job, $student);
        checkResult($eligibility['eligible'], 'Seed application #' . $application['id'] . ' meets eligibility', json_encode($eligibility['checks']));
    }

    expectDomain(fn() => $service->createJob(jobInput('Pending recruiter job ' . $suffix), $pendingRecruiter), 'unavailable or inactive', 'Pending recruiter cannot create a job');
    expectDomain(fn() => $service->reviewJob(3, 'approved', $admin, ''), 'Approve the recruiter', 'Pending recruiter job cannot be approved');
    expectDomain(fn() => $service->createJob(jobInput('Invalid CGPA ' . $suffix, ['min_cgpa' => '10.01']), $recruiter), 'between 0 and 10', 'Invalid CGPA rejected');
    expectDomain(fn() => $service->createJob(jobInput('Invalid branch ' . $suffix, ['eligible_branches' => ['CSE', 'UNKNOWN']]), $recruiter), 'valid eligible branches', 'Unknown branch rejected');
    expectDomain(fn() => $service->createJob(jobInput('Invalid salary ' . $suffix, ['salary_min' => '8', 'salary_max' => '4']), $recruiter), 'Maximum salary', 'Salary range reversed rejected');
    expectDomain(fn() => $service->saveDrive(['title' => 'Invalid drive', 'description' => 'Invalid date range demonstration', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('-1 day')), 'status' => 'open'], null, $admin), 'date range', 'Invalid drive dates rejected');

    $jobA = createApprovedJob($service, $recruiter, $admin, 'Integration Job A ' . $suffix);
    $jobB = createApprovedJob($service, $recruiter, $admin, 'Integration Job B ' . $suffix);
    checkResult($jobA['status'] === 'pending', 'Job creation returns pre-approval state');
    $jobARow = Database::fetchOne('SELECT * FROM jobs WHERE id = ?', [$jobA['id']]);
    checkResult($jobARow['status'] === 'approved' && $jobARow['company'] === 'Nexora Technologies', 'Job approval and company profile snapshot');

    $applicationA = $service->apply($jobA['id'], ['cover_letter' => 'Integration application A'], $meera);
    checkResult($applicationA['status'] === 'applied', 'Eligible application created');
    expectDomain(fn() => $service->apply($jobA['id'], [], $meera), 'already applied', 'Duplicate application prevented');
    $applicationB = $service->apply($jobB['id'], ['cover_letter' => 'Integration application B'], $meera);
    checkResult($applicationB['status'] === 'applied', 'Second eligible application created');

    $service->reviewApplication($applicationA['id'], 'shortlisted', $recruiter, 'Shortlist A');
    $service->reviewApplication($applicationB['id'], 'shortlisted', $recruiter, 'Shortlist B');
    $service->reviewApplication(1, 'shortlisted', $recruiter, 'Duplicate shortlist');
    checkResult(Database::fetchOne('SELECT status FROM applications WHERE id = 1')['status'] === 'shortlisted', 'Seed application remains shortlisted after idempotent review');

    $start = date('Y-m-d\TH:i', strtotime('+3 days 10:00'));
    $end = date('Y-m-d\TH:i', strtotime('+3 days 11:00'));
    $panel = 'integration-panel-' . $suffix . '@example.com';
    $interviewA = $service->scheduleInterview($applicationA['id'], interviewInput($panel, $start, $end), $recruiter);
    checkResult($interviewA['status'] === 'scheduled', 'Interview scheduled for shortlisted application');
    expectDomain(fn() => $service->scheduleInterview(1, interviewInput($panel, date('Y-m-d\TH:i', strtotime('+3 days 10:30')), date('Y-m-d\TH:i', strtotime('+3 days 11:30'))), $recruiter), 'panel already has an overlapping', 'Overlapping panel interview rejected');
    expectDomain(fn() => $service->scheduleInterview($applicationB['id'], interviewInput('other-panel-' . $suffix . '@example.com', date('Y-m-d\TH:i', strtotime('+3 days 10:30')), date('Y-m-d\TH:i', strtotime('+3 days 11:30'))), $recruiter), 'student already has an overlapping', 'Overlapping student interview rejected');
    expectDomain(fn() => $service->scheduleInterview(1, interviewInput('past-' . $suffix . '@example.com', date('Y-m-d\TH:i', strtotime('-1 day')), date('Y-m-d\TH:i', strtotime('-1 day +1 hour'))), $recruiter), 'future', 'Past interview rejected');
    expectDomain(fn() => $service->scheduleInterview(1, interviewInput('short-' . $suffix . '@example.com', date('Y-m-d\TH:i', strtotime('+4 days 10:00')), date('Y-m-d\TH:i', strtotime('+4 days 10:10'))), $recruiter), 'between 15 and 240', 'Too-short interview rejected');

    $cancelled = $service->updateInterview($interviewA['id'], 'cancelled', $recruiter, 'Candidate requested a delay');
    checkResult($cancelled['status'] === 'cancelled', 'Interview cancellation succeeds');
    $slot = Database::fetchOne('SELECT * FROM interview_slots WHERE id = (SELECT slot_id FROM interviews WHERE id = ?)', [$interviewA['id']]);
    checkResult($slot['status'] === 'available' && $slot['active_interview_id'] === null, 'Cancellation releases panel slot');
    checkResult(Database::fetchOne('SELECT status FROM applications WHERE id = ?', [$applicationA['id']])['status'] === 'shortlisted', 'Cancellation returns application to shortlisted');
    $rescheduled = $service->scheduleInterview($applicationA['id'], interviewInput($panel, $start, $end), $recruiter);
    checkResult($rescheduled['id'] !== $interviewA['id'], 'Released slot can be booked again');
    $service->updateInterview($rescheduled['id'], 'completed', $recruiter, 'Completed integration interview');
    checkResult(Database::fetchOne('SELECT status FROM applications WHERE id = ?', [$applicationA['id']])['status'] === 'interviewed', 'Completed interview enables offer stage');

    $offerInput = ['title' => 'Integration Offer A', 'package' => '5.50', 'joining_date' => date('Y-m-d', strtotime('+60 days')), 'note' => 'Fictional integration offer'];
    $offerA = $service->createOffer($applicationA['id'], $offerInput, $recruiter);
    checkResult($offerA['status'] === 'pending', 'Offer created after completed interview');
    expectDomain(fn() => $service->createOffer($applicationA['id'], $offerInput, $recruiter), 'complete the interview', 'Duplicate offer cannot bypass pipeline state');
    $declined = $service->respondOffer($offerA['id'], 'declined', $meera);
    checkResult($declined['status'] === 'declined', 'Student declines offer');
    checkResult(Database::fetchOne('SELECT status FROM applications WHERE id = ?', [$applicationA['id']])['status'] === 'offer_declined', 'Declined offer updates application');

    // One accepted offer per student, even across different jobs.
    $seedOfferAcceptance = $service->respondOffer(1, 'accepted', $aarav);
    checkResult($seedOfferAcceptance['status'] === 'accepted', 'Seed offer accepted');
    $duplicateAcceptance = $service->respondOffer(1, 'accepted', $aarav);
    checkResult($duplicateAcceptance['duplicate'] === true, 'Repeated identical offer response is idempotent');
    $startAarav = date('Y-m-d\TH:i', strtotime('+4 days 10:00'));
    $endAarav = date('Y-m-d\TH:i', strtotime('+4 days 11:00'));
    $interviewAarav = $service->scheduleInterview(1, interviewInput('aarav-' . $suffix . '@example.com', $startAarav, $endAarav), $recruiter);
    $service->updateInterview($interviewAarav['id'], 'completed', $recruiter, 'Completed second interview');
    $offerAarav = $service->createOffer(1, ['title' => 'Second Offer', 'package' => '6.00', 'joining_date' => date('Y-m-d', strtotime('+60 days')), 'note' => 'Second fictional offer'], $recruiter);
    expectDomain(fn() => $service->respondOffer($offerAarav['id'], 'accepted', $aarav), 'already accepted another offer', 'Second simultaneous acceptance prevented');
    $secondDecline = $service->respondOffer($offerAarav['id'], 'declined', $aarav);
    checkResult($secondDecline['status'] === 'declined', 'Second offer can still be declined');

    // Branch and resume rules are enforced in the service, not only in HTML.
    $branchJob = createApprovedJob($service, $recruiter, $admin, 'Branch Limit Job ' . $suffix, ['eligible_branches' => ['IT'], 'min_cgpa' => '6.00']);
    expectDomain(fn() => $service->apply($branchJob['id'], [], $meera), 'branch is not eligible', 'Branch mismatch rejected');
    $newStudentId = Database::insert('INSERT INTO users (name, email, phone, password, role, status) VALUES (?, ?, ?, ?, "student", "active")', ['No Resume ' . $suffix, 'no-resume-' . $suffix . '@example.com', '9000000000', password_hash('Student@123', PASSWORD_DEFAULT)]);
    Database::insert('INSERT INTO student_profiles (user_id, roll_number, branch, graduation_year, cgpa) VALUES (?, ?, "CSE", 2026, 8.00)', [$newStudentId, 'NO-RESUME-' . $suffix]);
    expectDomain(fn() => $service->apply($jobB['id'], [], actor($newStudentId)), 'upload a current PDF', 'Missing resume rejected');

    // Private resume authorisation at the service layer.
    expectDomain(fn() => $service->resumeForDownload(2, $aarav), 'Resume not found', 'Student cannot download another student resume');
    $ownResume = $service->resumeForDownload(2, $meera);
    checkResult(is_file($ownResume['path']) && str_starts_with($ownResume['path'], realpath(STORAGE_PATH . '/resumes') . DIRECTORY_SEPARATOR), 'Owner resume path stays in private storage');
    expectDomain(fn() => $service->resumeForDownload(2, $otherRecruiter), 'Resume not found in your applicant pipeline', 'Unrelated recruiter cannot download resume');
    $adminResume = $service->resumeForDownload(2, $admin);
    checkResult(is_file($adminResume['path']), 'Administrator resume access works');

    // Recruiter approval can be completed explicitly by the administrator.
    $service->updateUserStatus(5, 'active', $admin);
    $approvedPendingJob = $service->reviewJob(3, 'approved', $admin, 'Recruiter now approved');
    checkResult($approvedPendingJob['status'] === 'approved', 'Administrator approves recruiter then job');
    checkResult(Database::fetchOne('SELECT approved_by FROM recruiter_profiles WHERE user_id = 5')['approved_by'] == 1, 'Recruiter approver is recorded');

    echo "\nINTEGRATION RESULT: {$checks} checks, " . count($failures) . " failures\n";
    foreach ($failures as $failure) echo "FAILED: {$failure}\n";
    exit($failures ? 1 : 0);
} catch (Throwable $exception) {
    echo "ABORTED: " . get_class($exception) . ': ' . $exception->getMessage() . "\n" . $exception->getTraceAsString() . "\n";
    echo "INTEGRATION RESULT: {$checks} checks, " . (count($failures) + 1) . " failures\n";
    exit(1);
}
