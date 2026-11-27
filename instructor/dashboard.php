<?php
/**
 * Instructor Dashboard
 * Lists quizzes created by the instructor with publish/unpublish and delete actions.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $quizId = (int) ($_POST['quiz_id'] ?? 0);

    if ($quizId > 0) {
        $chk = $pdo->prepare('SELECT id, is_published, title FROM quizzes WHERE id = ? AND created_by = ? LIMIT 1');
        $chk->execute([$quizId, (int) $user['id']]);
        $quiz = $chk->fetch();

        if ($quiz) {
            if ($action === 'toggle_publish') {
                $newState = (int) $quiz['is_published'] === 1 ? 0 : 1;
                $pdo->prepare('UPDATE quizzes SET is_published = ? WHERE id = ?')->execute([$newState, $quizId]);
                logAudit((int) $user['id'], $newState ? 'quiz_published' : 'quiz_unpublished', 'quizzes', $quizId);
                setFlash('success', 'Quiz "' . $quiz['title'] . '" ' . ($newState ? 'published' : 'unpublished') . '.');
            } elseif ($action === 'delete') {
                $pdo->prepare('DELETE FROM quizzes WHERE id = ?')->execute([$quizId]);
                logAudit((int) $user['id'], 'quiz_deleted', 'quizzes', $quizId);
                setFlash('success', 'Quiz "' . $quiz['title'] . '" deleted.');
            }
        }
    }
    redirect('instructor/dashboard.php');
}

// Fetch summary stats
$statsStmt = $pdo->prepare(
    'SELECT
        COUNT(DISTINCT qz.id) AS total_quizzes,
        COALESCE(SUM(qz.is_published), 0) AS published_quizzes,
        (SELECT COUNT(*) FROM attempts a INNER JOIN quizzes q2 ON a.quiz_id = q2.id WHERE q2.created_by = ? AND a.status != "in_progress") AS total_attempts
     FROM quizzes qz
     WHERE qz.created_by = ?'
);
$statsStmt->execute([(int) $user['id'], (int) $user['id']]);
$stats = $statsStmt->fetch();

$quizzesStmt = $pdo->prepare(
    'SELECT qz.*,
        (SELECT COUNT(*) FROM attempts a WHERE a.quiz_id = qz.id AND a.status != "in_progress") AS attempt_count
     FROM quizzes qz
     WHERE qz.created_by = ?
     ORDER BY qz.created_at DESC'
);
$quizzesStmt->execute([(int) $user['id']]);
$quizzes = $quizzesStmt->fetchAll();

$pageTitle = 'Instructor Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Instructor Dashboard</h1>
        <p class="text-muted">Manage your quizzes, question banks, and student analytics.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('instructor/create_quiz.php')) ?>" class="btn btn-primary">+ Create Quiz</a>
        <a href="<?= e(url('instructor/import_csv.php')) ?>" class="btn btn-outline">Bulk CSV Import</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">My Quizzes</div>
        <div class="stat-value"><?= (int) ($stats['total_quizzes'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Published</div>
        <div class="stat-value"><?= (int) ($stats['published_quizzes'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Completed Attempts</div>
        <div class="stat-value"><?= (int) ($stats['total_attempts'] ?? 0) ?></div>
    </div>
</div>

<div class="card">
    <h2>My Quizzes</h2>
    <?php if (empty($quizzes)): ?>
        <p class="text-muted">You haven't created any quizzes yet. Click <strong>+ Create Quiz</strong> to begin.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Questions</th>
                        <th>Duration</th>
                        <th>Pass %</th>
                        <th>Window</th>
                        <th>Status</th>
                        <th>Attempts</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($quizzes as $qz): ?>
                    <tr>
                        <td><strong><?= e($qz['title']) ?></strong></td>
                        <td><?= (int) $qz['total_questions'] ?></td>
                        <td><?= (int) $qz['duration_minutes'] ?> min</td>
                        <td><?= e(number_format((float) $qz['pass_percentage'], 0)) ?>%</td>
                        <td class="text-small">
                            <?= $qz['start_at'] ? e(date('M d, H:i', strtotime($qz['start_at']))) : 'Anytime' ?>
                            &ndash;
                            <?= $qz['end_at'] ? e(date('M d, H:i', strtotime($qz['end_at']))) : 'No end' ?>
                        </td>
                        <td>
                            <span class="badge <?= (int) $qz['is_published'] === 1 ? 'badge-success' : 'badge-secondary' ?>">
                                <?= (int) $qz['is_published'] === 1 ? 'Published' : 'Draft' ?>
                            </span>
                        </td>
                        <td><?= (int) $qz['attempt_count'] ?></td>
                        <td class="actions-cell">
                            <a href="<?= e(url('instructor/question_bank.php?quiz_id=' . (int) $qz['id'])) ?>" class="btn btn-xs btn-outline">Questions</a>
                            <a href="<?= e(url('instructor/edit_quiz.php?id=' . (int) $qz['id'])) ?>" class="btn btn-xs btn-outline">Edit</a>
                            <a href="<?= e(url('instructor/analytics.php?quiz_id=' . (int) $qz['id'])) ?>" class="btn btn-xs btn-outline">Analytics</a>
                            <form method="POST" class="inline-form">
                                <?= csrfField() ?>
                                <input type="hidden" name="quiz_id" value="<?= (int) $qz['id'] ?>">
                                <input type="hidden" name="action" value="toggle_publish">
                                <button type="submit" class="btn btn-xs <?= (int) $qz['is_published'] === 1 ? 'btn-warning' : 'btn-success' ?>">
                                    <?= (int) $qz['is_published'] === 1 ? 'Unpublish' : 'Publish' ?>
                                </button>
                            </form>
                            <form method="POST" class="inline-form" onsubmit="return confirm('Delete this quiz and all its questions/attempts?');">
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
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
