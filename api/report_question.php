<?php
/**
 * API: Report a Question
 * POST /api/report_question.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$user = currentUser();
if (!$user) {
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

$questionId = (int) ($payload['question_id'] ?? 0);
$reason = trim((string) ($payload['reason'] ?? ''));

if ($questionId <= 0 || mb_strlen($reason) < 5) {
    jsonResponse(['ok' => false, 'error' => 'Please provide a valid question ID and reason (at least 5 characters).'], 400);
}

$pdo = getDB();
$qChk = $pdo->prepare('SELECT id FROM questions WHERE id = ? LIMIT 1');
$qChk->execute([$questionId]);
if (!$qChk->fetch()) {
    jsonResponse(['ok' => false, 'error' => 'Question not found'], 404);
}

$ins = $pdo->prepare("INSERT INTO question_reports (question_id, reported_by, reason, status) VALUES (?, ?, ?, 'pending')");
$ins->execute([$questionId, (int) $user['id'], mb_substr($reason, 0, 1000)]);
$reportId = (int) $pdo->lastInsertId();

logAudit((int) $user['id'], 'question_reported', 'question_reports', $reportId);

jsonResponse(['ok' => true, 'message' => 'Thank you. The question has been flagged for review.']);
