<?php
/**
 * Authentication & Role-Based Access Control
 * Handles session initialization, 30-minute inactivity timeout, rate limiting, and role guards.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';

/**
 * Starts a secure PHP session and enforces the 30-minute inactivity timeout.
 */
function initSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    // Enforce inactivity timeout
    if (!empty($_SESSION['user_id']) && isset($_SESSION['last_activity'])) {
        if ((time() - (int) $_SESSION['last_activity']) > SESSION_TIMEOUT_SECONDS) {
            $uid = (int) $_SESSION['user_id'];
            logAudit($uid, 'session_timeout', 'users', $uid);
            session_unset();
            session_destroy();
            session_start();
            setFlash('warning', 'Your session expired after 30 minutes of inactivity. Please log in again.');
            redirect('login.php');
        }
    }

    if (!empty($_SESSION['user_id'])) {
        $_SESSION['last_activity'] = time();
    }
}

initSession();

/**
 * Returns the currently logged-in user array or null.
 */
function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $cachedUser = null;
    if ($cachedUser !== null && (int) $cachedUser['id'] === (int) $_SESSION['user_id']) {
        return $cachedUser;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT id, name, email, role, is_active, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        session_unset();
        session_destroy();
        return null;
    }

    $cachedUser = $user;
    return $user;
}

/**
 * Requires a logged-in user; redirects to login if unauthenticated.
 */
function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        setFlash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
    return $user;
}

/**
 * Requires the logged-in user to have one of the allowed roles.
 */
function requireRole(string|array $roles): array
{
    $user = requireLogin();
    $allowed = is_array($roles) ? $roles : [$roles];
    if (!in_array($user['role'], $allowed, true)) {
        http_response_code(403);
        exit('Access denied: insufficient permissions.');
    }
    return $user;
}

/**
 * Redirects a user to their role-specific dashboard.
 */
function redirectByRole(string $role): never
{
    match ($role) {
        'admin'      => redirect('admin/dashboard.php'),
        'instructor' => redirect('instructor/dashboard.php'),
        default      => redirect('student/dashboard.php'),
    };
}

/**
 * Checks if login is currently rate-limited for the given email + IP.
 */
function isLoginRateLimited(string $email): bool
{
    $pdo = getDB();
    $ip = getClientIp();
    $cutoff = date('Y-m-d H:i:s', time() - LOGIN_LOCKOUT_SECONDS);

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE (email = ? OR ip_address = ?) AND attempted_at >= ?'
    );
    $stmt->execute([$email, $ip, $cutoff]);
    return (int) $stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
}

/**
 * Records a failed login attempt for rate limiting.
 */
function recordFailedLogin(string $email): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)');
    $stmt->execute([$email, getClientIp()]);
}

/**
 * Clears failed login attempts on successful login.
 */
function clearFailedLogins(string $email): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?');
    $stmt->execute([$email, getClientIp()]);
}
