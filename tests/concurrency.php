<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
$_SESSION = [];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$checks = 0;
$failures = [];
$suffix = bin2hex(random_bytes(4));
$service = new CampusService();

function raceCheck(bool $condition, string $name, string $detail = ''): void
{
    global $checks, $failures;
    $checks++;
    if ($condition) echo "PASS {$name}\n";
    else { $failures[] = $name . ($detail !== '' ? ': ' . $detail : ''); echo "FAIL {$name} {$detail}\n"; }
}

function raceActor(int $id): array
{
    $user = Database::fetchOne('SELECT id, name, email, phone, role, status FROM users WHERE id = ?', [$id]);
    if (!$user) throw new RuntimeException('Missing actor ' . $id);
    return $user;
}

function runWorkers(string $scenario, array $payloads): array
{
    $workers = [];
    $phpBinary = getenv('CAMPUS_PHP_BINARY') ?: PHP_BINARY;
    foreach ($payloads as $index => $payload) {
        $payload['delay_us'] = 120000;
        $command = [$phpBinary, __DIR__ . '/concurrency_worker.php', $scenario, base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
        if (!is_resource($process)) throw new RuntimeException('Could not start concurrency worker.');
        fclose($pipes[0]);
        $workers[$index] = [$process, $pipes];
    }
    $results = [];
    foreach ($workers as $index => [$process, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $status = proc_close($process);
        $decoded = json_decode(trim($stdout), true);
        if (!is_array($decoded)) throw new RuntimeException('Worker ' . $index . ' returned invalid JSON: ' . $stdout . ' ' . $stderr . ' status ' . $status);
        $decoded['_stderr'] = $stderr;
        $results[$index] = $decoded;
    }
    return $results;
}

function makeStudent(CampusService $service, string $label, string $suffix): array
{
    $email = $label . '-' . $suffix . '@example.com';
    $id = Database::insert('INSERT INTO users (name, email, phone, password, role, status) VALUES (?, ?, ?, ?, "student", "active")', [ucfirst($label) . ' ' . $suffix, $email, '9000000000', password_hash('Student@123', PASSWORD_DEFAULT)]);
    Database::insert('INSERT INTO student_profiles (user_id, roll_number, branch, graduation_year, cgpa, skills, bio) VALUES (?, ?, "CSE", 2026, 8.50, ?, ?)', [$id, strtoupper(substr($label, 0, 20)) . '-' . $suffix, 'PHP, MySQL, concurrency testing', 'Fictional concurrency fixture student.']);
    $stored = bin2hex(random_bytes(20)) . '.pdf';
    $source = BASE_PATH . '/database/seed-resumes/seed-aarav.pdf';
    $destination = STORAGE_PATH . '/resumes/' . $stored;
    if (!copy($source, $destination)) throw new RuntimeException('Could not copy fixture resume.');
    $service->attachResume($id, ucfirst($label) . '-resume.pdf', $stored, 'application/pdf', filesize($destination));
    return raceActor($id);
}

function makeJob(CampusService $service, array $recruiter, array $admin, string $title, int $openings = 5): int
{
    $input = [
        'drive_id' => 1, 'title' => $title, 'location' => 'Tirupati', 'job_type' => 'full_time', 'work_mode' => 'hybrid',
        'min_cgpa' => '6.00', 'eligible_branches' => ['CSE'], 'graduation_year' => 2026, 'openings' => $openings,
        'salary_min' => '4.00', 'salary_max' => '6.00',
        'description' => 'Fictional concurrency-test job with a complete role description.',
        'requirements' => 'PHP, MySQL, communication and careful transactional thinking.',
        'deadline' => date('Y-m-d', strtotime('+30 days')),
    ];
    $job = $service->createJob($input, $recruiter);
    $service->reviewJob($job['id'], 'approved', $admin, 'Concurrency fixture approval');
    return $job['id'];
}

function applyShortlist(CampusService $service, int $jobId, array $student, array $recruiter): int
{
    $application = $service->apply($jobId, ['cover_letter' => 'Concurrency fixture application'], $student);
    $service->reviewApplication($application['id'], 'shortlisted', $recruiter, 'Concurrency fixture shortlist');
    return $application['id'];
}

function makeOfferFixture(CampusService $service, int $jobId, array $student, array $recruiter, string $title): array
{
    $application = $service->apply($jobId, ['cover_letter' => 'Offer race fixture'], $student);
    // Direct fixture setup isolates the offer-response race from the already-tested interview workflow.
    Database::query('UPDATE applications SET status = "interviewed" WHERE id = ?', [$application['id']]);
    Database::insert('INSERT INTO application_events (application_id, status, note, changed_by) VALUES (?, "interviewed", "Concurrency fixture completion", ?)', [$application['id'], $recruiter['id']]);
    $offer = $service->createOffer($application['id'], ['title' => $title, 'package' => '5.00', 'joining_date' => date('Y-m-d', strtotime('+60 days')), 'note' => 'Fictional concurrency fixture offer'], $recruiter);
    return ['application_id' => $application['id'], 'offer_id' => $offer['id']];
}

function schedulePayload(int $applicationId, int $actorId, string $panel, string $start, string $end): array
{
    return ['application_id' => $applicationId, 'actor_id' => $actorId, 'input' => ['panel_name' => 'Race Panel', 'panel_email' => $panel, 'start_at' => $start, 'end_at' => $end, 'mode' => 'online', 'location' => 'Fictional race meeting room']];
}

try {
    $admin = raceActor(1);
    $recruiter = raceActor(4);
    $otherRecruiter = raceActor(7);

    // Two independent requests apply for the same student and job.
    $studentA = makeStudent($service, 'duplicate', $suffix);
    $jobA = makeJob($service, $recruiter, $admin, 'Duplicate Apply Race ' . $suffix);
    $applyPayload = ['job_id' => $jobA, 'student_id' => $studentA['id']];
    $applyResults = runWorkers('apply', [$applyPayload, $applyPayload]);
    $applyWinners = array_values(array_filter($applyResults, fn(array $result): bool => $result['ok']));
    raceCheck(count($applyWinners) === 1, 'Exactly one concurrent application succeeds', json_encode($applyResults));
    raceCheck((int) Database::fetchOne('SELECT COUNT(*) AS total FROM applications WHERE job_id = ? AND student_id = ?', [$jobA, $studentA['id']])['total'] === 1, 'Duplicate application race leaves one row');
    if (count($applyWinners) !== 1) throw new RuntimeException('Cannot continue without exactly one application winner.');
    $applicationA = (int) $applyWinners[0]['result']['id'];

    // Simultaneous identical moderation is idempotent and writes one event.
    $reviewPayload = ['application_id' => $applicationA, 'actor_id' => $recruiter['id'], 'decision' => 'shortlisted', 'note' => 'Concurrent shortlist'];
    $reviewResults = runWorkers('review', [$reviewPayload, $reviewPayload]);
    raceCheck(count(array_filter($reviewResults, fn(array $result): bool => $result['ok'])) === 2, 'Both identical review requests complete safely', json_encode($reviewResults));
    raceCheck(count(array_filter($reviewResults, fn(array $result): bool => $result['ok'] && !$result['result']['duplicate'])) === 1, 'Exactly one review performs the transition', json_encode($reviewResults));
    raceCheck((int) Database::fetchOne('SELECT COUNT(*) AS total FROM application_events WHERE application_id = ? AND status = "shortlisted"', [$applicationA])['total'] === 1, 'Concurrent shortlist writes one event');

    // Different students compete for one overlapping panel.
    $studentB = makeStudent($service, 'panel', $suffix);
    $jobB = makeJob($service, $recruiter, $admin, 'Panel Race Job ' . $suffix);
    $applicationB = applyShortlist($service, $jobB, $studentB, $recruiter);
    $panel = 'panel-race-' . $suffix . '@example.com';
    $start = date('Y-m-d\TH:i', strtotime('+5 days 10:00'));
    $end = date('Y-m-d\TH:i', strtotime('+5 days 11:00'));
    $startOverlap = date('Y-m-d\TH:i', strtotime('+5 days 10:30'));
    $endOverlap = date('Y-m-d\TH:i', strtotime('+5 days 11:30'));
    $panelResults = runWorkers('schedule', [schedulePayload($applicationA, $recruiter['id'], $panel, $start, $end), schedulePayload($applicationB, $recruiter['id'], $panel, $startOverlap, $endOverlap)]);
    raceCheck(count(array_filter($panelResults, fn(array $result): bool => $result['ok'])) === 1, 'Exactly one overlapping panel booking succeeds', json_encode($panelResults));
    raceCheck((int) Database::fetchOne('SELECT COUNT(*) AS total FROM interviews WHERE panel_email = ? AND status = "scheduled"', [$panel])['total'] === 1, 'Panel race leaves one scheduled interview');
    $panelLoser = array_values(array_filter($panelResults, fn(array $result): bool => !$result['ok']))[0] ?? null;
    raceCheck($panelLoser && str_contains(strtolower($panelLoser['message']), 'panel'), 'Panel race loser receives a conflict explanation', json_encode($panelLoser));

    // One student with two shortlisted applications cannot double-book themselves.
    $studentC = makeStudent($service, 'studentrace', $suffix);
    $jobC1 = makeJob($service, $recruiter, $admin, 'Student Race Job 1 ' . $suffix);
    $jobC2 = makeJob($service, $recruiter, $admin, 'Student Race Job 2 ' . $suffix);
    $applicationC1 = applyShortlist($service, $jobC1, $studentC, $recruiter);
    $applicationC2 = applyShortlist($service, $jobC2, $studentC, $recruiter);
    $studentStart = date('Y-m-d\TH:i', strtotime('+6 days 10:00'));
    $studentEnd = date('Y-m-d\TH:i', strtotime('+6 days 11:00'));
    $studentResults = runWorkers('schedule', [schedulePayload($applicationC1, $recruiter['id'], 'student-a-' . $suffix . '@example.com', $studentStart, $studentEnd), schedulePayload($applicationC2, $recruiter['id'], 'student-b-' . $suffix . '@example.com', $studentStart, $studentEnd)]);
    raceCheck(count(array_filter($studentResults, fn(array $result): bool => $result['ok'])) === 1, 'Exactly one concurrent student booking succeeds', json_encode($studentResults));
    raceCheck((int) Database::fetchOne('SELECT COUNT(*) AS total FROM interviews WHERE student_id = ? AND status = "scheduled"', [$studentC['id']])['total'] === 1, 'Student race leaves one scheduled interview');
    $studentLoser = array_values(array_filter($studentResults, fn(array $result): bool => !$result['ok']))[0] ?? null;
    raceCheck($studentLoser && str_contains(strtolower($studentLoser['message']), 'student'), 'Student race loser receives an overlap explanation', json_encode($studentLoser));

    // Two different recruiters cannot produce two accepted offers for one student.
    $studentD = makeStudent($service, 'offerrace', $suffix);
    $jobD1 = makeJob($service, $recruiter, $admin, 'Offer Race Job 1 ' . $suffix);
    $jobD2 = makeJob($service, $otherRecruiter, $admin, 'Offer Race Job 2 ' . $suffix);
    $offerD1 = makeOfferFixture($service, $jobD1, $studentD, $recruiter, 'Offer Race One');
    $offerD2 = makeOfferFixture($service, $jobD2, $studentD, $otherRecruiter, 'Offer Race Two');
    $offerResults = runWorkers('respond_offer', [['offer_id' => $offerD1['offer_id'], 'student_id' => $studentD['id'], 'decision' => 'accepted'], ['offer_id' => $offerD2['offer_id'], 'student_id' => $studentD['id'], 'decision' => 'accepted']]);
    raceCheck(count(array_filter($offerResults, fn(array $result): bool => $result['ok'])) === 1, 'Exactly one competing offer acceptance succeeds', json_encode($offerResults));
    raceCheck((int) Database::fetchOne('SELECT COUNT(*) AS total FROM offers WHERE id IN (?, ?) AND status = "accepted"', [$offerD1['offer_id'], $offerD2['offer_id']])['total'] === 1, 'Offer race leaves one accepted offer');
    $offerLoser = array_values(array_filter($offerResults, fn(array $result): bool => !$result['ok']))[0] ?? null;
    raceCheck($offerLoser && str_contains(strtolower($offerLoser['message']), 'already accepted another offer'), 'Offer race loser receives one-offer explanation', json_encode($offerLoser));

    // Two students competing for one opening cannot overfill the job.
    $studentE = makeStudent($service, 'capacitye', $suffix);
    $studentF = makeStudent($service, 'capacityf', $suffix);
    $capacityJob = makeJob($service, $recruiter, $admin, 'Capacity Race Job ' . $suffix, 1);
    $capacityE = makeOfferFixture($service, $capacityJob, $studentE, $recruiter, 'Capacity Offer E');
    $capacityF = makeOfferFixture($service, $capacityJob, $studentF, $recruiter, 'Capacity Offer F');
    $capacityResults = runWorkers('respond_offer', [['offer_id' => $capacityE['offer_id'], 'student_id' => $studentE['id'], 'decision' => 'accepted'], ['offer_id' => $capacityF['offer_id'], 'student_id' => $studentF['id'], 'decision' => 'accepted']]);
    raceCheck(count(array_filter($capacityResults, fn(array $result): bool => $result['ok'])) === 1, 'Exactly one acceptance wins the final opening', json_encode($capacityResults));
    raceCheck((int) Database::fetchOne('SELECT COUNT(*) AS total FROM applications WHERE job_id = ? AND status = "hired"', [$capacityJob])['total'] === 1, 'Capacity race never exceeds openings');
    $capacityLoser = array_values(array_filter($capacityResults, fn(array $result): bool => !$result['ok']))[0] ?? null;
    raceCheck($capacityLoser && str_contains(strtolower($capacityLoser['message']), 'positions'), 'Capacity race loser receives an openings explanation', json_encode($capacityLoser));

    echo "\nCONCURRENCY RESULT: {$checks} checks, " . count($failures) . " failures\n";
    foreach ($failures as $failure) echo "FAILED: {$failure}\n";
    exit($failures ? 1 : 0);
} catch (Throwable $exception) {
    echo "ABORTED: " . get_class($exception) . ': ' . $exception->getMessage() . "\n" . $exception->getTraceAsString() . "\n";
    echo "CONCURRENCY RESULT: {$checks} checks, " . (count($failures) + 1) . " failures\n";
    exit(1);
}
