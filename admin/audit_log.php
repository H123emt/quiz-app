<?php
/**
 * Admin Audit Log Viewer
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('admin');
$pdo = getDB();

$actionFilter = trim((string) ($_GET['action'] ?? ''));

$sql = 'SELECT a.*, u.name AS user_name, u.email AS user_email
        FROM audit_log a
        LEFT JOIN users u ON a.user_id = u.id';
$params = [];

if ($actionFilter !== '') {
    $sql .= ' WHERE a.action LIKE ?';
    $params[] = '%' . $actionFilter . '%';
}
$sql .= ' ORDER BY a.created_at DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'Audit Log';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Audit Log</h1>
    <a href="<?= e(url('admin/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
</div>

<div class="card mb-2">
    <form method="GET" class="inline-filter">
        <label for="action">Filter by Action:</label>
        <input type="text" id="action" name="action" value="<?= e($actionFilter) ?>" placeholder="e.g. login_success, quiz_created">
        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
        <?php if ($actionFilter !== ''): ?>
            <a href="<?= e(url('admin/audit_log.php')) ?>" class="btn btn-sm btn-outline">Reset</a>
        <?php endif; ?>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Timestamp</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Entity</th>
                    <th>Entity ID</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td>#<?= (int) $log['id'] ?></td>
                    <td class="text-small"><?= e($log['created_at']) ?></td>
                    <td><?= $log['user_name'] ? e($log['user_name']) : '<span class="text-muted">System/Guest</span>' ?></td>
                    <td><code><?= e($log['action']) ?></code></td>
                    <td><?= e($log['entity']) ?></td>
                    <td><?= $log['entity_id'] !== null ? (int) $log['entity_id'] : '—' ?></td>
                    <td class="text-small"><?= e($log['ip_address']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
