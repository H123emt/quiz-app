<?php
/**
 * Instructor Analytics Dashboard (Chart.js)
 * Shows class average, pass rate, completion rate, question difficulty index,
 * distractor analysis, and flags questions with <20% or >90% correct as "review".
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');
$pdo = getDB();

$qzStmt = $pdo->prepare('SELECT id, title, pass_percentage FROM quizzes WHERE created_by = ? ORDER BY created_at DESC');
$qzStmt->execute([(int) $user['id']]);
$myQuizzes = $qzStmt->fetchAll();

$quizId = (int) ($_GET['quiz_id'] ?? ($myQuizzes[0]['id'] ?? 0));
$selectedQuiz = null;
foreach ($myQuizzes as $qz) {
    if ((int) $qz['id'] === $quizId) {
        $selectedQuiz = $qz;
        break;
    }
}

$summary = [
    'total_started'   => 0,
    'completed'       => 0,
    'completion_rate' => 0.0,
    'avg_pct'         => 0.0,
    'pass_rate'       => 0.0,
];
$questionStats = [];

if ($selectedQuiz) {
    $aStmt = $pdo->prepare('SELECT status, score, total_marks FROM attempts WHERE quiz_id = ?');
    $aStmt->execute([$quizId]);
    $attempts = $aStmt->fetchAll();

    $summary['total_started'] = count($attempts);
    $sumPct = 0.0;
    $passedCount = 0;

    foreach ($attempts as $att) {
        if ($att['status'] !== 'in_progress') {
            $summary['completed']++;
            $pct = ((float) $att['total_marks'] > 0)
                ? (((float) $att['score'] / (float) $att['total_marks']) * 100.0)
                : 0.0;
            $sumPct += $pct;
            if ($pct >= (float) $selectedQuiz['pass_percentage']) {
                $passedCount++;
            }
        }
    }

    if ($summary['total_started'] > 0) {
        $summary['completion_rate'] = round(($summary['completed'] / $summary['total_started']) * 100, 1);
    }
    if ($summary['completed'] > 0) {
        $summary['avg_pct'] = round($sumPct / $summary['completed'], 1);
        $summary['pass_rate'] = round(($passedCount / $summary['completed']) * 100, 1);
    }

    // Question difficulty index & distractor analysis
    $qStmt = $pdo->prepare('SELECT id, question_text, type FROM questions WHERE quiz_id = ? ORDER BY id ASC');
    $qStmt->execute([$quizId]);
    $questions = $qStmt->fetchAll();

    $ansCountStmt = $pdo->prepare(
        'SELECT COUNT(*) AS total_ans, COALESCE(SUM(ans.is_correct), 0) AS correct_ans
         FROM answers ans
         INNER JOIN attempts att ON ans.attempt_id = att.id
         WHERE ans.question_id = ? AND att.status != "in_progress"'
    );

    $distractorStmt = $pdo->prepare(
        'SELECT o.option_text, COUNT(*) AS pick_count
         FROM answers ans
         INNER JOIN attempts att ON ans.attempt_id = att.id
         INNER JOIN options o ON ans.selected_option_id = o.id
         WHERE ans.question_id = ? AND att.status != "in_progress" AND o.is_correct = 0
         GROUP BY o.id, o.option_text
         ORDER BY pick_count DESC
         LIMIT 1'
    );

    foreach ($questions as $idx => $q) {
        $qId = (int) $q['id'];
        $ansCountStmt->execute([$qId]);
        $row = $ansCountStmt->fetch();
        $totalAns = (int) ($row['total_ans'] ?? 0);
        $correctAns = (int) ($row['correct_ans'] ?? 0);
        $diffIndex = $totalAns > 0 ? round(($correctAns / $totalAns) * 100, 1) : null;

        $distractorStmt->execute([$qId]);
        $dist = $distractorStmt->fetch();

        $flag = '';
        if ($diffIndex !== null && ($diffIndex < 20.0 || $diffIndex > 90.0)) {
            $flag = 'review';
        }

        $questionStats[] = [
            'label'             => 'Q' . ($idx + 1),
            'question_text'     => $q['question_text'],
            'type'              => $q['type'],
            'responses'         => $totalAns,
            'correct_pct'       => $diffIndex,
            'top_distractor'    => $dist ? ($dist['option_text'] . ' (' . $dist['pick_count'] . ')') : '—',
            'flag'              => $flag,
        ];
    }
}

$useChartJs = true;
$pageTitle = 'Quiz Analytics';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Quiz Analytics</h1>
        <p class="text-muted">Performance metrics, difficulty index, and distractor analysis.</p>
    </div>
    <a href="<?= e(url('instructor/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
</div>

<?php if (empty($myQuizzes)): ?>
    <div class="card"><p class="text-muted">No quizzes found.</p></div>
<?php else: ?>
    <div class="card mb-2">
        <form method="GET" class="inline-filter">
            <label for="quiz_id"><strong>Select Quiz:</strong></label>
            <select name="quiz_id" id="quiz_id" onchange="this.form.submit()">
                <?php foreach ($myQuizzes as $qz): ?>
                    <option value="<?= (int) $qz['id'] ?>" <?= (int) $qz['id'] === $quizId ? 'selected' : '' ?>>
                        <?= e($qz['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Class Average</div>
            <div class="stat-value"><?= e($summary['avg_pct']) ?>%</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pass Rate</div>
            <div class="stat-value"><?= e($summary['pass_rate']) ?>%</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Completion Rate</div>
            <div class="stat-value"><?= e($summary['completion_rate']) ?>%</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Completed Attempts</div>
            <div class="stat-value"><?= (int) $summary['completed'] ?></div>
        </div>
    </div>

    <div class="card mb-2">
        <h2>Question Difficulty Index (% Correct)</h2>
        <canvas id="difficultyChart" height="100"></canvas>
    </div>

    <div class="card">
        <h2>Item &amp; Distractor Analysis</h2>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Question</th>
                        <th>Type</th>
                        <th>Responses</th>
                        <th>% Correct</th>
                        <th>Top Distractor</th>
                        <th>Flag</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($questionStats as $qs): ?>
                    <tr>
                        <td><strong><?= e($qs['label']) ?></strong></td>
                        <td><?= e(mb_strimwidth($qs['question_text'], 0, 80, '...')) ?></td>
                        <td><?= e($qs['type']) ?></td>
                        <td><?= (int) $qs['responses'] ?></td>
                        <td><?= $qs['correct_pct'] !== null ? e($qs['correct_pct']) . '%' : 'N/A' ?></td>
                        <td><?= e($qs['top_distractor']) ?></td>
                        <td>
                            <?php if ($qs['flag'] === 'review'): ?>
                                <span class="badge badge-warning">Review</span>
                            <?php else: ?>
                                <span class="badge badge-success">OK</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
    const ctx = document.getElementById('difficultyChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode(array_column($questionStats, 'label')) ?>,
                datasets: [{
                    label: '% Correct',
                    data: <?= json_encode(array_map(fn($r) => $r['correct_pct'] ?? 0, $questionStats)) ?>,
                    backgroundColor: <?= json_encode(array_map(
                        fn($r) => $r['flag'] === 'review' ? 'rgba(245, 158, 11, 0.75)' : 'rgba(37, 99, 235, 0.75)',
                        $questionStats
                    )) ?>,
                    borderRadius: 6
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
