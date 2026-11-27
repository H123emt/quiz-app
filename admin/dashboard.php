<?php
/**
 * Admin Dashboard
 * System-wide overview of users, quizzes, attempts, and pending question reports.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('admin');
$pdo = getDB();

$counts = [
    'users'           => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'quizzes'         => (int) $pdo->query('SELECT COUNT(*) FROM quizzes')->fetchColumn(),
    'attempts'        => (int) $pdo->query('SELECT COUNT(*) FROM attempts WHERE status != "in_progress"')->fetchColumn(),
    'pending_reports' => (int) $pdo->query('SELECT COUNT(*) FROM question_reports WHERE status = "pending"')->fetchColumn(),
];

$recentAttempts = $pdo->query(
    'SELECT a.*, u.name AS student_name, q.title AS quiz_title
     FROM attempts a
     INNER JOIN users u ON a.student_id = u.id
     INNER JOIN quizzes q ON a.quiz_id = q.id
     ORDER BY a.started_at DESC
     LIMIT 10'
)->fetchAll();

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Admin Dashboard</h1>
        <p class="text-muted">System-wide governance, user management, and integrity monitoring.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('admin/manage_users.php')) ?>" class="btn btn-primary">Manage Users</a>
        <a href="<?= e(url('admin/reported_questions.php')) ?>" class="btn btn-outline">Reports (<?= $counts['pending_reports'] ?>)</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Users</div>
        <div class="stat-value"><?= $counts['users'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Quizzes</div>
        <div class="stat-value"><?= $counts['quizzes'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Completed Attempts</div>
        <div class="stat-value"><?= $counts['attempts'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Pending Reports</div>
        <div class="stat-value"><?= $counts['pending_reports'] ?></div>
    </div>
</div>

<div class="card">
    <h2>Recent Quiz Attempts</h2>
    <?php if (empty($recentAttempts)): ?>
        <p class="text-muted">No quiz attempts recorded yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student</th>
                        <th>Quiz</th>
                        <th>Score</th>
                        <th>Status</th>
                        <th>Tab Switches</th>
                        <th>Started At</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recentAttempts as $att): ?>
                    <tr>
                        <td>#<?= (int) $att['id'] ?></td>
                        <td><?= e($att['student_name']) ?></td>
                        <td><?= e($att['quiz_title']) ?></td>
                        <td><?= e($att['score']) ?> / <?= e($att['total_marks']) ?></td>
                        <td><span class="badge badge-secondary"><?= e($att['status']) ?></span></td>
                        <td><?= (int) $att['tab_switches'] ?></td>
                        <td class="text-small"><?= e($att['started_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
