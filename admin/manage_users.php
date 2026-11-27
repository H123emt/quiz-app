<?php
/**
 * Admin Manage Users
 * Activate/deactivate accounts and change user roles.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = requireRole('admin');
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $targetId = (int) ($_POST['user_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($targetId === (int) $user['id']) {
        setFlash('warning', 'You cannot modify your own active status or role.');
        redirect('admin/manage_users.php');
    }

    if ($action === 'toggle_active' && $targetId > 0) {
        $stmt = $pdo->prepare('SELECT is_active FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if ($target) {
            $newState = (int) $target['is_active'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newState, $targetId]);
            logAudit((int) $user['id'], $newState ? 'user_activated' : 'user_deactivated', 'users', $targetId);
            setFlash('success', 'User status updated.');
        }
    } elseif ($action === 'change_role' && $targetId > 0) {
        $newRole = (string) ($_POST['role'] ?? '');
        if (in_array($newRole, ['admin', 'instructor', 'student'], true)) {
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $targetId]);
            logAudit((int) $user['id'], 'user_role_changed_' . $newRole, 'users', $targetId);
            setFlash('success', 'User role updated to ' . $newRole . '.');
        }
    }
    redirect('admin/manage_users.php');
}

$users = $pdo->query('SELECT id, name, email, role, is_active, created_at FROM users ORDER BY created_at DESC')->fetchAll();

$pageTitle = 'Manage Users';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h1>Manage Users</h1>
    <a href="<?= e(url('admin/dashboard.php')) ?>" class="btn btn-outline">Back to Dashboard</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td>#<?= (int) $u['id'] ?></td>
                    <td><strong><?= e($u['name']) ?></strong></td>
                    <td><?= e($u['email']) ?></td>
                    <td>
                        <?php if ((int) $u['id'] === (int) $user['id']): ?>
                            <span class="role-pill role-<?= e($u['role']) ?>"><?= e(ucfirst($u['role'])) ?></span>
                        <?php else: ?>
                            <form method="POST" class="inline-form">
                                <?= csrfField() ?>
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="action" value="change_role">
                                <select name="role" onchange="this.form.submit()">
                                    <option value="student" <?= $u['role'] === 'student' ? 'selected' : '' ?>>Student</option>
                                    <option value="instructor" <?= $u['role'] === 'instructor' ? 'selected' : '' ?>>Instructor</option>
                                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                </select>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge <?= (int) $u['is_active'] === 1 ? 'badge-success' : 'badge-danger' ?>">
                            <?= (int) $u['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                        </span>
                    </td>
                    <td class="text-small"><?= e($u['created_at']) ?></td>
                    <td>
                        <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                            <form method="POST" class="inline-form">
                                <?= csrfField() ?>
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="action" value="toggle_active">
                                <button type="submit" class="btn btn-xs <?= (int) $u['is_active'] === 1 ? 'btn-warning' : 'btn-success' ?>">
                                    <?= (int) $u['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted text-small">Current User</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
