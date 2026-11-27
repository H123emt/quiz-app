<?php
/**
 * Edit Quiz Page (Instructor)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');
$pdo = getDB();

$quizId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM quizzes WHERE id = ? AND created_by = ? LIMIT 1');
$stmt->execute([$quizId, (int) $user['id']]);
$quiz = $stmt->fetch();

if (!$quiz) {
    setFlash('danger', 'Quiz not found.');
    redirect('instructor/dashboard.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $title = trim((string) ($_POST['title'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $duration = max(1, (int) ($_POST['duration_minutes'] ?? 30));
    $passPct = max(0, min(100, (float) ($_POST['pass_percentage'] ?? 50)));
    $shuffleQ = isset($_POST['shuffle_questions']) ? 1 : 0;
    $shuffleO = isset($_POST['shuffle_options']) ? 1 : 0;
    $startAt = trim((string) ($_POST['start_at'] ?? ''));
    $endAt = trim((string) ($_POST['end_at'] ?? ''));
    $isPublished = isset($_POST['is_published']) ? 1 : 0;

    if (mb_strlen($title) < 3 || mb_strlen($title) > 200) {
        $errors[] = 'Quiz title must be between 3 and 200 characters.';
    }

    $startAtSql = $startAt !== '' ? date('Y-m-d H:i:s', strtotime($startAt)) : null;
    $endAtSql = $endAt !== '' ? date('Y-m-d H:i:s', strtotime($endAt)) : null;

    if ($startAtSql && $endAtSql && strtotime($endAtSql) <= strtotime($startAtSql)) {
        $errors[] = 'End date/time must be after start date/time.';
    }

    if (empty($errors)) {
        $upd = $pdo->prepare(
            'UPDATE quizzes
             SET title = ?, description = ?, duration_minutes = ?, pass_percentage = ?,
                 shuffle_questions = ?, shuffle_options = ?, start_at = ?, end_at = ?, is_published = ?
             WHERE id = ? AND created_by = ?'
        );
        $upd->execute([
            $title, $description, $duration, $passPct,
            $shuffleQ, $shuffleO, $startAtSql, $endAtSql, $isPublished,
            $quizId, (int) $user['id'],
        ]);

        logAudit((int) $user['id'], 'quiz_updated', 'quizzes', $quizId);
        setFlash('success', 'Quiz updated successfully.');
        redirect('instructor/dashboard.php');
    }
}

$pageTitle = 'Edit Quiz';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Edit Quiz: <?= e($quiz['title']) ?></h1>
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
            <input type="text" id="title" name="title" value="<?= e($quiz['title']) ?>" required maxlength="200">
        </div>
        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="3"><?= e($quiz['description']) ?></textarea>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="duration_minutes">Duration (minutes) *</label>
                <input type="number" id="duration_minutes" name="duration_minutes" value="<?= (int) $quiz['duration_minutes'] ?>" min="1" max="300" required>
            </div>
            <div class="form-group">
                <label for="pass_percentage">Pass Percentage (%) *</label>
                <input type="number" id="pass_percentage" name="pass_percentage" value="<?= e($quiz['pass_percentage']) ?>" min="0" max="100" step="0.5" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="start_at">Schedule Start (UTC, optional)</label>
                <input type="datetime-local" id="start_at" name="start_at" value="<?= $quiz['start_at'] ? e(date('Y-m-d\TH:i', strtotime($quiz['start_at']))) : '' ?>">
            </div>
            <div class="form-group">
                <label for="end_at">Schedule End (UTC, optional)</label>
                <input type="datetime-local" id="end_at" name="end_at" value="<?= $quiz['end_at'] ? e(date('Y-m-d\TH:i', strtotime($quiz['end_at']))) : '' ?>">
            </div>
        </div>

        <div class="checkbox-group">
            <label><input type="checkbox" name="shuffle_questions" value="1" <?= (int) $quiz['shuffle_questions'] ? 'checked' : '' ?>> Shuffle Questions</label>
            <label><input type="checkbox" name="shuffle_options" value="1" <?= (int) $quiz['shuffle_options'] ? 'checked' : '' ?>> Shuffle Options</label>
            <label><input type="checkbox" name="is_published" value="1" <?= (int) $quiz['is_published'] ? 'checked' : '' ?>> Published</label>
        </div>

        <button type="submit" class="btn btn-primary">Save Changes</button>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
