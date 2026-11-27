<?php
/**
 * Shared Helper Functions
 * Sanitization, redirects, flash messages, deterministic shuffle, scoring, and audit logging.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

/**
 * Escapes output safely for HTML rendering.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Builds an application URL relative to BASE_URL.
 */
function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return BASE_URL . ($path !== '' ? '/' . $path : '');
}

/**
 * Redirects to a given relative or absolute path and terminates.
 */
function redirect(string $path): never
{
    $target = str_starts_with($path, 'http') ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Stores a one-time flash message in session.
 */
function setFlash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieves and clears all flash messages.
 */
function getFlashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/**
 * Returns the client IP address safely.
 */
function getClientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return substr((string) $ip, 0, 45);
}

/**
 * Records an event in the audit_log table.
 */
function logAudit(?int $userId, string $action, string $entity, ?int $entityId = null): void
{
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'INSERT INTO audit_log (user_id, action, entity, entity_id, ip_address) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, $entity, $entityId, getClientIp()]);
    } catch (Throwable $e) {
        error_log('[Audit Log Error] ' . $e->getMessage());
    }
}

/**
 * Sends an in-app notification to a user.
 */
function createNotification(int $userId, string $message): void
{
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare('INSERT INTO notifications (user_id, message) VALUES (?, ?)');
        $stmt->execute([$userId, mb_substr($message, 0, 500)]);
    } catch (Throwable $e) {
        error_log('[Notification Error] ' . $e->getMessage());
    }
}

/**
 * Deterministically shuffles an array using a numeric seed (e.g., attempt_id).
 */
function deterministicShuffle(array $items, int $seed): array
{
    if (count($items) <= 1) {
        return $items;
    }
    $list = array_values($items);
    mt_srand($seed);
    for ($i = count($list) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
    }
    mt_srand(); // Reset PRNG seed
    return $list;
}

/**
 * Normalizes a fill-in-the-blank answer: lowercase, trim, collapse spaces, strip punctuation.
 */
function normalizeAnswerText(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    // Remove punctuation while preserving letters, numbers, and spaces
    $text = preg_replace('/[^\p{L}\p{N}\s]/u', '', $text);
    $text = preg_replace('/\s+/', ' ', (string) $text);
    return trim((string) $text);
}

/**
 * Grades a single question answer against its options/accepted answers.
 *
 * Scoring Rules:
 * - mcq_single: 1 correct option -> full marks
 * - mcq_multi: exact match of all correct options (no partial credit) -> full marks
 * - true_false: exact match -> full marks
 * - fill_blank: normalized string match against any accepted option -> full marks
 *
 * @return array{is_correct: int, marks_awarded: float}
 */
function gradeAnswer(array $question, array $options, ?int $selectedOptionId, array $selectedOptionIds, ?string $answerText): array
{
    $marks = (float) ($question['marks'] ?? 1);
    $type = $question['type'];

    if ($type === 'mcq_single' || $type === 'true_false') {
        if ($selectedOptionId === null) {
            return ['is_correct' => 0, 'marks_awarded' => 0.0];
        }
        foreach ($options as $opt) {
            if ((int) $opt['id'] === $selectedOptionId && (int) $opt['is_correct'] === 1) {
                return ['is_correct' => 1, 'marks_awarded' => $marks];
            }
        }
        return ['is_correct' => 0, 'marks_awarded' => 0.0];
    }

    if ($type === 'mcq_multi') {
        $correctIds = [];
        foreach ($options as $opt) {
            if ((int) $opt['is_correct'] === 1) {
                $correctIds[] = (int) $opt['id'];
            }
        }
        sort($correctIds);

        $chosenIds = array_values(array_unique(array_map('intval', $selectedOptionIds)));
        sort($chosenIds);

        if (!empty($correctIds) && $chosenIds === $correctIds) {
            return ['is_correct' => 1, 'marks_awarded' => $marks];
        }
        return ['is_correct' => 0, 'marks_awarded' => 0.0];
    }

    if ($type === 'fill_blank') {
        $normalizedUser = normalizeAnswerText((string) $answerText);
        if ($normalizedUser === '') {
            return ['is_correct' => 0, 'marks_awarded' => 0.0];
        }
        foreach ($options as $opt) {
            if ((int) $opt['is_correct'] === 1) {
                if ($normalizedUser === normalizeAnswerText((string) $opt['option_text'])) {
                    return ['is_correct' => 1, 'marks_awarded' => $marks];
                }
            }
        }
        return ['is_correct' => 0, 'marks_awarded' => 0.0];
    }

    return ['is_correct' => 0, 'marks_awarded' => 0.0];
}

