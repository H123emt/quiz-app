<?php
/**
 * Create Quiz Page (Instructor)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');

$errors = [];
$form = [
    'title'             => '',
    'description'       => '',
    'duration_minutes'  => 30,
    'pass_percentage'   => 50,
    'shuffle_questions' => 0,
    'shuffle_options'   => 0,
    'start_at'          => '',
    'end_at'            => '',
    'is_published'      => 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $form['title'] = trim((string) ($_POST['title'] ?? ''));
    $form['description'] = trim((string) ($_POST['description'] ?? ''));
    $form['duration_minutes'] = max(1, (int) ($_POST['duration_minutes'] ?? 30));
    $form['pass_percentage'] = max(0, min(100, (float) ($_POST['pass_percentage'] ?? 50)));
    $form['shuffle_questions'] = isset($_POST['shuffle_questions']) ? 1 : 0;
    $form['shuffle_options'] = isset($_POST['shuffle_options']) ? 1 : 0;
    $form['start_at'] = trim((string) ($_POST['start_at'] ?? ''));
    $form['end_at'] = trim((string) ($_POST['end_at'] ?? ''));
    $form['is_published'] = isset($_POST['is_published']) ? 1 : 0;

    if (mb_strlen($form['title']) < 3 || mb_strlen($form['title']) > 200) {
        $errors[] = 'Quiz title must be between 3 and 200 characters.';
    }

    $startAtSql = $form['start_at'] !== '' ? date('Y-m-d H:i:s', strtotime($form['start_at'])) : null;
    $endAtSql = $form['end_at'] !== '' ? date('Y-m-d H:i:s', strtotime($form['end_at'])) : null;

    if ($startAtSql && $endAtSql && strtotime($endAtSql) <= strtotime($startAtSql)) {
        $errors[] = 'End date/time must be after start date/time.';
    }

    if (empty($errors)) {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'INSERT INTO quizzes (title, description, created_by, duration_minutes, total_questions, pass_percentage, shuffle_questions, shuffle_options, start_at, end_at, is_published)
             VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $form['title'],
            $form['description'],
            (int) $user['id'],
            $form['duration_minutes'],
            $form['pass_percentage'],
            $form['shuffle_questions'],
            $form['shuffle_options'],
            $startAtSql,
            $endAtSql,
            $form['is_published'],
        ]);
        $quizId = (int) $pdo->lastInsertId();
        logAudit((int) $user['id'], 'quiz_created', 'quizzes', $quizId);

        setFlash('success', 'Quiz created! Now add questions to your quiz.');
        redirect('instructor/question_bank.php?quiz_id=' . $quizId);
    }
}

$pageTitle = 'Create Quiz';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Create New Quiz</h1>
    <a href="<?= e(url('instructor/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
</div>

<div class="card">
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="title">Quiz Title *</label>
            <input type="text" id="title" name="title" value="<?= e($form['title']) ?>" required maxlength="200">
        </div>
        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="3"><?= e($form['description']) ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="duration_minutes">Duration (minutes) *</label>
                <input type="number" id="duration_minutes" name="duration_minutes" value="<?= (int) $form['duration_minutes'] ?>" min="1" max="300" required>
            </div>
            <div class="form-group">
                <label for="pass_percentage">Pass Percentage (%) *</label>
                <input type="number" id="pass_percentage" name="pass_percentage" value="<?= e($form['pass_percentage']) ?>" min="0" max="100" step="0.5" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="start_at">Schedule Start (UTC, optional)</label>
                <input type="datetime-local" id="start_at" name="start_at" value="<?= e($form['start_at']) ?>">
            </div>
            <div class="form-group">
                <label for="end_at">Schedule End (UTC, optional)</label>
                <input type="datetime-local" id="end_at" name="end_at" value="<?= e($form['end_at']) ?>">
            </div>
        </div>

        <div class="checkbox-group">
            <label><input type="checkbox" name="shuffle_questions" value="1" <?= $form['shuffle_questions'] ? 'checked' : '' ?>> Shuffle Questions (deterministic per attempt)</label>
            <label><input type="checkbox" name="shuffle_options" value="1" <?= $form['shuffle_options'] ? 'checked' : '' ?>> Shuffle Options (deterministic per attempt)</label>
            <label><input type="checkbox" name="is_published" value="1" <?= $form['is_published'] ? 'checked' : '' ?>> Publish Immediately</label>
        </div>

        <button type="submit" class="btn btn-primary">Create Quiz &amp; Add Questions</button>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
