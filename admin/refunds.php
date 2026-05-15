<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$statuses = ['pending', 'approved', 'rejected', 'completed'];

if (is_post()) {
    verify_csrf();
    $refundId = (int) ($_POST['refund_id'] ?? 0);
    $status = in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'pending';
    $adminNote = trim($_POST['admin_note'] ?? '');

    $stmt = $pdo->prepare(
        'SELECT rr.*, o.order_number, o.payment_method, u.email AS customer_email
         FROM refund_requests rr
         JOIN orders o ON o.id = rr.order_id
         JOIN users u ON u.id = rr.user_id
         WHERE rr.id = ?
         LIMIT 1'
    );
    $stmt->execute([$refundId]);
    $refund = $stmt->fetch();

    if (!$refund) {
        set_flash('error', 'Refund request not found.');
        redirect('admin/refunds.php');
    }

    $stmt = $pdo->prepare('UPDATE refund_requests SET status = ?, admin_note = ?, resolved_at = IF(? IN ("approved","rejected","completed"), NOW(), resolved_at) WHERE id = ?');
    $stmt->execute([$status, $adminNote, $status, $refundId]);

    $orderRefundStatus = $status;
    $paymentStatus = $status === 'completed' ? 'Refunded' : ($status === 'rejected' ? 'Paid' : 'Refund Pending');
    $stmt = $pdo->prepare('UPDATE orders SET refund_status = ?, payment_status = ? WHERE id = ?');
    $stmt->execute([$orderRefundStatus, $paymentStatus, $refund['order_id']]);

    if ($refund['payment_id']) {
        $stmt = $pdo->prepare('UPDATE payments SET payment_status = ? WHERE id = ?');
        $stmt->execute([$status === 'completed' ? 'Refunded' : ($status === 'rejected' ? 'Completed' : 'Refund Pending'), $refund['payment_id']]);
    }

    if ($status === 'completed') {
        record_wallet_transaction($pdo, $refund['user_id'], $refund['order_id'], 'refund', $refund['amount'], 'Refund completed for order ' . $refund['order_number']);
    }

    create_notification($pdo, 'customer', $refund['user_id'], 'Refund ' . $status, 'Refund request for order ' . $refund['order_number'] . ' is now ' . $status . '.', 'orders.php');
    send_muncho_email($pdo, $refund['customer_email'], 'customer', $refund['user_id'], 'Refund ' . ucfirst($status), 'Your Muncho refund for ' . $refund['order_number'] . ' is now ' . $status . '.');
    set_flash('success', 'Refund request updated.');
    redirect('admin/refunds.php');
}

$statusFilter = trim($_GET['status'] ?? '');
$where = [];
$params = [];
if (in_array($statusFilter, $statuses, true)) {
    $where[] = 'rr.status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT rr.*, o.order_number, u.name AS customer_name, r.name AS restaurant_name
     FROM refund_requests rr
     JOIN orders o ON o.id = rr.order_id
     JOIN users u ON u.id = rr.user_id
     JOIN restaurants r ON r.id = rr.restaurant_id
     $whereSql
     ORDER BY rr.requested_at DESC"
);
$stmt->execute($params);
$refunds = $stmt->fetchAll();

$stats = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(status = 'pending') AS pending,
            SUM(status = 'approved') AS approved,
            SUM(status = 'completed') AS completed,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) AS refunded_value
     FROM refund_requests"
)->fetch();

$page_title = 'Refund Management';
require_once __DIR__ . '/../includes/header.php';
$active = 'refunds.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Refunds</span>
                <h1>Refund workflow</h1>
                <p>Approve, reject, and complete customer refund requests.</p>
            </div>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Total requests</span><strong><?= (int) $stats['total'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Pending</span><strong><?= (int) $stats['pending'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Approved</span><strong><?= (int) $stats['approved'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Refunded value</span><strong><?= format_money($stats['refunded_value']) ?></strong></div>
        </div>

        <form class="filter-bar" method="get" style="margin-bottom: 22px;">
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/refunds.php') ?>">Reset</a>
        </form>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Customer</th><th>Restaurant</th><th>Reason</th><th>Amount</th><th>Status</th><th>Admin action</th></tr></thead>
                <tbody>
                <?php foreach ($refunds as $refund): ?>
                    <tr>
                        <td><strong><?= e($refund['order_number']) ?></strong><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($refund['requested_at']))) ?></span></td>
                        <td><?= e($refund['customer_name']) ?></td>
                        <td><?= e($refund['restaurant_name']) ?></td>
                        <td><?= e(ucwords($refund['reason'])) ?><br><span class="help-text"><?= e($refund['details']) ?></span></td>
                        <td><?= format_money($refund['amount']) ?></td>
                        <td><span class="badge badge-<?= status_class($refund['status']) ?>"><?= e($refund['status']) ?></span></td>
                        <td>
                            <form class="actions" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="refund_id" value="<?= (int) $refund['id'] ?>">
                                <select name="status">
                                    <?php foreach ($statuses as $status): ?>
                                        <option value="<?= e($status) ?>" <?= $refund['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input name="admin_note" value="<?= e($refund['admin_note']) ?>" placeholder="Admin note">
                                <button class="btn btn-primary btn-small" type="submit">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$refunds): ?>
                    <tr><td colspan="7">No refund requests found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