/**
 * Recalculates and updates a quiz's total_questions count.
 */
function syncQuizQuestionCount(int $quizId): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare('UPDATE quizzes SET total_questions = (SELECT COUNT(*) FROM questions WHERE quiz_id = ?) WHERE id = ?');
    $stmt->execute([$quizId, $quizId]);
}

/**
 * Finalizes an attempt (submitted or auto_submitted), grading all questions and updating attempts.score.
 */
function finalizeAttempt(int $attemptId, string $status = 'submitted'): array
{
    $pdo = getDB();

    $stmt = $pdo->prepare('SELECT * FROM attempts WHERE id = ?');
    $stmt->execute([$attemptId]);
    $attempt = $stmt->fetch();

    if (!$attempt) {
        return ['ok' => false, 'error' => 'Attempt not found'];
    }

    if ($attempt['status'] !== 'in_progress') {
        return ['ok' => true, 'attempt' => $attempt];
    }

    $quizId = (int) $attempt['quiz_id'];

    // Fetch all questions for this quiz
    $qStmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY id ASC');
    $qStmt->execute([$quizId]);
    $questions = $qStmt->fetchAll();

    // Fetch all options grouped by question_id
    $oStmt = $pdo->prepare(
        'SELECT o.* FROM options o INNER JOIN questions q ON o.question_id = q.id WHERE q.quiz_id = ? ORDER BY o.sort_order ASC, o.id ASC'
    );
    $oStmt->execute([$quizId]);
    $optionsByQuestion = [];
    foreach ($oStmt->fetchAll() as $opt) {
        $optionsByQuestion[(int) $opt['question_id']][] = $opt;
    }

    // Fetch existing answers for this attempt
    $aStmt = $pdo->prepare('SELECT * FROM answers WHERE attempt_id = ?');
    $aStmt->execute([$attemptId]);
    $answersByQuestion = [];
    foreach ($aStmt->fetchAll() as $ans) {
        $answersByQuestion[(int) $ans['question_id']] = $ans;
    }

    $totalScore = 0.0;
    $totalMarks = 0.0;

    $updateAnsStmt = $pdo->prepare(
        'UPDATE answers SET is_correct = ?, marks_awarded = ? WHERE id = ?'
    );

    foreach ($questions as $q) {
        $qId = (int) $q['id'];
        $totalMarks += (float) $q['marks'];
        $opts = $optionsByQuestion[$qId] ?? [];
        $ans = $answersByQuestion[$qId] ?? null;

        if ($ans) {
            $selectedSingle = $ans['selected_option_id'] !== null ? (int) $ans['selected_option_id'] : null;
            $selectedMulti = [];
            if (!empty($ans['selected_option_ids'])) {
                $decoded = json_decode((string) $ans['selected_option_ids'], true);
                if (is_array($decoded)) {
                    $selectedMulti = $decoded;
                }
            }
            $result = gradeAnswer($q, $opts, $selectedSingle, $selectedMulti, $ans['answer_text']);
            $updateAnsStmt->execute([$result['is_correct'], $result['marks_awarded'], (int) $ans['id']]);
            $totalScore += $result['marks_awarded'];
        }
    }

    $startedTs = strtotime((string) $attempt['started_at']);
    $spent = max(0, time() - $startedTs);

    $updAttempt = $pdo->prepare(
        'UPDATE attempts SET submitted_at = NOW(), score = ?, total_marks = ?, status = ?, time_spent_seconds = ? WHERE id = ?'
    );
    $updAttempt->execute([$totalScore, $totalMarks, $status, $spent, $attemptId]);

    $stmt->execute([$attemptId]);
    return ['ok' => true, 'attempt' => $stmt->fetch()];
}

/**
 * Formats seconds into HH:MM:SS or MM:SS.
 */
function formatDuration(int $seconds): string
{
    $seconds = max(0, $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($h > 0) {
        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }
    return sprintf('%02d:%02d', $m, $s);
}

/**
 * Sends a JSON response and terminates.
 */
function jsonResponse(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
