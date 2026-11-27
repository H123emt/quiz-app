<?php
/**
 * Student My Results History & Trend Chart
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('student');
$pdo = getDB();

$stmt = $pdo->prepare(
    'SELECT a.*, q.title AS quiz_title, q.pass_percentage
     FROM attempts a
     INNER JOIN quizzes q ON a.quiz_id = q.id
     WHERE a.student_id = ? AND a.status != "in_progress"
     ORDER BY a.submitted_at DESC'
);
$stmt->execute([(int) $user['id']]);
$attempts = $stmt->fetchAll();

$chartLabels = [];
$chartScores = [];
foreach (array_reverse($attempts) as $att) {
    $chartLabels[] = $att['quiz_title'] . ' (#' . $att['attempt_no'] . ')';
    $chartScores[] = (float) $att['total_marks'] > 0
        ? round(((float) $att['score'] / (float) $att['total_marks']) * 100, 1)
        : 0.0;
}

$useChartJs = true;
$pageTitle = 'My Results';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>My Results</h1>
        <p class="text-muted">Track your quiz performance and score progression over time.</p>
    </div>
    <a href="<?= e(url('student/dashboard.php')) ?>" class="btn btn-outline">Available Quizzes</a>
</div>

<?php if (!empty($attempts)): ?>
    <div class="card mb-2">
        <h2>Performance Trend (%)</h2>
        <canvas id="trendChart" height="90"></canvas>
    </div>
<?php endif; ?>

<div class="card">
    <h2>Attempt History</h2>
    <?php if (empty($attempts)): ?>
        <p class="text-muted">You have not completed any quizzes yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Quiz</th>
                        <th>Attempt #</th>
                        <th>Score</th>
                        <th>%</th>
                        <th>Outcome</th>
                        <th>Time</th>
                        <th>Submitted</th>
                        <th>Actions</th>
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
                        <td><strong><?= e($att['quiz_title']) ?></strong></td>
                        <td>#<?= (int) $att['attempt_no'] ?></td>
                        <td><?= e($att['score']) ?> / <?= e($att['total_marks']) ?></td>
                        <td><?= e($pct) ?>%</td>
                        <td>
                            <span class="badge <?= $passed ? 'badge-success' : 'badge-danger' ?>">
                                <?= $passed ? 'PASS' : 'FAIL' ?>
                            </span>
                        </td>
                        <td><?= e(formatDuration((int) $att['time_spent_seconds'])) ?></td>
                        <td class="text-small"><?= e($att['submitted_at']) ?></td>
                        <td>
                            <a href="<?= e(url('student/result.php?attempt_id=' . (int) $att['id'])) ?>" class="btn btn-xs btn-outline">Review</a>
                            <a href="<?= e(url('student/download_pdf.php?attempt_id=' . (int) $att['id'])) ?>" class="btn btn-xs btn-primary">PDF</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($attempts)): ?>
<script>
const tCtx = document.getElementById('trendChart');
if (tCtx) {
    new Chart(tCtx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Score %',
                data: <?= json_encode($chartScores) ?>,
                borderColor: '#2563eb',
                backgroundColor: 'rgba(37, 99, 235, 0.15)',
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true, max: 100 } }
        }
    });
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
