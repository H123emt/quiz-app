<?php
/**
 * API: Submit Quiz & Calculate Score
 * POST /api/submit_quiz.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$user = currentUser();
if (!$user || $user['role'] !== 'student') {
    jsonResponse(['ok' => false, 'error' => 'Unauthorized'], 401);
}

$rawInput = file_get_contents('php://input');
$payload = json_decode((string) $rawInput, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$csrf = (string) ($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrfToken($csrf)) {
    jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token'], 403);
}

$attemptId = (int) ($payload['attempt_id'] ?? 0);
if ($attemptId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Invalid attempt ID'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT a.*, q.duration_minutes, q.title AS quiz_title
     FROM attempts a
     INNER JOIN quizzes q ON a.quiz_id = q.id
     WHERE a.id = ? AND a.student_id = ? LIMIT 1'
);
$stmt->execute([$attemptId, (int) $user['id']]);
$attempt = $stmt->fetch();

if (!$attempt) {
    jsonResponse(['ok' => false, 'error' => 'Attempt not found'], 404);
}

if (isset($payload['tab_switches'])) {
    $tabSwitches = max(0, (int) $payload['tab_switches']);
    $pdo->prepare('UPDATE attempts SET tab_switches = GREATEST(tab_switches, ?) WHERE id = ?')
        ->execute([$tabSwitches, $attemptId]);
}

if ($attempt['status'] !== 'in_progress') {
    jsonResponse([
        'ok'       => true,
        'redirect' => url('student/result.php?attempt_id=' . $attemptId),
    ]);
}

$elapsed = time() - strtotime((string) $attempt['started_at']);
$maxSeconds = ((int) $attempt['duration_minutes']) * 60;
$isAuto = !empty($payload['auto_submitted']) || ($elapsed > $maxSeconds);
$finalStatus = $isAuto ? 'auto_submitted' : 'submitted';

$result = finalizeAttempt($attemptId, $finalStatus);
if (!$result['ok']) {
    jsonResponse(['ok' => false, 'error' => $result['error'] ?? 'Failed to submit quiz'], 500);
}

logAudit((int) $user['id'], 'quiz_' . $finalStatus, 'attempts', $attemptId);
createNotification(
    (int) $user['id'],
    sprintf(
        'Your attempt for "%s" has been %s. Score: %s / %s.',
        $attempt['quiz_title'],
        $finalStatus === 'auto_submitted' ? 'auto-submitted' : 'submitted',
        $result['attempt']['score'],
        $result['attempt']['total_marks']
    )
);

jsonResponse([
    'ok'       => true,
    'status'   => $finalStatus,
    'redirect' => url('student/result.php?attempt_id=' . $attemptId),
]);
