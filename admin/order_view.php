<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$orderId = (int) ($_GET['id'] ?? $_POST['order_id'] ?? 0);
$allowedStatuses = ['Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected'];
$paymentStatuses = ['Unpaid', 'Paid', 'Failed', 'Refund Pending', 'Refunded'];

$stmt = $pdo->prepare(
    'SELECT o.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
            r.name AS restaurant_name, r.email AS restaurant_email
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.id = ?
     LIMIT 1'
);
$stmt->execute([$orderId]);
$order = $stmt->fetch();
if (!$order) {
    set_flash('error', 'Order not found.');
    redirect('admin/orders.php');
}

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'status') {
        $status = $_POST['order_status'] ?? '';
        if (in_array($status, $allowedStatuses, true) && can_transition_order_status($order['order_status'], $status)) {
            $stmt = $pdo->prepare('UPDATE orders SET order_status = ? WHERE id = ?');
            $stmt->execute([$status, $orderId]);
            create_notification($pdo, 'customer', $order['user_id'], 'Order status updated', 'Your order ' . $order['order_number'] . ' is now ' . $status . '.', 'orders.php');
            create_notification($pdo, 'seller', $order['restaurant_id'], 'Order status updated by admin', 'Order ' . $order['order_number'] . ' is now ' . $status . '.', 'seller/orders.php');
            set_flash('success', 'Order status updated.');
        } else {
            set_flash('error', 'Invalid order status change.');
        }
        redirect('admin/order_view.php?id=' . $orderId);
    }

    if ($action === 'payment') {
        $paymentStatus = in_array($_POST['payment_status'] ?? '', $paymentStatuses, true) ? $_POST['payment_status'] : $order['payment_status'];
        $stmt = $pdo->prepare('UPDATE orders SET payment_status = ? WHERE id = ?');
        $stmt->execute([$paymentStatus, $orderId]);
        $payment = latest_payment_for_order($pdo, $orderId);
        if ($payment) {
            $gatewayStatus = match ($paymentStatus) {
                'Paid' => 'Completed',
                'Failed' => 'Failed',
                'Refund Pending' => 'Refund Pending',
                'Refunded' => 'Refunded',
                default => 'Pending',
            };
            $stmt = $pdo->prepare('UPDATE payments SET payment_status = ? WHERE id = ?');
            $stmt->execute([$gatewayStatus, $payment['id']]);
        }
        set_flash('success', 'Payment status updated.');
        redirect('admin/order_view.php?id=' . $orderId);
    }

    if ($action === 'refund') {
        $stmt = $pdo->prepare("UPDATE orders SET payment_status = 'Unpaid', order_status = 'Rejected' WHERE id = ?");
        $stmt->execute([$orderId]);
        create_notification($pdo, 'customer', $order['user_id'], 'Refund processed', 'Admin marked order ' . $order['order_number'] . ' as refunded/cancelled.', 'orders.php');
        set_flash('success', 'Refund/cancellation completed.');
        redirect('admin/order_view.php?id=' . $orderId);
    }
}

$stmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
$stmt->execute([$orderId]);
$items = $stmt->fetchAll();
$payment = latest_payment_for_order($pdo, $orderId);
$assignment = active_delivery_assignment($pdo, $orderId);

$timeline = [
    'Pending' => ['label' => 'Order placed', 'time' => $order['created_at']],
    'Preparing' => ['label' => 'Restaurant preparing', 'time' => null],
    'Out for delivery' => ['label' => 'Out for delivery', 'time' => null],
    'Delivered' => ['label' => 'Delivered to customer', 'time' => $order['order_status'] === 'Delivered' ? $order['updated_at'] : null],
];
$statusIndex = array_search($order['order_status'], array_keys($timeline), true);
if ($order['order_status'] === 'Rejected') {
    $statusIndex = -1;
}

$nextStatuses = array_values(array_filter($allowedStatuses, function ($next) use ($order) {
    return can_transition_order_status($order['order_status'], $next);
}));

