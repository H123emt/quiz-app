<?php
/**
 * API: Save Quiz Progress (AJAX Auto-Save)
 * POST /api/save_progress.php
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
$questionId = (int) ($payload['question_id'] ?? 0);
$tabSwitches = isset($payload['tab_switches']) ? max(0, (int) $payload['tab_switches']) : null;
$timeTaken = max(0, (int) ($payload['time_taken_seconds'] ?? 0));

if ($attemptId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Invalid attempt ID'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT a.*, q.duration_minutes FROM attempts a INNER JOIN quizzes q ON a.quiz_id = q.id WHERE a.id = ? AND a.student_id = ? LIMIT 1'
);
$stmt->execute([$attemptId, (int) $user['id']]);
$attempt = $stmt->fetch();

if (!$attempt) {
    jsonResponse(['ok' => false, 'error' => 'Attempt not found'], 404);
}

if ($attempt['status'] !== 'in_progress') {
    jsonResponse([
        'ok'       => false,
        'expired'  => true,
        'redirect' => url('student/result.php?attempt_id=' . $attemptId),
    ]);
}

// Update tab switch counter if provided
if ($tabSwitches !== null) {
    $tabStmt = $pdo->prepare('UPDATE attempts SET tab_switches = GREATEST(tab_switches, ?) WHERE id = ?');
    $tabStmt->execute([$tabSwitches, $attemptId]);
}

// Server-side timer enforcement (5-second grace for network latency)
$elapsed = time() - strtotime((string) $attempt['started_at']);
$maxSeconds = ((int) $attempt['duration_minutes']) * 60;
if ($elapsed > ($maxSeconds + 5)) {
    finalizeAttempt($attemptId, 'auto_submitted');
    logAudit((int) $user['id'], 'quiz_auto_submitted_timeout', 'attempts', $attemptId);
    jsonResponse([
        'ok'       => false,
        'expired'  => true,
        'message'  => 'Time expired. Quiz was auto-submitted.',
        'redirect' => url('student/result.php?attempt_id=' . $attemptId),
    ]);
}

// If question_id is provided, upsert the answer
if ($questionId > 0) {
    $qStmt = $pdo->prepare('SELECT id, type FROM questions WHERE id = ? AND quiz_id = ? LIMIT 1');
    $qStmt->execute([$questionId, (int) $attempt['quiz_id']]);
    $question = $qStmt->fetch();

    if (!$question) {
        jsonResponse(['ok' => false, 'error' => 'Question does not belong to this quiz'], 400);
    }

    $selectedOptionId = null;
    $selectedOptionIdsJson = null;
    $answerText = null;

    if ($question['type'] === 'mcq_single' || $question['type'] === 'true_false') {
        $optId = isset($payload['selected_option_id']) && $payload['selected_option_id'] !== '' ? (int) $payload['selected_option_id'] : null;
        if ($optId !== null) {
            // Verify option belongs to question
            $chk = $pdo->prepare('SELECT id FROM options WHERE id = ? AND question_id = ?');
            $chk->execute([$optId, $questionId]);
            if ($chk->fetch()) {
                $selectedOptionId = $optId;
            }
        }
    } elseif ($question['type'] === 'mcq_multi') {
        $rawIds = $payload['selected_option_ids'] ?? [];
        if (is_array($rawIds) && !empty($rawIds)) {
            $cleanIds = array_values(array_unique(array_map('intval', $rawIds)));
            $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
            $chk = $pdo->prepare("SELECT id FROM options WHERE question_id = ? AND id IN ($placeholders)");
            $chk->execute(array_merge([$questionId], $cleanIds));
            $validIds = array_map('intval', $chk->fetchAll(PDO::FETCH_COLUMN));
            $selectedOptionIdsJson = json_encode($validIds);
        } else {
            $selectedOptionIdsJson = json_encode([]);
        }
    } elseif ($question['type'] === 'fill_blank') {
        $answerText = mb_substr(trim((string) ($payload['answer_text'] ?? '')), 0, 1000);
    }

    $upsert = $pdo->prepare(
        'INSERT INTO answers (attempt_id, question_id, selected_option_id, selected_option_ids, answer_text, time_taken_seconds)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            selected_option_id = VALUES(selected_option_id),
            selected_option_ids = VALUES(selected_option_ids),
            answer_text = VALUES(answer_text),
            time_taken_seconds = GREATEST(time_taken_seconds, VALUES(time_taken_seconds))'
    );
    $upsert->execute([
        $attemptId,
        $questionId,
        $selectedOptionId,
        $selectedOptionIdsJson,
        $answerText,
        $timeTaken,
    ]);
}

jsonResponse([
    'ok'                => true,
    'remaining_seconds' => max(0, $maxSeconds - $elapsed),
    'saved_at'          => date('H:i:s'),
]);
