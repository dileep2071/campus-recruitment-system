<?php
declare(strict_types=1);

final class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;
        $user = Database::fetchOne('SELECT id, name, email, phone, role, status, created_at FROM users WHERE id = ? LIMIT 1', [(int) $_SESSION['user_id']]);
        if (!$user || $user['status'] !== 'active') {
            self::logout();
            return null;
        }
        return $user;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if (!$user) {
            flash('warning', 'Sign in to open your CampusConnect workspace.');
            redirect('login');
        }
        return $user;
    }

    public static function requireRole(string $role): array
    {
        $user = self::requireLogin();
        if ($user['role'] !== $role) {
            http_response_code(403);
            render('errors/403', ['user' => $user, 'pageTitle' => 'Access denied']);
            exit;
        }
        return $user;
    }

    public static function homeRoute(array $user): string
    {
        return 'dashboard';
    }

    public static function attempt(string $email, string $password): array
    {
        $now = time();
        $window = (int) ($_SESSION['login_window'] ?? $now);
        $attempts = (int) ($_SESSION['login_attempts'] ?? 0);
        if ($now - $window > 900) { $window = $now; $attempts = 0; }
        if ($attempts >= 5) return ['success' => false, 'message' => 'Too many login attempts. Try again in 15 minutes.'];
        $user = Database::fetchOne('SELECT * FROM users WHERE email = ? LIMIT 1', [$email]);
        if (!$user || !password_verify($password, $user['password'])) {
            $_SESSION['login_window'] = $window;
            $_SESSION['login_attempts'] = $attempts + 1;
            logActivity('login_failed', 'Invalid login attempt for ' . $email, $user['id'] ?? null);
            return ['success' => false, 'message' => 'The email or password is incorrect.'];
        }
        if ($user['status'] === 'pending') return ['success' => false, 'message' => 'This recruiter profile is awaiting placement-office approval.'];
        if ($user['status'] === 'rejected') return ['success' => false, 'message' => 'This profile was not approved. Contact the placement office.'];
        if ($user['status'] !== 'active') return ['success' => false, 'message' => 'This profile is suspended. Contact the placement office.'];
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['role'] = $user['role'];
        unset($_SESSION['login_attempts'], $_SESSION['login_window']);
        logActivity('login', 'User signed in', (int) $user['id']);
        return ['success' => true, 'user' => $user];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    }
}
