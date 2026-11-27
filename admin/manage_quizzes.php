<?php
/**
 * Admin Manage Quizzes & View All Attempts
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('admin');
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $quizId = (int) ($_POST['quiz_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($quizId > 0) {
        if ($action === 'toggle_publish') {
            $pdo->prepare('UPDATE quizzes SET is_published = 1 - is_published WHERE id = ?')->execute([$quizId]);
            logAudit((int) $user['id'], 'admin_quiz_toggle_publish', 'quizzes', $quizId);
            setFlash('success', 'Quiz publish status updated.');
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM quizzes WHERE id = ?')->execute([$quizId]);
            logAudit((int) $user['id'], 'admin_quiz_deleted', 'quizzes', $quizId);
            setFlash('success', 'Quiz deleted.');
        }
    }
    redirect('admin/manage_quizzes.php');
}

$quizzes = $pdo->query(
    'SELECT qz.*, u.name AS instructor_name,
        (SELECT COUNT(*) FROM attempts a WHERE a.quiz_id = qz.id) AS total_attempts
     FROM quizzes qz
     INNER JOIN users u ON qz.created_by = u.id
     ORDER BY qz.created_at DESC'
)->fetchAll();

$attempts = $pdo->query(
    'SELECT a.*, u.name AS student_name, q.title AS quiz_title
     FROM attempts a
     INNER JOIN users u ON a.student_id = u.id
     INNER JOIN quizzes q ON a.quiz_id = q.id
     ORDER BY a.started_at DESC
     LIMIT 50'
)->fetchAll();

$pageTitle = 'Manage Quizzes';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>All Quizzes &amp; Attempts</h1>
    <a href="<?= e(url('admin/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
</div>

<div class="card mb-2">
    <h2>All Quizzes</h2>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Instructor</th>
                    <th>Questions</th>
                    <th>Duration</th>
                    <th>Status</th>
                    <th>Attempts</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($quizzes as $qz): ?>
                <tr>
                    <td>#<?= (int) $qz['id'] ?></td>
                    <td><strong><?= e($qz['title']) ?></strong></td>
                    <td><?= e($qz['instructor_name']) ?></td>
                    <td><?= (int) $qz['total_questions'] ?></td>
                    <td><?= (int) $qz['duration_minutes'] ?> min</td>
                    <td>
                        <span class="badge <?= (int) $qz['is_published'] === 1 ? 'badge-success' : 'badge-secondary' ?>">
                            <?= (int) $qz['is_published'] === 1 ? 'Published' : 'Draft' ?>
                        </span>
                    </td>
                    <td><?= (int) $qz['total_attempts'] ?></td>
                    <td>
                        <form method="POST" class="inline-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="quiz_id" value="<?= (int) $qz['id'] ?>">
                            <input type="hidden" name="action" value="toggle_publish">
                            <button type="submit" class="btn btn-xs btn-warning">Toggle Publish</button>
                        </form>
                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete this quiz permanently?');">
                            <?= csrfField() ?>
                            <input type="hidden" name="quiz_id" value="<?= (int) $qz['id'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Latest 50 Attempts</h2>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Attempt</th>
                    <th>Student</th>
                    <th>Quiz</th>
                    <th>Score</th>
                    <th>Status</th>
                    <th>Time Spent</th>
                    <th>Tab Switches</th>
                    <th>Submitted</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($attempts as $att): ?>
                <tr>
                    <td>#<?= (int) $att['id'] ?></td>
                    <td><?= e($att['student_name']) ?></td>
                    <td><?= e($att['quiz_title']) ?></td>
                    <td><?= e($att['score']) ?> / <?= e($att['total_marks']) ?></td>
                    <td><?= e($att['status']) ?></td>
                    <td><?= e(formatDuration((int) $att['time_spent_seconds'])) ?></td>
                    <td><?= (int) $att['tab_switches'] ?></td>
                    <td class="text-small"><?= e($att['submitted_at'] ?? 'In progress') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