$page_title = 'Order Details';
require_once __DIR__ . '/../includes/header.php';
$active = 'orders.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Order Control</span>
                <h1><?= e($order['order_number']) ?></h1>
                <p>View order details, delivery timeline, payment status, and dispute actions.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/orders.php') ?>">Back to orders</a>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Total</span><strong><?= format_money($order['total']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Subtotal</span><strong><?= format_money($order['subtotal']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Discount</span><strong><?= format_money($order['discount_amount']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Delivery fee</span><strong><?= format_money($order['delivery_fee']) ?></strong></div>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <div class="card card-body">
                <h2>Order summary</h2>
                <div class="admin-detail-list">
                    <span><strong>Customer</strong><?= e($order['customer_name']) ?> - <?= e($order['customer_email']) ?> - <?= e($order['customer_phone']) ?></span>
                    <span><strong>Restaurant</strong><?= e($order['restaurant_name']) ?> - <?= e($order['restaurant_email']) ?></span>
                    <span><strong>Address</strong><?= e($order['delivery_address']) ?></span>
                    <span><strong>Payment</strong><?= e($order['payment_method']) ?> <em class="badge badge-<?= status_class($order['payment_status']) ?>"><?= e($order['payment_status']) ?></em></span>
                    <?php if ($payment): ?><span><strong>Transaction</strong><?= e($payment['transaction_id']) ?> - <?= e($payment['payment_status']) ?></span><?php endif; ?>
                    <?php if ($assignment): ?><span><strong>Delivery rider</strong><?= e($assignment['rider_name'] ?: 'Assigned') ?> - <?= e($assignment['status']) ?></span><?php endif; ?>
                    <span><strong>Status</strong><em class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></em></span>
                    <?php if ($order['customer_note']): ?><span><strong>Customer note</strong><?= e($order['customer_note']) ?></span><?php endif; ?>
                </div>
            </div>

            <div class="card card-body">
                <h2>Track timeline</h2>
                <div class="admin-timeline">
                    <?php foreach ($timeline as $status => $step): ?>
                        <?php $isActive = $statusIndex !== false && $statusIndex >= array_search($status, array_keys($timeline), true); ?>
                        <div class="<?= $isActive ? 'active' : '' ?>">
                            <i></i>
                            <strong><?= e($step['label']) ?></strong>
                            <span><?= $step['time'] ? e(date('d M Y, h:i A', strtotime($step['time']))) : 'Waiting' ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($order['order_status'] === 'Rejected'): ?>
                        <div class="danger active"><i></i><strong>Cancelled / rejected</strong><span><?= e(date('d M Y, h:i A', strtotime($order['updated_at']))) ?></span></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <div class="card card-body">
                <h2>Admin actions</h2>
                <form class="actions" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <select name="order_status">
                        <?php foreach ($nextStatuses as $status): ?>
                            <option value="<?= e($status) ?>"><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-small" type="submit" <?= count($nextStatuses) <= 1 ? 'disabled' : '' ?>>Update status</button>
                </form>
                <form class="actions" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="payment">
                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <select name="payment_status">
                        <?php foreach ($paymentStatuses as $paymentStatus): ?>
                            <option value="<?= e($paymentStatus) ?>" <?= $order['payment_status'] === $paymentStatus ? 'selected' : '' ?>><?= e($paymentStatus) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-ghost btn-small" type="submit">Save payment</button>
                </form>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="refund">
                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <button class="btn btn-danger btn-small" type="submit" data-confirm="Process refund/cancellation for this order?">Process refund</button>
                </form>
                <p class="help-text">Use this action when an order needs to be refunded or cancelled after review.</p>
            </div>

            <div class="card card-body">
                <h2>Order items</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr><td><?= e($item['item_name']) ?></td><td><?= (int) $item['quantity'] ?></td><td><?= format_money($item['price']) ?></td><td><?= format_money($item['item_total']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
