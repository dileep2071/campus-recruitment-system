<?php
declare(strict_types=1);

function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function render(string $view, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $viewFile = APP_PATH . '/Views/' . $view . '.php';
    if (!is_file($viewFile)) throw new RuntimeException('View not found: ' . $view);
    ob_start();
    require $viewFile;
    $content = ob_get_clean();
    $layout = $data['layout'] ?? (!empty($data['user']) ? 'dashboard' : 'public');
    if (!in_array($layout, ['public', 'auth', 'dashboard'], true)) throw new RuntimeException('Invalid layout.');
    require APP_PATH . '/Views/layouts/' . $layout . '.php';
}
function url(string $route = 'home', array $params = []): string { return 'index.php?' . http_build_query(array_merge(['r' => $route], $params)); }
function asset(string $path): string { return 'assets/' . ltrim($path, '/'); }
function redirect(string $route = 'home', array $params = []): never { header('Location: ' . url($route, $params)); exit; }
function isPost(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function flash(string $type, string $message): void { $_SESSION['flashes'][] = ['type' => $type, 'message' => $message]; }
function flashes(): array { $items = $_SESSION['flashes'] ?? []; unset($_SESSION['flashes']); return $items; }
function csrfToken(): string { if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); return $_SESSION['csrf_token']; }
function csrfField(): string { return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">'; }
function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (is_string($token) && hash_equals(csrfToken(), $token)) return;
    http_response_code(419);
    exit('Your session expired. Please go back, refresh the page, and try again.');
}
function formatDate(?string $date, string $format = 'd M Y'): string
{
    if (!$date) return '—';
    $timestamp = strtotime($date);
    return $timestamp ? date($format, $timestamp) : (string) $date;
}
function formatDateTime(?string $date): string { return $date ? formatDate($date, 'd M Y, h:i A') : '—'; }
function campusExcerpt(string $text, int $start, int $length, string $trim = '…'): string
{
    if (function_exists('mb_strimwidth')) return mb_strimwidth($text, $start, $length, $trim, 'UTF-8');
    $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if ($characters === false) return substr($text, $start, $length);
    $slice = implode('', array_slice($characters, $start, $length));
    return $slice . (count($characters) > $start + $length ? $trim : '');
}
function dateTimeLocal(?string $date): string { return $date ? date('Y-m-d\TH:i', strtotime($date)) : ''; }
function old(string $key, array $data, string $default = ''): string { return e($data[$key] ?? $default); }
function validDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
}
function validDateTime(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d\TH:i', $date);
    return $parsed && $parsed->format('Y-m-d\TH:i') === $date;
}
function requiredText(mixed $value, string $label, int $min, int $max): string
{
    $text = trim((string) $value);
    if (strlen($text) < $min || strlen($text) > $max) throw new DomainException($label . ' must be between ' . $min . ' and ' . $max . ' characters.');
    return $text;
}
function validPhone(string $phone): bool { return (bool) preg_match('/^[0-9+ -]{10,20}$/', $phone); }
function initials(string $name): string { $parts = preg_split('/\s+/', trim($name)) ?: []; return strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? '', 0, 1)); }
function csvSafe(mixed $value): string
{
    $text = (string) $value;
    if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) $text = "'" . $text;
    return '"' . str_replace('"', '""', $text) . '"';
}
function setting(string $key, string $default = ''): string
{
    static $settings = null;
    if ($settings === null) {
        try { $settings = array_column(Database::fetchAll('SELECT setting_key, setting_value FROM settings'), 'setting_value', 'setting_key'); }
        catch (Throwable $exception) { $settings = []; }
    }
    return (string) ($settings[$key] ?? $default);
}
function logActivity(string $action, string $description, ?int $userId = null): void
{
    try { Database::insert('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)', [$userId ?? ($_SESSION['user_id'] ?? null), $action, $description, $_SERVER['REMOTE_ADDR'] ?? 'local']); }
    catch (Throwable $exception) { error_log('Activity log failed: ' . $exception->getMessage()); }
}
function notifyUser(int $userId, string $title, string $message, string $type = 'info'): void
{
    Database::insert('INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)', [$userId, $title, $message, $type]);
}
function notifyAdmins(string $title, string $message): void
{
    Database::query('INSERT INTO notifications (user_id, title, message, type) SELECT id, ?, ?, "info" FROM users WHERE role = "admin" AND status = "active"', [$title, $message]);
}
function applicationEvents(int $applicationId): array
{
    return Database::fetchAll('SELECT ev.*, u.name AS changed_by_name FROM application_events ev LEFT JOIN users u ON u.id = ev.changed_by WHERE ev.application_id = ? ORDER BY ev.created_at, ev.id', [$applicationId]);
}
function statusClass(string $status): string
{
    return match ($status) {
        'approved', 'active', 'open', 'hired', 'accepted', 'completed', 'success', 'shortlisted', 'resolved' => 'success',
        'pending', 'applied', 'interview_scheduled', 'offer_pending', 'scheduled', 'draft', 'warning' => 'warning',
        'rejected', 'withdrawn', 'suspended', 'cancelled', 'declined', 'no_show', 'danger' => 'danger',
        'interviewed', 'in_progress', 'info', 'remote' => 'info',
        'closed', 'offer_declined' => 'neutral',
        default => 'neutral',
    };
}
function statusLabel(string $status): string { return ucwords(str_replace('_', ' ', $status)); }
function badge(string $status): string { return '<span class="badge badge-' . e(statusClass($status)) . '"><span></span>' . e(statusLabel($status)) . '</span>'; }
function roleLabel(string $role): string { return match ($role) { 'admin' => 'Placement administrator', 'recruiter' => 'Recruiter', default => 'Student' }; }
function jobTypeLabel(string $type): string { return $type === 'internship' ? 'Internship' : 'Full time'; }
function workModeLabel(string $mode): string { return ucfirst($mode); }
function branchList(string $branches): array { return array_values(array_filter(array_map('trim', explode(',', $branches)))); }
function salaryRange(?string $minimum, ?string $maximum): string
{
    if ($minimum === null || $maximum === null) return 'Not disclosed';
    $format = static fn(string $value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    return '₹' . $format($minimum) . '–' . $format($maximum) . ' LPA';
}
function icon(string $name, int $size = 20): string
{
    $paths = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10M9 20v-6h6v6"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V4h8v3M3 12h18M10 12v2h4v-2"/>',
        'graduation' => '<path d="m2 9 10-5 10 5-10 5L2 9Z"/><path d="M6 11v5c3 2 9 2 12 0v-5M22 9v6"/>',
        'building' => '<path d="M4 21V4h11v17M15 9h5v12M8 8h3M8 12h3M8 16h3M2 21h20"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'download' => '<path d="M12 3v12m-5-5 5 5 5-5M5 21h14"/>',
        'upload' => '<path d="M12 16V4m-5 5 5-5 5 5M5 20h14"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.69 2.8a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27 2.11a2 2 0 0 1-.45 2.11L19.91 21a2 2 0 0 1 2.09-4.1Z"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 2 8 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06a1.7 1.7 0 0 0-1.88-.34 1.7 1.7 0 0 0-1.03 1.56V20h-4v-.09A1.7 1.7 0 0 0 8.94 18.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.57 15 1.7 1.7 0 0 0 3 14H2v-4h.09A1.7 1.7 0 0 0 4.6 8.94a1.7 1.7 0 0 0-.34-1.88L4.2 7l2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.57 1.7 1.7 0 0 0 10 3V2h4v.09a1.7 1.7 0 0 0 1.06 1.51 1.7 1.7 0 0 0 1.88-.34L19.8 4.2 22.6 7l-.06.06a1.7 1.7 0 0 0-.34 1.88A1.7 1.7 0 0 0 23 10h.09v4H23a1.7 1.7 0 0 0-1.6 1Z"/>',
        'logout' => '<path d="M10 17l5-5-5-5M15 12H3M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/>',
        'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/>',
        'map' => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'filter' => '<path d="M4 5h16l-6 7v6l-4 2v-8Z"/>',
        'star' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z"/>',
    ];
    $path = $paths[$name] ?? $paths['info'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}
