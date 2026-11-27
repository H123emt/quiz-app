<?php
/**
 * Export Instructor Quiz Results to CSV
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');
$pdo = getDB();

$quizId = (int) ($_GET['quiz_id'] ?? 0);

$sql = 'SELECT u.name AS student_name, u.email AS student_email, q.title AS quiz_title,
               a.attempt_no, a.score, a.total_marks, q.pass_percentage, a.status,
               a.time_spent_seconds, a.tab_switches, a.started_at, a.submitted_at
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
$rows = $stmt->fetchAll();

logAudit((int) $user['id'], 'results_exported_csv', 'quizzes', $quizId ?: null);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="quiz_results_' . date('Ymd_His') . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, [
    'Student Name', 'Student Email', 'Quiz Title', 'Attempt #',
    'Score', 'Total Marks', 'Percentage', 'Result',
    'Status', 'Time Spent (s)', 'Tab Switches', 'Started At', 'Submitted At'
]);

foreach ($rows as $r) {
    $pct = (float) $r['total_marks'] > 0
        ? round(((float) $r['score'] / (float) $r['total_marks']) * 100, 2)
        : 0.0;
    $result = $pct >= (float) $r['pass_percentage'] ? 'PASS' : 'FAIL';

    fputcsv($out, [
        $r['student_name'],
        $r['student_email'],
        $r['quiz_title'],
        $r['attempt_no'],
        $r['score'],
        $r['total_marks'],
        $pct . '%',
        $result,
        $r['status'],
        $r['time_spent_seconds'],
        $r['tab_switches'],
        $r['started_at'],
        $r['submitted_at'],
    ]);
}
fclose($out);
exit;
