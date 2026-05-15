<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$paymentStatuses = ['Unpaid', 'Paid', 'Failed', 'Refund Pending', 'Refunded'];

if (is_post()) {
    verify_csrf();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $paymentId = (int) ($_POST['payment_id'] ?? 0);
    $paymentStatus = in_array($_POST['payment_status'] ?? '', $paymentStatuses, true) ? $_POST['payment_status'] : 'Unpaid';
    $gatewayStatus = match ($paymentStatus) {
        'Paid' => 'Completed',
        'Failed' => 'Failed',
        'Refund Pending' => 'Refund Pending',
        'Refunded' => 'Refunded',
        default => 'Pending',
    };
    $stmt = $pdo->prepare('UPDATE orders SET payment_status = ? WHERE id = ?');
    $stmt->execute([$paymentStatus, $orderId]);
    if ($paymentId > 0) {
        $stmt = $pdo->prepare('UPDATE payments SET payment_status = ?, paid_at = IF(? = "Completed", COALESCE(paid_at, NOW()), paid_at) WHERE id = ?');
        $stmt->execute([$gatewayStatus, $gatewayStatus, $paymentId]);
    }
    set_flash('success', 'Payment status updated.');
    redirect('admin/payments.php');
}

$statusFilter = trim($_GET['payment_status'] ?? '');
$methodFilter = trim($_GET['method'] ?? '');
$whereParts = [];
$params = [];

if (in_array($statusFilter, $paymentStatuses, true)) {
    $whereParts[] = 'o.payment_status = ?';
    $params[] = $statusFilter;
}
if ($methodFilter !== '') {
    $whereParts[] = 'o.payment_method = ?';
    $params[] = $methodFilter;
}
$where = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS payments,
        COALESCE(SUM(total), 0) AS gross_value,
        COALESCE(SUM(CASE WHEN payment_method = 'Cash on Delivery' THEN total ELSE 0 END), 0) AS cod_value,
        COALESCE(SUM(CASE WHEN payment_status = 'Paid' THEN total ELSE 0 END), 0) AS collected_value,
        COALESCE(SUM(CASE WHEN payment_status IN ('Unpaid','Refund Pending') THEN total ELSE 0 END), 0) AS pending_value
     FROM orders"
)->fetch();

$stmt = $pdo->prepare(
    "SELECT o.*, u.name AS customer_name, r.name AS restaurant_name,
            p.id AS payment_id, p.transaction_id, p.payment_status AS gateway_payment_status, p.gateway_response
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     LEFT JOIN payments p ON p.id = (SELECT MAX(lp.id) FROM payments lp WHERE lp.order_id = o.id)
     $where
     ORDER BY o.created_at DESC"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$methods = $pdo->query('SELECT DISTINCT payment_method FROM orders ORDER BY payment_method')->fetchAll();

$page_title = 'Payment Management';
require_once __DIR__ . '/../includes/header.php';
$active = 'payments.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Payments</span>
                <h1>Payment management</h1>
                <p>Track COD, collected payments, pending payments, and payment reports.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-primary" href="<?= url('admin/finance.php') ?>">Open finance analytics</a>
                <a class="btn btn-ghost" href="<?= url('admin/export.php?type=payments&format=csv') ?>">Export CSV</a>
            </div>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Payment records</span><strong><?= (int) $stats['payments'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Gross value</span><strong><?= format_money($stats['gross_value']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>COD value</span><strong><?= format_money($stats['cod_value']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Pending collection</span><strong><?= format_money($stats['pending_value']) ?></strong></div>
        </div>

        <form class="filter-bar" method="get" style="margin: 22px 0;">
            <select name="payment_status">
                <option value="">All payment statuses</option>
                <?php foreach ($paymentStatuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="method">
                <option value="">All methods</option>
                <?php foreach ($methods as $method): ?>
                    <option value="<?= e($method['payment_method']) ?>" <?= $methodFilter === $method['payment_method'] ? 'selected' : '' ?>><?= e($method['payment_method']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/payments.php') ?>">Reset</a>
        </form>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Customer</th><th>Restaurant</th><th>Method</th><th>Transaction</th><th>Amount</th><th>Status</th><th>Update</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td><a href="<?= url('admin/order_view.php?id=' . $payment['id']) ?>"><strong><?= e($payment['order_number']) ?></strong></a><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($payment['created_at']))) ?></span></td>
                        <td><?= e($payment['customer_name']) ?></td>
                        <td><?= e($payment['restaurant_name']) ?></td>
                        <td><?= e($payment['payment_method']) ?></td>
                        <td><?= e($payment['transaction_id'] ?: $payment['payment_transaction_id']) ?><br><span class="help-text"><?= e($payment['gateway_response'] ?: 'Order payment record') ?></span></td>
                        <td><?= format_money($payment['total']) ?></td>
                        <td><span class="badge badge-<?= status_class($payment['payment_status']) ?>"><?= e($payment['payment_status']) ?></span></td>
                        <td>
                            <form class="actions" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= (int) $payment['id'] ?>">
                                <input type="hidden" name="payment_id" value="<?= (int) ($payment['payment_id'] ?? 0) ?>">
                                <select name="payment_status">
                                    <?php foreach ($paymentStatuses as $status): ?>
                                        <option value="<?= e($status) ?>" <?= $payment['payment_status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-ghost btn-small" type="submit">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$payments): ?>
                    <tr><td colspan="8">No payments found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
