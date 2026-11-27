<?php
/**
 * Logout Endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($user = currentUser()) {
    logAudit((int) $user['id'], 'logout', 'users', (int) $user['id']);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

session_start();
setFlash('info', 'You have been logged out.');
redirect('login.php');
