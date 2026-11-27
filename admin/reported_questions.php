<?php
/**
 * Admin Reported Questions Queue
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('admin');
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $reportId = (int) ($_POST['report_id'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');
    if ($reportId > 0 && in_array($status, ['pending', 'reviewed', 'resolved', 'dismissed'], true)) {
        $pdo->prepare('UPDATE question_reports SET status = ? WHERE id = ?')->execute([$status, $reportId]);
        logAudit((int) $user['id'], 'report_status_' . $status, 'question_reports', $reportId);
        setFlash('success', 'Report status updated.');
    }
    redirect('admin/reported_questions.php');
}

$reports = $pdo->query(
    'SELECT r.*, q.question_text, qz.title AS quiz_title, u.name AS reporter_name
     FROM question_reports r
     INNER JOIN questions q ON r.question_id = q.id
     INNER JOIN quizzes qz ON q.quiz_id = qz.id
     INNER JOIN users u ON r.reported_by = u.id
     ORDER BY FIELD(r.status, "pending", "reviewed", "resolved", "dismissed"), r.created_at DESC'
)->fetchAll();

$pageTitle = 'Reported Questions';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Reported Questions Queue</h1>
    <a href="<?= e(url('admin/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
</div>

<div class="card">
    <?php if (empty($reports)): ?>
        <p class="text-muted">No reported questions.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Quiz</th>
                        <th>Question</th>
                        <th>Reported By</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Update</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($reports as $rep): ?>
                    <tr>
                        <td>#<?= (int) $rep['id'] ?></td>
                        <td><?= e($rep['quiz_title']) ?></td>
                        <td><?= e(mb_strimwidth($rep['question_text'], 0, 80, '...')) ?></td>
                        <td><?= e($rep['reporter_name']) ?></td>
                        <td><?= e($rep['reason']) ?></td>
                        <td><span class="badge badge-secondary"><?= e($rep['status']) ?></span></td>
                        <td>
                            <form method="POST" class="inline-form">
                                <?= csrfField() ?>
                                <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                                <select name="status" onchange="this.form.submit()">
                                    <?php foreach (['pending', 'reviewed', 'resolved', 'dismissed'] as $st): ?>
                                        <option value="<?= $st ?>" <?= $rep['status'] === $st ? 'selected' : '' ?>>
                                            <?= ucfirst($st) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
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
