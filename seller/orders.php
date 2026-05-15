<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$allowedStatuses = ['Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected'];
$statusFilter = trim($_GET['status'] ?? '');
$q = trim($_GET['q'] ?? '');
if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

if (is_post()) {
    verify_csrf();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $status = $_POST['order_status'] ?? '';

    if (in_array($status, $allowedStatuses, true)) {
        $stmt = $pdo->prepare('SELECT order_status, user_id, order_number FROM orders WHERE id = ? AND restaurant_id = ? LIMIT 1');
        $stmt->execute([$orderId, $restaurant['id']]);
        $order = $stmt->fetch();
        $currentStatus = $order['order_status'] ?? null;

        if (!$currentStatus) {
            set_flash('error', 'Order not found.');
        } elseif (!can_transition_order_status($currentStatus, $status)) {
            set_flash('error', 'Invalid status change. Follow the normal order workflow.');
        } else {
            $stmt = $pdo->prepare('UPDATE orders SET order_status = ? WHERE id = ? AND restaurant_id = ?');
            $stmt->execute([$status, $orderId, $restaurant['id']]);
            create_notification(
                $pdo,
                'customer',
                $order['user_id'],
                'Order ' . strtolower($status),
                'Your order ' . $order['order_number'] . ' is now ' . $status . '.',
                'orders.php'
            );
            set_flash('success', 'Order status updated.');
        }
    }
    redirect('seller/orders.php' . ($statusFilter !== '' ? '?status=' . urlencode($statusFilter) : ''));
}

$where = ['o.restaurant_id = ?'];
$params = [$restaurant['id']];
if ($statusFilter !== '') {
    $where[] = 'o.order_status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(o.order_number LIKE ? OR u.name LIKE ? OR u.phone LIKE ? OR o.delivery_address LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term, $term);
}

$stmt = $pdo->prepare(
    'SELECT o.*, u.name AS customer_name, u.phone AS customer_phone,
            da.rider_id, dr.full_name AS rider_name
     FROM orders o
     JOIN users u ON u.id = o.user_id
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     LEFT JOIN delivery_riders dr ON dr.id = da.rider_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY o.created_at DESC'
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$itemsByOrder = [];
if ($orders) {
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders) ORDER BY id");
    $itemsStmt->execute($orderIds);
    foreach ($itemsStmt->fetchAll() as $item) {
        $itemsByOrder[(int) $item['order_id']][] = $item;
    }
}

$page_title = 'Restaurant Orders';
require_once __DIR__ . '/../includes/header.php';
$active = 'orders.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Orders</span>
                <h1>Customer orders</h1>
                <p>Accept, reject, and move orders through delivery statuses.</p>
            </div>
        </div>

        <form class="filter-bar compact-filter" method="get">
            <input name="q" value="<?= e($q) ?>" placeholder="Search order, customer, address">
            <select name="status" aria-label="Filter orders by status">
                <option value="">All statuses</option>
                <?php foreach ($allowedStatuses as $option): ?>
                    <option value="<?= e($option) ?>" <?= $statusFilter === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('seller/orders.php') ?>">Reset</a>
        </form>

        <?php if (!$orders): ?>
            <div class="card empty-state">No customer orders yet.</div>
        <?php endif; ?>

        <div class="grid">
            <?php foreach ($orders as $order): ?>
                <?php
                $items = $itemsByOrder[(int) $order['id']] ?? [];
                $nextStatuses = array_values(array_filter($allowedStatuses, function ($next) use ($order) {
                    return can_transition_order_status($order['order_status'], $next);
                }));
                ?>
                <article class="card card-body seller-order-card">
                    <div class="section-header">
                        <div>
                            <h2><?= e($order['order_number']) ?></h2>
                            <p><?= e($order['customer_name']) ?> | <?= e($order['customer_phone']) ?> | <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></p>
                        </div>
                        <span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span>
                    </div>

                    <?php foreach ($items as $item): ?>
                        <div class="summary-line">
                            <span><?= (int) $item['quantity'] ?> x <?= e($item['item_name']) ?></span>
                            <strong><?= format_money($item['item_total']) ?></strong>
                        </div>
                    <?php endforeach; ?>

                    <div class="summary-line summary-total">
                        <span>Total</span>
                        <span><?= format_money($order['total']) ?></span>
                    </div>
                    <p class="help-text"><?= e($order['delivery_address']) ?></p>
                    <p class="help-text">Payment: <?= e($order['payment_method']) ?> - <?= e($order['payment_status']) ?></p>
                    <?php if (!empty($order['rider_id'])): ?>
                        <p class="help-text">Rider: <?= e($order['rider_name'] ?: 'Assigned') ?></p>
                    <?php endif; ?>
                    <?php if ($order['customer_note']): ?>
                        <p><strong>Note:</strong> <?= e($order['customer_note']) ?></p>
                    <?php endif; ?>

                    <form class="actions" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <input type="hidden" name="current_filter" value="<?= e($statusFilter) ?>">
                        <select name="order_status">
                            <?php foreach ($nextStatuses as $status): ?>
                                <option value="<?= e($status) ?>" <?= $order['order_status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary btn-small <?= count($nextStatuses) <= 1 ? 'disabled' : '' ?>" type="submit" <?= count($nextStatuses) <= 1 ? 'disabled' : '' ?>>Update status</button>
                    </form>
                    <div class="actions" style="margin-top: 10px;">
                        <a class="btn btn-ghost btn-small" href="<?= url('chat.php?order_id=' . $order['id'] . '&with=customer') ?>">Chat customer</a>
                        <?php if (!empty($order['rider_id'])): ?>
                            <a class="btn btn-ghost btn-small" href="<?= url('chat.php?order_id=' . $order['id'] . '&with=rider') ?>">Chat rider</a>
                        <?php endif; ?>
                    </div>
                    <?php if ($order['order_status'] === 'Pending'): ?>
                        <div class="actions" style="margin-top: 10px;">
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <input type="hidden" name="order_status" value="Preparing">
                                <button class="btn btn-secondary btn-small" type="submit">Accept order</button>
                            </form>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <input type="hidden" name="order_status" value="Rejected">
                                <button class="btn btn-danger btn-small" type="submit">Reject order</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
