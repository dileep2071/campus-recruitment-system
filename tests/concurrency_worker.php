<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 3) exit(2);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$_SESSION = [];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$scenario = (string) $argv[1];
$payload = json_decode(base64_decode((string) $argv[2], true), true);
if (!is_array($payload)) { fwrite(STDERR, "Invalid worker payload\n"); exit(2); }
if (isset($payload['delay_us'])) usleep(max(0, min(1000000, (int) $payload['delay_us'])));

try {
    $service = new CampusService();
    $actor = static function (int $id): array {
        $user = Database::fetchOne('SELECT id, name, email, phone, role, status FROM users WHERE id = ?', [$id]);
        if (!$user) throw new DomainException('Actor not found.');
        return $user;
    };
    $result = match ($scenario) {
        'apply' => $service->apply((int) $payload['job_id'], ['cover_letter' => $payload['cover_letter'] ?? 'Concurrent application'], $actor((int) $payload['student_id'])),
        'review' => $service->reviewApplication((int) $payload['application_id'], (string) $payload['decision'], $actor((int) $payload['actor_id']), (string) ($payload['note'] ?? 'Concurrent review')),
        'schedule' => $service->scheduleInterview((int) $payload['application_id'], $payload['input'], $actor((int) $payload['actor_id'])),
        'respond_offer' => $service->respondOffer((int) $payload['offer_id'], (string) $payload['decision'], $actor((int) $payload['student_id'])),
        default => throw new InvalidArgumentException('Unknown concurrency scenario.'),
    };
    echo json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode(['ok' => false, 'error' => get_class($exception), 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR);
}
