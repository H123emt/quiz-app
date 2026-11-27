<?php
/**
 * Anonymized Leaderboard (Weekly + All-Time Top 10)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('student');
$pdo = getDB();

$weeklyStmt = $pdo->query(
    'SELECT u.id AS student_id, u.name,
            COUNT(a.id) AS attempts_count,
            ROUND(AVG(CASE WHEN a.total_marks > 0 THEN (a.score / a.total_marks) * 100 ELSE 0 END), 1) AS avg_pct,
            SUM(a.score) AS total_points
     FROM attempts a
     INNER JOIN users u ON a.student_id = u.id
     WHERE a.status != "in_progress"
       AND a.submitted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
     GROUP BY u.id, u.name
     ORDER BY avg_pct DESC, total_points DESC
     LIMIT 10'
);
$weeklyTop = $weeklyStmt->fetchAll();

$allTimeStmt = $pdo->query(
    'SELECT u.id AS student_id, u.name,
            COUNT(a.id) AS attempts_count,
            ROUND(AVG(CASE WHEN a.total_marks > 0 THEN (a.score / a.total_marks) * 100 ELSE 0 END), 1) AS avg_pct,
            SUM(a.score) AS total_points
     FROM attempts a
     INNER JOIN users u ON a.student_id = u.id
     WHERE a.status != "in_progress"
     GROUP BY u.id, u.name
     ORDER BY avg_pct DESC, total_points DESC
     LIMIT 10'
);
$allTimeTop = $allTimeStmt->fetchAll();

function anonymizeStudent(int $studentId, string $name, int $currentUserId): string
{
    if ($studentId === $currentUserId) {
        return $name . ' (You)';
    }
    $firstChar = mb_strtoupper(mb_substr(trim($name), 0, 1));
    return 'Learner #' . $studentId . ' (' . $firstChar . '***)';
}

$pageTitle = 'Leaderboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Leaderboard</h1>
        <p class="text-muted">Anonymized Top 10 rankings by average percentage and total points.</p>
    </div>
    <a href="<?= e(url('student/dashboard.php')) ?>" class="btn btn-outline">Available Quizzes</a>
</div>

<div class="two-col-grid">
    <div class="card">
        <h2>Weekly Top 10</h2>
        <?php if (empty($weeklyTop)): ?>
            <p class="text-muted">No completed attempts in the last 7 days.</p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr><th>Rank</th><th>Student</th><th>Avg %</th><th>Points</th><th>Quizzes</th></tr>
                </thead>
                <tbody>
                <?php foreach ($weeklyTop as $idx => $row): ?>
                    <tr class="<?= (int) $row['student_id'] === (int) $user['id'] ? 'highlight-row' : '' ?>">
                        <td><strong>#<?= $idx + 1 ?></strong></td>
                        <td><?= e(anonymizeStudent((int) $row['student_id'], $row['name'], (int) $user['id'])) ?></td>
                        <td><?= e($row['avg_pct']) ?>%</td>
                        <td><?= e($row['total_points']) ?></td>
                        <td><?= (int) $row['attempts_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>All-Time Top 10</h2>
        <?php if (empty($allTimeTop)): ?>
            <p class="text-muted">No completed attempts yet.</p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr><th>Rank</th><th>Student</th><th>Avg %</th><th>Points</th><th>Quizzes</th></tr>
                </thead>
                <tbody>
                <?php foreach ($allTimeTop as $idx => $row): ?>
                    <tr class="<?= (int) $row['student_id'] === (int) $user['id'] ? 'highlight-row' : '' ?>">
                        <td><strong>#<?= $idx + 1 ?></strong></td>
                        <td><?= e(anonymizeStudent((int) $row['student_id'], $row['name'], (int) $user['id'])) ?></td>
                        <td><?= e($row['avg_pct']) ?>%</td>
                        <td><?= e($row['total_points']) ?></td>
                        <td><?= (int) $row['attempts_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
