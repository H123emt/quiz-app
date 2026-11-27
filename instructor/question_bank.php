<?php
/**
 * Instructor Question Bank
 * Add and delete questions (mcq_single, mcq_multi, true_false, fill_blank) for a quiz.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');
$pdo = getDB();

// Load instructor's quizzes for selector
$qzStmt = $pdo->prepare('SELECT id, title FROM quizzes WHERE created_by = ? ORDER BY created_at DESC');
$qzStmt->execute([(int) $user['id']]);
$myQuizzes = $qzStmt->fetchAll();

$quizId = (int) ($_GET['quiz_id'] ?? ($myQuizzes[0]['id'] ?? 0));
$selectedQuiz = null;
foreach ($myQuizzes as $q) {
    if ((int) $q['id'] === $quizId) {
        $selectedQuiz = $q;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedQuiz) {
    requireCsrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_question') {
        $qText = trim((string) ($_POST['question_text'] ?? ''));
        $type = (string) ($_POST['type'] ?? 'mcq_single');
        $difficulty = (string) ($_POST['difficulty'] ?? 'medium');
        $topic = trim((string) ($_POST['topic'] ?? 'General')) ?: 'General';
        $marks = max(1, (int) ($_POST['marks'] ?? 1));
        $explanation = trim((string) ($_POST['explanation'] ?? ''));

        $allowedTypes = ['mcq_single', 'mcq_multi', 'true_false', 'fill_blank'];
        $allowedDiffs = ['easy', 'medium', 'hard'];
        if (!in_array($type, $allowedTypes, true) || !in_array($difficulty, $allowedDiffs, true) || $qText === '') {
            setFlash('danger', 'Please fill in all required question fields.');
            redirect('instructor/question_bank.php?quiz_id=' . $quizId);
        }

        $pdo->beginTransaction();
        try {
            $insQ = $pdo->prepare(
                'INSERT INTO questions (quiz_id, question_text, type, difficulty, topic, marks, explanation)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $insQ->execute([$quizId, $qText, $type, $difficulty, $topic, $marks, $explanation]);
            $questionId = (int) $pdo->lastInsertId();

            $insOpt = $pdo->prepare('INSERT INTO options (question_id, option_text, is_correct, sort_order) VALUES (?, ?, ?, ?)');

            if ($type === 'mcq_single' || $type === 'mcq_multi') {
                $opts = $_POST['options'] ?? [];
                $correctIndices = $_POST['correct_options'] ?? [];
                if (!is_array($correctIndices)) {
                    $correctIndices = [$correctIndices];
                }
                $correctSet = array_map('strval', $correctIndices);
                $order = 1;
                $hasCorrect = false;
                $optCount = 0;

                foreach ($opts as $idx => $optText) {
                    $optText = trim((string) $optText);
                    if ($optText === '') {
                        continue;
                    }
                    $isCorrect = in_array((string) $idx, $correctSet, true) ? 1 : 0;
                    if ($isCorrect) {
                        $hasCorrect = true;
                    }
                    $insOpt->execute([$questionId, $optText, $isCorrect, $order++]);
                    $optCount++;
                }

                if ($optCount < 2 || !$hasCorrect) {
                    throw new RuntimeException('MCQ questions require at least 2 options and at least 1 correct option.');
                }
            } elseif ($type === 'true_false') {
                $tfCorrect = (string) ($_POST['tf_correct'] ?? 'True');
                $insOpt->execute([$questionId, 'True', $tfCorrect === 'True' ? 1 : 0, 1]);
                $insOpt->execute([$questionId, 'False', $tfCorrect === 'False' ? 1 : 0, 2]);
            } elseif ($type === 'fill_blank') {
                $rawAccepted = trim((string) ($_POST['accepted_answers'] ?? ''));
                $answersList = array_filter(array_map('trim', explode('|', $rawAccepted)), fn($v) => $v !== '');
                if (empty($answersList)) {
                    throw new RuntimeException('Fill-in-the-blank requires at least one accepted answer.');
                }
                $order = 1;
                foreach ($answersList as $ans) {
                    $insOpt->execute([$questionId, $ans, 1, $order++]);
                }
            }

            syncQuizQuestionCount($quizId);
            $pdo->commit();
            logAudit((int) $user['id'], 'question_created', 'questions', $questionId);
            setFlash('success', 'Question added successfully.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            setFlash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Failed to save question.');
        }
        redirect('instructor/question_bank.php?quiz_id=' . $quizId);
    }

    if ($action === 'delete_question') {
        $qId = (int) ($_POST['question_id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM questions WHERE id = ? AND quiz_id = ?');
        $del->execute([$qId, $quizId]);
        syncQuizQuestionCount($quizId);
        logAudit((int) $user['id'], 'question_deleted', 'questions', $qId);
        setFlash('success', 'Question deleted.');
        redirect('instructor/question_bank.php?quiz_id=' . $quizId);
    }
}

$questions = [];
if ($selectedQuiz) {
    $qStmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY id ASC');
    $qStmt->execute([$quizId]);
    $questions = $qStmt->fetchAll();

    $oStmt = $pdo->prepare(
        'SELECT o.* FROM options o INNER JOIN questions q ON o.question_id = q.id WHERE q.quiz_id = ? ORDER BY o.sort_order ASC, o.id ASC'
    );
    $oStmt->execute([$quizId]);
    $optsMap = [];
    foreach ($oStmt->fetchAll() as $o) {
        $optsMap[(int) $o['question_id']][] = $o;
    }
}

$pageTitle = 'Question Bank';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Question Bank</h1>
        <p class="text-muted">Add, review, and manage questions for your quizzes.</p>
    </div>
    <div class="header-actions">
        <a href="<?= e(url('instructor/import_csv.php?quiz_id=' . $quizId)) ?>" class="btn btn-outline">Bulk CSV Import</a>
        <a href="<?= e(url('instructor/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
    </div>
</div>

<?php if (empty($myQuizzes)): ?>
    <div class="card"><p class="text-muted">Create a quiz first before adding questions.</p></div>
<?php else: ?>
    <div class="card mb-2">
        <form method="GET" class="inline-filter">
            <label for="quiz_id"><strong>Select Quiz:</strong></label>
            <select name="quiz_id" id="quiz_id" onchange="this.form.submit()">
                <?php foreach ($myQuizzes as $qz): ?>
                    <option value="<?= (int) $qz['id'] ?>" <?= (int) $qz['id'] === $quizId ? 'selected' : '' ?>>
                        <?= e($qz['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="two-col-grid">
        <div class="card">
            <h2>Add Question</h2>
            <form method="POST" action="?quiz_id=<?= $quizId ?>" id="questionForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_question">

                <div class="form-group">
                    <label for="q_type">Question Type *</label>
                    <select name="type" id="q_type" onchange="toggleQuestionTypeFields()">
                        <option value="mcq_single">MCQ (Single Correct)</option>
                        <option value="mcq_multi">MCQ (Multiple Correct)</option>
                        <option value="true_false">True / False</option>
                        <option value="fill_blank">Fill in the Blank</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="question_text">Question Text *</label>
                    <textarea name="question_text" id="question_text" rows="3" required></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="difficulty">Difficulty</label>
                        <select name="difficulty" id="difficulty">
                            <option value="easy">Easy</option>
                            <option value="medium" selected>Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="topic">Topic</label>
                        <input type="text" name="topic" id="topic" value="General" maxlength="120">
                    </div>
                    <div class="form-group">
                        <label for="marks">Marks</label>
                        <input type="number" name="marks" id="marks" value="1" min="1" max="100">
                    </div>
                </div>

                <!-- MCQ Options -->
                <div id="mcq_fields">
                    <label>Options (check all correct answers)</label>
                    <?php for ($i = 0; $i < 4; $i++): ?>
                        <div class="option-input-row">
                            <input type="checkbox" name="correct_options[]" value="<?= $i ?>" title="Mark as correct">
                            <input type="text" name="options[<?= $i ?>]" placeholder="Option <?= $i + 1 ?>">
                        </div>
                    <?php endfor; ?>
                </div>

                <!-- True/False -->
                <div id="tf_fields" style="display:none;">
                    <div class="form-group">
                        <label>Correct Answer</label>
                        <select name="tf_correct">
                            <option value="True">True</option>
                            <option value="False">False</option>
                        </select>
                    </div>
                </div>

                <!-- Fill in the Blank -->
                <div id="blank_fields" style="display:none;">
                    <div class="form-group">
                        <label for="accepted_answers">Accepted Answers (separate multiple with <code>|</code>)</label>
                        <input type="text" name="accepted_answers" id="accepted_answers" placeholder="HAVING | HAVING clause">
                        <small class="text-muted">Grading ignores case, leading/trailing spaces, and punctuation.</small>
                    </div>
                </div>

                <div class="form-group">
                    <label for="explanation">Explanation (shown after submission)</label>
                    <textarea name="explanation" id="explanation" rows="2"></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Add Question</button>
            </form>
        </div>

        <div class="card">
            <h2>Questions (<?= count($questions) ?>)</h2>
            <?php if (empty($questions)): ?>
                <p class="text-muted">No questions added yet.</p>
            <?php else: ?>
                <div class="question-list">
                    <?php foreach ($questions as $idx => $q): ?>
                        <div class="question-item">
                            <div class="question-item-head">
                                <strong>Q<?= $idx + 1 ?>. <?= e($q['question_text']) ?></strong>
                                <form method="POST" action="?quiz_id=<?= $quizId ?>" class="inline-form" onsubmit="return confirm('Delete this question?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_question">
                                    <input type="hidden" name="question_id" value="<?= (int) $q['id'] ?>">
                                    <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                                </form>
                            </div>
                            <div class="meta-pills">
                                <span class="badge badge-secondary"><?= e($q['type']) ?></span>
                                <span class="badge badge-secondary"><?= e($q['difficulty']) ?></span>
                                <span class="badge badge-secondary"><?= e($q['topic']) ?></span>
                                <span class="badge badge-primary"><?= (int) $q['marks'] ?> marks</span>
                            </div>
                            <ul class="option-preview">
                                <?php foreach ($optsMap[(int) $q['id']] ?? [] as $opt): ?>
                                    <li class="<?= (int) $opt['is_correct'] === 1 ? 'opt-correct' : '' ?>">
                                        <?= e($opt['option_text']) ?>
                                        <?= (int) $opt['is_correct'] === 1 ? ' ✓' : '' ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<script>
function toggleQuestionTypeFields() {
    const t = document.getElementById('q_type').value;
    document.getElementById('mcq_fields').style.display = (t === 'mcq_single' || t === 'mcq_multi') ? 'block' : 'none';
    document.getElementById('tf_fields').style.display = (t === 'true_false') ? 'block' : 'none';
    document.getElementById('blank_fields').style.display = (t === 'fill_blank') ? 'block' : 'none';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
