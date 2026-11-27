<?php
/**
 * Download Result Card as PDF (Dompdf via Composer)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('student');
$pdo = getDB();

$autoloadPath = ROOT_PATH . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (!file_exists($autoloadPath)) {
    setFlash('warning', 'PDF export requires Dompdf. Run "composer install" in the quiz-system directory.');
    redirect('student/result.php?attempt_id=' . (int) ($_GET['attempt_id'] ?? 0));
}

require_once $autoloadPath;

use Dompdf\Dompdf;
use Dompdf\Options;

$attemptId = (int) ($_GET['attempt_id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT a.*, q.title AS quiz_title, q.pass_percentage
     FROM attempts a
     INNER JOIN quizzes q ON a.quiz_id = q.id
     WHERE a.id = ? AND a.student_id = ? AND a.status != "in_progress"
     LIMIT 1'
);
$stmt->execute([$attemptId, (int) $user['id']]);
$attempt = $stmt->fetch();

if (!$attempt) {
    setFlash('danger', 'Completed attempt not found.');
    redirect('student/my_results.php');
}

$pct = (float) $attempt['total_marks'] > 0
    ? round(((float) $attempt['score'] / (float) $attempt['total_marks']) * 100, 1)
    : 0.0;
$passed = $pct >= (float) $attempt['pass_percentage'];

$html = '<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; padding: 24px; }
    .header { border-bottom: 3px solid #2563eb; padding-bottom: 12px; margin-bottom: 20px; }
    h1 { margin: 0; font-size: 22px; color: #1e3a8a; }
    .sub { color: #6b7280; font-size: 12px; }
    table { width: 100%; border-collapse: collapse; margin-top: 16px; }
    td, th { border: 1px solid #d1d5db; padding: 10px; text-align: left; font-size: 13px; }
    th { background: #f3f4f6; width: 35%; }
    .badge-pass { color: #065f46; font-weight: bold; }
    .badge-fail { color: #991b1b; font-weight: bold; }
    .footer { margin-top: 30px; font-size: 11px; color: #6b7280; text-align: center; }
</style>
</head>
<body>
    <div class="header">
        <h1>' . e(APP_NAME) . ' &mdash; Official Result Card</h1>
        <div class="sub">Generated on ' . date('Y-m-d H:i:s') . ' UTC</div>
    </div>
    <table>
        <tr><th>Student Name</th><td>' . e($user['name']) . '</td></tr>
        <tr><th>Email</th><td>' . e($user['email']) . '</td></tr>
        <tr><th>Quiz Title</th><td>' . e($attempt['quiz_title']) . '</td></tr>
        <tr><th>Attempt #</th><td>' . (int) $attempt['attempt_no'] . '</td></tr>
        <tr><th>Score</th><td>' . e($attempt['score']) . ' / ' . e($attempt['total_marks']) . ' (' . e($pct) . '%)</td></tr>
        <tr><th>Pass Threshold</th><td>' . e($attempt['pass_percentage']) . '%</td></tr>
        <tr><th>Result</th><td class="' . ($passed ? 'badge-pass' : 'badge-fail') . '">' . ($passed ? 'PASSED' : 'FAILED') . '</td></tr>
        <tr><th>Time Spent</th><td>' . e(formatDuration((int) $attempt['time_spent_seconds'])) . '</td></tr>
        <tr><th>Submitted At</th><td>' . e($attempt['submitted_at']) . '</td></tr>
    </table>
    <div class="footer">Verified by ' . e(APP_NAME) . '</div>
</body>
</html>';

$options = new Options();
$options->set('isRemoteEnabled', false);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

logAudit((int) $user['id'], 'result_pdf_downloaded', 'attempts', $attemptId);
$dompdf->stream('quiz_result_' . $attemptId . '.pdf', ['Attachment' => true]);
exit;
