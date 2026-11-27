<?php
/**
 * Student Take Quiz Page
 * Creates or resumes an attempt, enforces schedule & server-side timer, and mounts quiz.js.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('student');
$pdo = getDB();

$quizId = (int) ($_GET['quiz_id'] ?? 0);
if ($quizId <= 0) {
    setFlash('danger', 'Invalid quiz.');
    redirect('student/dashboard.php');
}

$qzStmt = $pdo->prepare(
    'SELECT * FROM quizzes
     WHERE id = ? AND is_published = 1 AND total_questions > 0
       AND (start_at IS NULL OR start_at <= NOW())
       AND (end_at IS NULL OR end_at >= NOW())
     LIMIT 1'
);
$qzStmt->execute([$quizId]);
$quiz = $qzStmt->fetch();

if (!$quiz) {
    setFlash('danger', 'This quiz is not available or has closed.');
    redirect('student/dashboard.php');
}

// Check for existing in_progress attempt
$attStmt = $pdo->prepare(
    'SELECT * FROM attempts WHERE quiz_id = ? AND student_id = ? AND status = "in_progress" ORDER BY id DESC LIMIT 1'
);
$attStmt->execute([$quizId, (int) $user['id']]);
$attempt = $attStmt->fetch();

if (!$attempt) {
    $maxNoStmt = $pdo->prepare('SELECT COALESCE(MAX(attempt_no), 0) FROM attempts WHERE quiz_id = ? AND student_id = ?');
    $maxNoStmt->execute([$quizId, (int) $user['id']]);
    $nextNo = ((int) $maxNoStmt->fetchColumn()) + 1;

    $marksStmt = $pdo->prepare('SELECT COALESCE(SUM(marks), 0) FROM questions WHERE quiz_id = ?');
    $marksStmt->execute([$quizId]);
    $totalMarks = (float) $marksStmt->fetchColumn();

    $ins = $pdo->prepare(
        'INSERT INTO attempts (quiz_id, student_id, attempt_no, started_at, total_marks, status) VALUES (?, ?, ?, NOW(), ?, "in_progress")'
    );
    $ins->execute([$quizId, (int) $user['id'], $nextNo, $totalMarks]);
    $attemptId = (int) $pdo->lastInsertId();

    logAudit((int) $user['id'], 'quiz_started', 'attempts', $attemptId);

    $attStmt->execute([$quizId, (int) $user['id']]);
    $attempt = $attStmt->fetch();
}

$attemptId = (int) $attempt['id'];
$elapsed = time() - strtotime((string) $attempt['started_at']);
$maxSeconds = ((int) $quiz['duration_minutes']) * 60;
$remainingSeconds = max(0, $maxSeconds - $elapsed);

if ($remainingSeconds === 0) {
    finalizeAttempt($attemptId, 'auto_submitted');
    setFlash('warning', 'Your quiz time expired and was auto-submitted.');
    redirect('student/result.php?attempt_id=' . $attemptId);
}

$pageTitle = 'Taking: ' . $quiz['title'];
$pageScripts = ['assets/js/quiz.js'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="quiz-runner-header card">
    <div>
        <h1><?= e($quiz['title']) ?></h1>
        <span class="text-muted">Attempt #<?= (int) $attempt['attempt_no'] ?></span>
    </div>
    <div class="runner-meta">
        <div class="timer-box" id="timerBox">
            Time Left: <strong id="timerDisplay"><?= e(formatDuration($remainingSeconds)) ?></strong>
        </div>
        <div class="save-status text-small text-muted" id="saveStatus">Ready</div>
    </div>
</div>

<div class="alert alert-warning" id="timeWarningBanner" style="display:none;">
    Less than 60 seconds remaining! Your quiz will auto-submit when the timer reaches 00:00.
</div>

<div class="card quiz-stage"
     id="quizApp"
     data-attempt-id="<?= $attemptId ?>"
     data-remaining="<?= $remainingSeconds ?>"
     data-tab-switches="<?= (int) $attempt['tab_switches'] ?>"
     data-csrf="<?= e(csrfToken()) ?>"
     data-get-url="<?= e(url('api/get_question.php')) ?>"
     data-save-url="<?= e(url('api/save_progress.php')) ?>"
     data-submit-url="<?= e(url('api/submit_quiz.php')) ?>"
     data-report-url="<?= e(url('api/report_question.php')) ?>">

    <div class="question-progress">
        <span id="questionCounter">Loading question...</span>
        <button type="button" class="btn btn-xs btn-outline" id="reportBtn">Report Question</button>
    </div>

    <div id="questionContainer" class="question-container">
        <p class="text-muted">Loading...</p>
    </div>

    <div class="quiz-nav">
        <button type="button" class="btn btn-outline" id="prevBtn" disabled>&larr; Previous</button>
        <div class="quiz-nav-right">
            <button type="button" class="btn btn-primary" id="nextBtn">Next &rarr;</button>
            <button type="button" class="btn btn-success" id="submitBtn">Submit Quiz</button>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
