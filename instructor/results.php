<?php
/**
 * Instructor Results Viewer
 * Displays student attempts for the instructor's quizzes with CSV export.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');
$pdo = getDB();

$qzStmt = $pdo->prepare('SELECT id, title FROM quizzes WHERE created_by = ? ORDER BY created_at DESC');
$qzStmt->execute([(int) $user['id']]);
$myQuizzes = $qzStmt->fetchAll();

$quizId = (int) ($_GET['quiz_id'] ?? 0);

$sql = 'SELECT a.*, u.name AS student_name, u.email AS student_email, q.title AS quiz_title, q.pass_percentage
        FROM attempts a
        INNER JOIN quizzes q ON a.quiz_id = q.id
        INNER JOIN users u ON a.student_id = u.id
        WHERE q.created_by = ? AND a.status != "in_progress"';
$params = [(int) $user['id']];

if ($quizId > 0) {
    $sql .= ' AND q.id = ?';
    $params[] = $quizId;
}
$sql .= ' ORDER BY a.submitted_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$attempts = $stmt->fetchAll();

$pageTitle = 'Student Results';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Student Results</h1>
        <p class="text-muted">Review submissions and export gradebooks to CSV.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('instructor/export_csv.php?quiz_id=' . $quizId)) ?>" class="btn btn-primary">Export CSV</a>
        <a href="<?= e(url('instructor/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
    </div>
</div>

<div class="card mb-2">
    <form method="GET" class="inline-filter">
        <label for="quiz_id"><strong>Filter by Quiz:</strong></label>
        <select name="quiz_id" id="quiz_id" onchange="this.form.submit()">
            <option value="0">All My Quizzes</option>
            <?php foreach ($myQuizzes as $qz): ?>
                <option value="<?= (int) $qz['id'] ?>" <?= (int) $qz['id'] === $quizId ? 'selected' : '' ?>>
                    <?= e($qz['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="card">
    <?php if (empty($attempts)): ?>
        <p class="text-muted">No completed attempts yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Quiz</th>
                        <th>Score</th>
                        <th>%</th>
                        <th>Result</th>
                        <th>Time Spent</th>
                        <th>Tab Switches</th>
                        <th>Status</th>
                        <th>Submitted</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($attempts as $att): ?>
                    <?php
                    $pct = (float) $att['total_marks'] > 0
                        ? round(((float) $att['score'] / (float) $att['total_marks']) * 100, 1)
                        : 0.0;
                    $passed = $pct >= (float) $att['pass_percentage'];
                    ?>
                    <tr>
                        <td>
                            <strong><?= e($att['student_name']) ?></strong><br>
                            <small class="text-muted"><?= e($att['student_email']) ?></small>
                        </td>
                        <td><?= e($att['quiz_title']) ?></td>
                        <td><?= e($att['score']) ?> / <?= e($att['total_marks']) ?></td>
                        <td><?= e($pct) ?>%</td>
                        <td>
                            <span class="badge <?= $passed ? 'badge-success' : 'badge-danger' ?>">
                                <?= $passed ? 'PASS' : 'FAIL' ?>
                            </span>
                        </td>
                        <td><?= e(formatDuration((int) $att['time_spent_seconds'])) ?></td>
                        <td>
                            <span class="badge <?= (int) $att['tab_switches'] > 2 ? 'badge-warning' : 'badge-secondary' ?>">
                                <?= (int) $att['tab_switches'] ?>
                            </span>
                        </td>
                        <td><?= e($att['status']) ?></td>
                        <td class="text-small"><?= e($att['submitted_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
