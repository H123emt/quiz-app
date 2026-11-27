<?php
/**
 * API: Fetch Next / Indexed Question for an Active Attempt
 * GET /api/get_question.php?attempt_id=1&index=0
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$user = currentUser();
if (!$user || $user['role'] !== 'student') {
    jsonResponse(['ok' => false, 'error' => 'Unauthorized'], 401);
}

$attemptId = (int) ($_GET['attempt_id'] ?? 0);
$index = max(0, (int) ($_GET['index'] ?? 0));

if ($attemptId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Invalid attempt ID'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT a.*, q.duration_minutes, q.shuffle_questions, q.shuffle_options
     FROM attempts a
     INNER JOIN quizzes q ON a.quiz_id = q.id
     WHERE a.id = ? AND a.student_id = ? LIMIT 1'
);
$stmt->execute([$attemptId, (int) $user['id']]);
$attempt = $stmt->fetch();

if (!$attempt) {
    jsonResponse(['ok' => false, 'error' => 'Attempt not found'], 404);
}

if ($attempt['status'] !== 'in_progress') {
    jsonResponse(['ok' => false, 'expired' => true, 'redirect' => url('student/result.php?attempt_id=' . $attemptId)]);
}

$elapsed = time() - strtotime((string) $attempt['started_at']);
$maxSeconds = ((int) $attempt['duration_minutes']) * 60;
if ($elapsed > ($maxSeconds + 5)) {
    finalizeAttempt($attemptId, 'auto_submitted');
    jsonResponse(['ok' => false, 'expired' => true, 'redirect' => url('student/result.php?attempt_id=' . $attemptId)]);
}

$qStmt = $pdo->prepare('SELECT id, question_text, type, difficulty, topic, marks FROM questions WHERE quiz_id = ? ORDER BY id ASC');
$qStmt->execute([(int) $attempt['quiz_id']]);
$questions = $qStmt->fetchAll();

if ((int) $attempt['shuffle_questions'] === 1) {
    $questions = deterministicShuffle($questions, $attemptId);
}

$total = count($questions);
if ($total === 0) {
    jsonResponse(['ok' => false, 'error' => 'No questions in this quiz'], 404);
}

if ($index >= $total) {
    $index = $total - 1;
}

$question = $questions[$index];
$qId = (int) $question['id'];

$options = [];
if ($question['type'] !== 'fill_blank') {
    $oStmt = $pdo->prepare('SELECT id, option_text FROM options WHERE question_id = ? ORDER BY sort_order ASC, id ASC');
    $oStmt->execute([$qId]);
    $options = $oStmt->fetchAll();

    if ((int) $attempt['shuffle_options'] === 1 && $question['type'] !== 'true_false') {
        $options = deterministicShuffle($options, $attemptId + $qId);
    }
}

$aStmt = $pdo->prepare('SELECT selected_option_id, selected_option_ids, answer_text FROM answers WHERE attempt_id = ? AND question_id = ? LIMIT 1');
$aStmt->execute([$attemptId, $qId]);
$saved = $aStmt->fetch() ?: null;

jsonResponse([
    'ok'                => true,
    'index'             => $index,
    'total'             => $total,
    'remaining_seconds' => max(0, $maxSeconds - $elapsed),
    'question'          => $question,
    'options'           => $options,
    'saved_answer'      => $saved,
]);
