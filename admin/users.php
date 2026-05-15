<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? 'status';
    $userId = (int) ($_POST['user_id'] ?? 0);

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        set_flash('success', 'User deleted.');
    } else {
        $status = $_POST['status'] === 'blocked' ? 'blocked' : 'active';
        $stmt = $pdo->prepare('UPDATE users SET status = ? WHERE id = ?');
        $stmt->execute([$status, $userId]);
        set_flash('success', 'User status updated.');
    }
    redirect('admin/users.php');
}

$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$allowedStatuses = ['active', 'blocked'];
$params = [];
$whereParts = [];
if ($q !== '') {
    $whereParts[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $term = '%' . $q . '%';
    $params = [$term, $term, $term];
}
if (in_array($statusFilter, $allowedStatuses, true)) {
    $whereParts[] = 'u.status = ?';
    $params[] = $statusFilter;
}
$where = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$stmt = $pdo->prepare(
    "SELECT u.*,
            COUNT(o.id) AS order_count,
            COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS total_spent
     FROM users u
     LEFT JOIN orders o ON o.user_id = u.id
     $where
     GROUP BY u.id
     ORDER BY u.created_at DESC"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$page_title = 'Manage Users';
require_once __DIR__ . '/../includes/header.php';
$active = 'users.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Users</span>
                <h1>Manage users</h1>
                <p>Search customers and block or reactivate accounts.</p>
            </div>
        </div>

        <form class="filter-bar" method="get" style="margin: 0 0 22px;">
            <input name="q" value="<?= e($q) ?>" placeholder="Search name, email, or phone">
            <select name="status">
                <option value="">All users</option>
                <?php foreach ($allowedStatuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Search</button>
            <a class="btn btn-ghost" href="<?= url('admin/users.php') ?>">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Orders</th>
                    <th>Spent</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?= e($user['name']) ?></td>
                        <td><?= e($user['email']) ?></td>
                        <td><?= e($user['phone']) ?></td>
                        <td><?= (int) $user['order_count'] ?></td>
                        <td><?= format_money($user['total_spent']) ?></td>
                        <td><span class="badge badge-<?= status_class($user['status']) ?>"><?= e($user['status']) ?></span></td>
                        <td>
                            <div class="actions">
                                <a class="btn btn-ghost btn-small" href="<?= url('admin/user_view.php?id=' . $user['id']) ?>">View</a>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="status">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <input type="hidden" name="status" value="<?= $user['status'] === 'active' ? 'blocked' : 'active' ?>">
                                    <button class="btn btn-ghost btn-small" type="submit">
                                        <?= $user['status'] === 'active' ? 'Suspend' : 'Activate' ?>
                                    </button>
                                </form>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    <button class="btn btn-danger btn-small" type="submit" data-confirm="Delete this customer and related records?">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$users): ?>
                    <tr><td colspan="7">No users found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
