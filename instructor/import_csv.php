<?php
/**
 * Bulk CSV Question Import (Instructor)
 * Validates rows and provides a detailed error/success report.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('instructor');
$pdo = getDB();

// Download sample CSV template
if (isset($_GET['sample']) && $_GET['sample'] === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sample_questions.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['question_text', 'type', 'difficulty', 'topic', 'marks', 'options_pipe_separated', 'correct_pipe_separated', 'explanation']);
    fputcsv($out, ['What does HTTP stand for?', 'mcq_single', 'easy', 'Networking', '1', 'HyperText Transfer Protocol|High Text Transfer Protocol|Hyperlink Text Protocol', 'HyperText Transfer Protocol', 'HTTP stands for HyperText Transfer Protocol.']);
    fputcsv($out, ['Select prime numbers.', 'mcq_multi', 'medium', 'Math', '2', '2|3|4|5', '2|3|5', '2, 3, and 5 are prime numbers.']);
    fputcsv($out, ['PHP 8 supports union types.', 'true_false', 'easy', 'PHP', '1', 'True|False', 'True', 'Union types were introduced in PHP 8.0.']);
    fputcsv($out, ['Keyword used to define a constant in PHP?', 'fill_blank', 'medium', 'PHP', '2', '', 'define|const', 'Both define() and const define constants in PHP.']);
    fclose($out);
    exit;
}

$qzStmt = $pdo->prepare('SELECT id, title FROM quizzes WHERE created_by = ? ORDER BY created_at DESC');
$qzStmt->execute([(int) $user['id']]);
$myQuizzes = $qzStmt->fetchAll();

$quizId = (int) ($_GET['quiz_id'] ?? ($myQuizzes[0]['id'] ?? 0));
$importErrors = [];
$importedCount = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $quizId = (int) ($_POST['quiz_id'] ?? 0);

    $chk = $pdo->prepare('SELECT id FROM quizzes WHERE id = ? AND created_by = ? LIMIT 1');
    $chk->execute([$quizId, (int) $user['id']]);
    if (!$chk->fetch()) {
        $importErrors[] = 'Invalid quiz selected.';
    } elseif (empty($_FILES['csv_file']['tmp_name']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $importErrors[] = 'Please upload a valid CSV file.';
    } else {
        $ext = strtolower(pathinfo((string) $_FILES['csv_file']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            $importErrors[] = 'Only .csv files are allowed.';
        } else {
            $destPath = CSV_UPLOAD_PATH . DIRECTORY_SEPARATOR . 'import_' . $user['id'] . '_' . time() . '.csv';
            move_uploaded_file($_FILES['csv_file']['tmp_name'], $destPath);

            $handle = fopen($destPath, 'r');
            if ($handle === false) {
                $importErrors[] = 'Could not read uploaded CSV file.';
            } else {
                $header = fgetcsv($handle);
                $rowNum = 1;
                $allowedTypes = ['mcq_single', 'mcq_multi', 'true_false', 'fill_blank'];
                $allowedDiffs = ['easy', 'medium', 'hard'];

                $insQ = $pdo->prepare(
                    'INSERT INTO questions (quiz_id, question_text, type, difficulty, topic, marks, explanation) VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $insOpt = $pdo->prepare(
                    'INSERT INTO options (question_id, option_text, is_correct, sort_order) VALUES (?, ?, ?, ?)'
                );

                while (($row = fgetcsv($handle)) !== false) {
                    $rowNum++;
                    if (count($row) < 7) {
                        $importErrors[] = "Row $rowNum: Expected at least 7 columns.";
                        continue;
                    }

                    $qText = trim((string) $row[0]);
                    $type = strtolower(trim((string) $row[1]));
                    $diff = strtolower(trim((string) $row[2]));
                    $topic = trim((string) $row[3]) ?: 'General';
                    $marks = max(1, (int) $row[4]);
                    $rawOpts = trim((string) $row[5]);
                    $rawCorrect = trim((string) $row[6]);
                    $explanation = trim((string) ($row[7] ?? ''));

                    if ($qText === '') {
                        $importErrors[] = "Row $rowNum: Question text is empty.";
                        continue;
                    }
                    if (!in_array($type, $allowedTypes, true)) {
                        $importErrors[] = "Row $rowNum: Invalid type '$type'.";
                        continue;
                    }
                    if (!in_array($diff, $allowedDiffs, true)) {
                        $diff = 'medium';
                    }

                    $correctList = array_values(array_filter(array_map('trim', explode('|', $rawCorrect)), fn($v) => $v !== ''));
                    if (empty($correctList)) {
                        $importErrors[] = "Row $rowNum: No correct answer specified.";
                        continue;
                    }

                    $pdo->beginTransaction();
                    try {
                        $insQ->execute([$quizId, $qText, $type, $diff, $topic, $marks, $explanation]);
                        $qId = (int) $pdo->lastInsertId();

                        if ($type === 'fill_blank') {
                            $order = 1;
                            foreach ($correctList as $ans) {
                                $insOpt->execute([$qId, $ans, 1, $order++]);
                            }
                        } elseif ($type === 'true_false') {
                            $isTrue = strcasecmp($correctList[0], 'True') === 0;
                            $insOpt->execute([$qId, 'True', $isTrue ? 1 : 0, 1]);
                            $insOpt->execute([$qId, 'False', !$isTrue ? 1 : 0, 2]);
                        } else {
                            $optList = array_values(array_filter(array_map('trim', explode('|', $rawOpts)), fn($v) => $v !== ''));
                            if (count($optList) < 2) {
                                throw new RuntimeException("Row $rowNum: MCQ requires at least 2 options.");
                            }
                            $order = 1;
                            $matchedCorrect = 0;
                            foreach ($optList as $optText) {
                                $isCorrect = in_array($optText, $correctList, true) ? 1 : 0;
                                if ($isCorrect) {
                                    $matchedCorrect++;
                                }
                                $insOpt->execute([$qId, $optText, $isCorrect, $order++]);
                            }
                            if ($matchedCorrect === 0) {
                                throw new RuntimeException("Row $rowNum: None of the options matched correct_pipe_separated.");
                            }
                        }

                        $pdo->commit();
                        $importedCount++;
                    } catch (Throwable $e) {
                        $pdo->rollBack();
                        $importErrors[] = $e instanceof RuntimeException ? $e->getMessage() : "Row $rowNum: Database error.";
                    }
                }
                fclose($handle);
                syncQuizQuestionCount($quizId);
                logAudit((int) $user['id'], 'questions_csv_imported', 'quizzes', $quizId);
            }
        }
    }
}

$pageTitle = 'Bulk CSV Import';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Bulk CSV Question Import</h1>
        <p class="text-muted">Upload a CSV file to batch-import questions into a quiz.</p>
    </div>
    <div class="header-actions">
        <a href="?sample=1" class="btn btn-outline">Download Sample CSV</a>
        <a href="<?= e(url('instructor/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
    </div>
</div>

<div class="card">
    <?php if ($importedCount > 0): ?>
        <div class="alert alert-success">Successfully imported <strong><?= $importedCount ?></strong> question(s).</div>
    <?php endif; ?>

    <?php if (!empty($importErrors)): ?>
        <div class="alert alert-danger">
            <strong>Import Issues:</strong>
            <ul class="mb-0">
                <?php foreach ($importErrors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <?= csrfField() ?>
        <div class="form-group">
            <label for="quiz_id">Target Quiz *</label>
            <select name="quiz_id" id="quiz_id" required>
                <?php foreach ($myQuizzes as $qz): ?>
                    <option value="<?= (int) $qz['id'] ?>" <?= (int) $qz['id'] === $quizId ? 'selected' : '' ?>>
                        <?= e($qz['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="csv_file">CSV File *</label>
            <input type="file" name="csv_file" id="csv_file" accept=".csv" required>
        </div>
        <button type="submit" class="btn btn-primary">Import Questions</button>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
