<?php
/**
 * User Login Page
 * Includes CSRF protection, rate limiting, password_verify(), session regeneration, and audit logging.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($user = currentUser()) {
    redirectByRole($user['role']);
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } elseif (isLoginRateLimited($email)) {
        $error = 'Too many failed login attempts. Please wait 15 minutes and try again.';
        logAudit(null, 'login_rate_limited', 'users', null);
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role, is_active FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $account = $stmt->fetch();

        if (!$account || !password_verify($password, $account['password_hash'])) {
            recordFailedLogin($email);
            $error = 'Invalid email or password.';
            logAudit($account ? (int) $account['id'] : null, 'login_failed', 'users', $account ? (int) $account['id'] : null);
        } elseif ((int) $account['is_active'] !== 1) {
            $error = 'Your account has been deactivated. Contact an administrator.';
            logAudit((int) $account['id'], 'login_blocked_inactive', 'users', (int) $account['id']);
        } else {
            clearFailedLogins($email);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['id'];
            $_SESSION['role'] = $account['role'];
            $_SESSION['last_activity'] = time();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            logAudit((int) $account['id'], 'login_success', 'users', (int) $account['id']);
            setFlash('success', 'Welcome back, ' . $account['name'] . '!');
            redirectByRole($account['role']);
        }
    }
}

$pageTitle = 'Login';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-wrapper">
    <div class="card auth-card">
        <h1>Sign In</h1>
        <p class="text-muted">Access your quizzes, analytics, or administration panel.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('login.php')) ?>" novalidate>
            <?= csrfField() ?>
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus placeholder="you@example.com">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="••••••••">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Login</button>
        </form>

        <div class="auth-footer">
            New student? <a href="<?= e(url('register.php')) ?>">Create an account</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
