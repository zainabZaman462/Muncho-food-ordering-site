<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$statusFilter = trim($_GET['status'] ?? '');
$statuses = ['pending', 'approved', 'rejected', 'completed'];
if ($statusFilter !== '' && !in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}

$where = ['rr.restaurant_id = ?'];
$params = [$restaurant['id']];
if ($statusFilter !== '') {
    $where[] = 'rr.status = ?';
    $params[] = $statusFilter;
}

$stmt = $pdo->prepare(
    'SELECT rr.*, o.order_number, u.name AS customer_name
     FROM refund_requests rr
     JOIN orders o ON o.id = rr.order_id
     JOIN users u ON u.id = rr.user_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY rr.requested_at DESC'
);
$stmt->execute($params);
$refunds = $stmt->fetchAll();

$page_title = 'Refund Requests';
require_once __DIR__ . '/../includes/header.php';
$active = 'refunds.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Refunds</span>
                <h1>Refund requests</h1>
                <p>View customer refund requests connected to your restaurant orders.</p>
            </div>
        </div>

        <form class="filter-bar compact-filter" method="get">
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('seller/refunds.php') ?>">Reset</a>
        </form>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Customer</th><th>Reason</th><th>Amount</th><th>Status</th><th>Admin note</th></tr></thead>
                <tbody>
                <?php foreach ($refunds as $refund): ?>
                    <tr>
                        <td><?= e($refund['order_number']) ?><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($refund['requested_at']))) ?></span></td>
                        <td><?= e($refund['customer_name']) ?></td>
                        <td><?= e(ucwords($refund['reason'])) ?><br><span class="help-text"><?= e($refund['details']) ?></span></td>
                        <td><?= format_money($refund['amount']) ?></td>
                        <td><span class="badge badge-<?= status_class($refund['status']) ?>"><?= e($refund['status']) ?></span></td>
                        <td><?= e($refund['admin_note']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$refunds): ?>
                    <tr><td colspan="6">No refund requests found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
