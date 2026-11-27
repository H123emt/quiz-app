<?php
/**
 * Shared HTML Header & Navigation Bar
 */

declare(strict_types=1);

$user = currentUser();
$pageTitle = $pageTitle ?? APP_NAME;
$flashes = getFlashes();

// Fetch unread notifications count if logged in
$unreadCount = 0;
if ($user) {
    try {
        $nStmt = getDB()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $nStmt->execute([(int) $user['id']]);
        $unreadCount = (int) $nStmt->fetchColumn();
    } catch (Throwable $e) {
        $unreadCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <?php if (!empty($useChartJs)): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <?php endif; ?>
</head>
<body>
<header class="navbar">
    <div class="container nav-inner">
        <a href="<?= e(url('index.php')) ?>" class="brand">
            <span class="brand-badge">Q</span>
            <span><?= e(APP_NAME) ?></span>
        </a>

        <nav class="nav-links">
            <?php if ($user): ?>
                <?php if ($user['role'] === 'admin'): ?>
                    <a href="<?= e(url('admin/dashboard.php')) ?>">Dashboard</a>
                    <a href="<?= e(url('admin/manage_users.php')) ?>">Users</a>
                    <a href="<?= e(url('admin/manage_quizzes.php')) ?>">Quizzes</a>
                    <a href="<?= e(url('admin/reported_questions.php')) ?>">Reports</a>
                    <a href="<?= e(url('admin/audit_log.php')) ?>">Audit Log</a>
                <?php elseif ($user['role'] === 'instructor'): ?>
                    <a href="<?= e(url('instructor/dashboard.php')) ?>">Dashboard</a>
                    <a href="<?= e(url('instructor/create_quiz.php')) ?>">Create Quiz</a>
                    <a href="<?= e(url('instructor/question_bank.php')) ?>">Question Bank</a>
                    <a href="<?= e(url('instructor/analytics.php')) ?>">Analytics</a>
                    <a href="<?= e(url('instructor/results.php')) ?>">Results</a>
                <?php else: ?>
                    <a href="<?= e(url('student/dashboard.php')) ?>">Quizzes</a>
                    <a href="<?= e(url('student/my_results.php')) ?>">My Results</a>
                    <a href="<?= e(url('student/leaderboard.php')) ?>">Leaderboard</a>
                    <a href="<?= e(url('student/profile.php')) ?>">Profile</a>
                <?php endif; ?>
                <span class="nav-user">
                    <?= e($user['name']) ?>
                    <span class="role-pill role-<?= e($user['role']) ?>"><?= e(ucfirst($user['role'])) ?></span>
                    <?php if ($unreadCount > 0): ?>
                        <span class="notif-badge" title="Unread notifications"><?= $unreadCount ?></span>
                    <?php endif; ?>
                </span>
                <a href="<?= e(url('logout.php')) ?>" class="btn btn-sm btn-outline">Logout</a>
            <?php else: ?>
                <a href="<?= e(url('login.php')) ?>">Login</a>
                <a href="<?= e(url('register.php')) ?>" class="btn btn-sm btn-primary">Register</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="container main-content">
    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endforeach; ?>
