<?php
/**
 * Landing / Role Redirect Entry Point
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
if ($user) {
    redirectByRole($user['role']);
}

redirect('login.php');
