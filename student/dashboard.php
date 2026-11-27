<?php
/**
 * Student Dashboard
 * Lists available quizzes within their active schedule window and unread notifications.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('student');
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_read') {
    requireCsrf();
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([(int) $user['id']]);
    redirect('student/dashboard.php');
}

// Fetch unread notifications
$nStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 5');
$nStmt->execute([(int) $user['id']]);
$notifications = $nStmt->fetchAll();

// Fetch published quizzes within active schedule window
$qStmt = $pdo->prepare(
    'SELECT qz.*, u.name AS instructor_name,
        (SELECT COUNT(*) FROM attempts a WHERE a.quiz_id = qz.id AND a.student_id = ? AND a.status != "in_progress") AS completed_attempts,
        (SELECT id FROM attempts a WHERE a.quiz_id = qz.id AND a.student_id = ? AND a.status = "in_progress" ORDER BY a.id DESC LIMIT 1) AS active_attempt_id
     FROM quizzes qz
     INNER JOIN users u ON qz.created_by = u.id
     WHERE qz.is_published = 1
       AND qz.total_questions > 0
       AND (qz.start_at IS NULL OR qz.start_at <= NOW())
       AND (qz.end_at IS NULL OR qz.end_at >= NOW())
     ORDER BY qz.created_at DESC'
);
$qStmt->execute([(int) $user['id'], (int) $user['id']]);
$quizzes = $qStmt->fetchAll();

$pageTitle = 'Available Quizzes';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Available Quizzes</h1>
        <p class="text-muted">Select an open quiz below to begin or resume your attempt.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('student/my_results.php')) ?>" class="btn btn-outline">My Results</a>
        <a href="<?= e(url('student/leaderboard.php')) ?>" class="btn btn-outline">Leaderboard</a>
    </div>
</div>

<?php if (!empty($notifications)): ?>
    <div class="card mb-2 notif-card">
        <div class="notif-header">
            <strong>Notifications</strong>
            <form method="POST" class="inline-form">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="mark_read">
                <button type="submit" class="btn btn-xs btn-outline">Mark all read</button>
            </form>
        </div>
        <ul class="notif-list">
            <?php foreach ($notifications as $n): ?>
                <li><?= e($n['message']) ?> <small class="text-muted">(<?= e($n['created_at']) ?>)</small></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if (empty($quizzes)): ?>
    <div class="card">
        <p class="text-muted">No quizzes are currently open. Check back later!</p>
    </div>
<?php else: ?>
    <div class="quiz-grid">
        <?php foreach ($quizzes as $qz): ?>
            <div class="card quiz-card">
                <h3><?= e($qz['title']) ?></h3>
                <p class="text-muted text-small"><?= e($qz['description'] ?: 'No description provided.') ?></p>
                <div class="meta-pills">
                    <span class="badge badge-primary"><?= (int) $qz['total_questions'] ?> Questions</span>
                    <span class="badge badge-secondary"><?= (int) $qz['duration_minutes'] ?> Minutes</span>
                    <span class="badge badge-secondary">Pass: <?= e(number_format((float) $qz['pass_percentage'], 0)) ?>%</span>
                </div>
                <p class="text-small text-muted mt-1">
                    Instructor: <?= e($qz['instructor_name']) ?><br>
                    Previous Attempts: <?= (int) $qz['completed_attempts'] ?>
                </p>
                <?php if (!empty($qz['active_attempt_id'])): ?>
                    <a href="<?= e(url('student/take_quiz.php?quiz_id=' . (int) $qz['id'])) ?>" class="btn btn-warning btn-block">Resume Attempt</a>
                <?php else: ?>
                    <a href="<?= e(url('student/take_quiz.php?quiz_id=' . (int) $qz['id'])) ?>" class="btn btn-primary btn-block">Start Quiz</a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
