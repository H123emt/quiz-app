<?php
/**
 * Student Quiz Result & Per-Question Review
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('student');
$pdo = getDB();

$attemptId = (int) ($_GET['attempt_id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT a.*, q.title AS quiz_title, q.pass_percentage, q.duration_minutes
     FROM attempts a
     INNER JOIN quizzes q ON a.quiz_id = q.id
     WHERE a.id = ? AND a.student_id = ? LIMIT 1'
);
$stmt->execute([$attemptId, (int) $user['id']]);
$attempt = $stmt->fetch();

if (!$attempt) {
    setFlash('danger', 'Result not found.');
    redirect('student/my_results.php');
}

if ($attempt['status'] === 'in_progress') {
    redirect('student/take_quiz.php?quiz_id=' . (int) $attempt['quiz_id']);
}

$pct = (float) $attempt['total_marks'] > 0
    ? round(((float) $attempt['score'] / (float) $attempt['total_marks']) * 100, 1)
    : 0.0;
$passed = $pct >= (float) $attempt['pass_percentage'];

// Fetch all questions, options, and student's answers
$qStmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY id ASC');
$qStmt->execute([(int) $attempt['quiz_id']]);
$questions = $qStmt->fetchAll();

$oStmt = $pdo->prepare(
    'SELECT o.* FROM options o INNER JOIN questions q ON o.question_id = q.id WHERE q.quiz_id = ? ORDER BY o.sort_order ASC, o.id ASC'
);
$oStmt->execute([(int) $attempt['quiz_id']]);
$optionsByQ = [];
foreach ($oStmt->fetchAll() as $o) {
    $optionsByQ[(int) $o['question_id']][] = $o;
}

$aStmt = $pdo->prepare('SELECT * FROM answers WHERE attempt_id = ?');
$aStmt->execute([$attemptId]);
$answersByQ = [];
foreach ($aStmt->fetchAll() as $a) {
    $answersByQ[(int) $a['question_id']] = $a;
}

$pageTitle = 'Quiz Result';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Result: <?= e($attempt['quiz_title']) ?></h1>
        <p class="text-muted">Attempt #<?= (int) $attempt['attempt_no'] ?> &bull; Submitted <?= e($attempt['submitted_at']) ?></p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('student/download_pdf.php?attempt_id=' . $attemptId)) ?>" class="btn btn-primary">Download PDF Card</a>
        <a href="<?= e(url('student/my_results.php')) ?>" class="btn btn-outline">My Results</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Score</div>
        <div class="stat-value"><?= e($attempt['score']) ?> / <?= e($attempt['total_marks']) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Percentage</div>
        <div class="stat-value"><?= e($pct) ?>%</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Outcome</div>
        <div class="stat-value">
            <span class="badge <?= $passed ? 'badge-success' : 'badge-danger' ?>"><?= $passed ? 'PASSED' : 'FAILED' ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Time Taken</div>
        <div class="stat-value"><?= e(formatDuration((int) $attempt['time_spent_seconds'])) ?></div>
    </div>
</div>

<div class="card">
    <h2>Per-Question Review</h2>
    <?php foreach ($questions as $idx => $q): ?>
        <?php
        $qId = (int) $q['id'];
        $ans = $answersByQ[$qId] ?? null;
        $opts = $optionsByQ[$qId] ?? [];
        $isCorrect = $ans && (int) $ans['is_correct'] === 1;
        $selectedMulti = [];
        if ($ans && !empty($ans['selected_option_ids'])) {
            $selectedMulti = array_map('intval', json_decode((string) $ans['selected_option_ids'], true) ?: []);
        }
        ?>
        <div class="review-item <?= $isCorrect ? 'review-correct' : 'review-wrong' ?>">
            <div class="review-head">
                <strong>Q<?= $idx + 1 ?>. <?= e($q['question_text']) ?></strong>
                <span class="badge <?= $isCorrect ? 'badge-success' : 'badge-danger' ?>">
                    <?= $ans ? e($ans['marks_awarded']) : '0.00' ?> / <?= (int) $q['marks'] ?> marks
                </span>
            </div>

            <?php if ($q['type'] === 'fill_blank'): ?>
                <p>
                    <strong>Your Answer:</strong> <?= e($ans['answer_text'] ?? '(No answer)') ?><br>
                    <strong>Accepted Answer(s):</strong>
                    <?= e(implode(' | ', array_map(fn($o) => $o['option_text'], $opts))) ?>
                </p>
            <?php else: ?>
                <ul class="option-preview">
                    <?php foreach ($opts as $opt): ?>
                        <?php
                        $oId = (int) $opt['id'];
                        $wasPicked = ($ans && (int) $ans['selected_option_id'] === $oId) || in_array($oId, $selectedMulti, true);
                        $isRightOpt = (int) $opt['is_correct'] === 1;
                        ?>
                        <li class="<?= $isRightOpt ? 'opt-correct' : ($wasPicked ? 'opt-wrong' : '') ?>">
                            <?= e($opt['option_text']) ?>
                            <?= $wasPicked ? ' <strong>(Your choice)</strong>' : '' ?>
                            <?= $isRightOpt ? ' ✓' : '' ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (!empty($q['explanation'])): ?>
                <p class="explanation-box"><strong>Explanation:</strong> <?= e($q['explanation']) ?></p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
