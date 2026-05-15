<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'reorder') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, restaurant_id FROM orders WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$orderId, $user['id']]);
        $order = $stmt->fetch();

        if (!$order) {
            set_flash('error', 'Order not found.');
            redirect('orders.php');
        }

        $stmt = $pdo->prepare(
            'SELECT oi.menu_item_id, oi.quantity, oi.item_note
             FROM order_items oi
             JOIN menu_items mi ON mi.id = oi.menu_item_id
             JOIN restaurants r ON r.id = mi.restaurant_id
             WHERE oi.order_id = ?
               AND mi.is_available = 1
               AND r.status = "approved"'
        );
        $stmt->execute([$orderId]);
        $itemsToReorder = $stmt->fetchAll();

        if (!$itemsToReorder) {
            set_flash('error', 'None of the previous items are currently available.');
            redirect('orders.php');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('DELETE FROM cart WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        $insert = $pdo->prepare(
            'INSERT INTO cart (user_id, menu_item_id, quantity, item_note)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), item_note = VALUES(item_note)'
        );
        foreach ($itemsToReorder as $item) {
            $insert->execute([
                $user['id'],
                $item['menu_item_id'],
                min(20, max(1, (int) $item['quantity'])),
                $item['item_note']
            ]);
        }
        $pdo->commit();

        set_flash('success', 'Previous order items were added to your cart.');
        redirect('cart.php');
    }
}

$status = trim($_GET['status'] ?? '');
$validStatuses = ['Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected'];
if ($status !== '' && !in_array($status, $validStatuses, true)) {
    $status = '';
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 8;
$offset = ($page - 1) * $perPage;
$where = ['o.user_id = ?'];
$params = [$user['id']];

if ($status !== '') {
    $where[] = 'o.order_status = ?';
    $params[] = $status;
}

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders o WHERE ' . implode(' AND ', $where));
$countStmt->execute($params);
$totalOrders = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalOrders / $perPage));

$stmt = $pdo->prepare(
    'SELECT o.*, r.name AS restaurant_name, r.image_url,
            p.transaction_id, p.payment_status AS gateway_payment_status,
            da.status AS delivery_status, dr.full_name AS rider_name
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     LEFT JOIN payments p ON p.order_id = o.id
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     LEFT JOIN delivery_riders dr ON dr.id = da.rider_id
     WHERE ' . implode(' AND ', $where) . '
     GROUP BY o.id
     ORDER BY o.created_at DESC
     LIMIT ' . $perPage . ' OFFSET ' . $offset
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$itemsByOrder = [];
$reviewedOrderIds = [];

if ($orders) {
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders) ORDER BY id");
    $itemsStmt->execute($orderIds);
    foreach ($itemsStmt->fetchAll() as $item) {
        $itemsByOrder[(int) $item['order_id']][] = $item;
    }

    $reviewStmt = $pdo->prepare("SELECT order_id FROM reviews WHERE order_id IN ($placeholders)");
    $reviewStmt->execute($orderIds);
    foreach ($reviewStmt->fetchAll() as $review) {
        $reviewedOrderIds[(int) $review['order_id']] = true;
    }
}

$page_title = 'Order History';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Orders</span>
                <h1>Order history</h1>
                <p>Track status and review delivered orders.</p>
            </div>
        </div>

        <form class="filter-bar compact-filter" method="get">
            <select name="status" aria-label="Filter order status">
                <option value="">All statuses</option>
                <?php foreach ($validStatuses as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('orders.php') ?>">Reset</a>
        </form>

        <?php if (!$orders): ?>
            <div class="card empty-state">No orders yet.</div>
        <?php else: ?>
            <div class="grid">
                <?php foreach ($orders as $order): ?>
                    <?php
                    $items = $itemsByOrder[(int) $order['id']] ?? [];
                    $hasReview = isset($reviewedOrderIds[(int) $order['id']]);
                    $statusSteps = ['Pending', 'Preparing', 'Out for delivery', 'Delivered'];
                    $currentStep = array_search($order['order_status'], $statusSteps, true);
                    $isRejected = $order['order_status'] === 'Rejected';
                    ?>
                    <article class="card card-body">
                        <div class="section-header">
                            <div>
                                <h2><?= e($order['order_number']) ?></h2>
                                <p><?= e($order['restaurant_name']) ?> | <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></p>
                            </div>
                            <span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span>
                        </div>
                        <div class="status-track <?= $isRejected ? 'status-track-rejected' : '' ?>">
                            <?php if ($isRejected): ?>
                                <span class="active">Rejected</span>
                            <?php else: ?>
                                <?php foreach ($statusSteps as $index => $step): ?>
                                    <span class="<?= $currentStep !== false && $index <= $currentStep ? 'active' : '' ?>"><?= e($step) ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <?php foreach ($items as $item): ?>
                            <div>
                                <div class="summary-line">
                                    <span><?= (int) $item['quantity'] ?> x <?= e($item['item_name']) ?></span>
                                    <strong><?= format_money($item['item_total']) ?></strong>
                                </div>
                                <?php if (!empty($item['item_note'])): ?>
                                    <p class="help-text order-item-note">Note: <?= e($item['item_note']) ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <div class="summary-line summary-total">
                            <span>Total</span>
                            <span><?= format_money($order['total']) ?></span>
                        </div>
                        <p class="help-text"><?= e($order['delivery_address']) ?></p>
                        <?php if (!empty($order['delivery_time_slot'])): ?>
                            <p class="help-text">Delivery slot: <?= e($order['delivery_time_slot']) ?> | <?= e(delivery_eta_text($order)) ?></p>
                        <?php endif; ?>
                        <p class="help-text">
                            Payment: <?= e($order['payment_method']) ?> - <?= e($order['payment_status']) ?>
                            <?= !empty($order['transaction_id']) ? ' | TXN: ' . e($order['transaction_id']) : '' ?>
                        </p>
                        <?php if (!empty($order['delivery_status'])): ?>
                            <p class="help-text">Rider: <?= e($order['rider_name'] ?: 'Assigned') ?> | Delivery: <?= e($order['delivery_status']) ?></p>
                        <?php endif; ?>
                        <div class="actions">
                            <a class="btn btn-ghost btn-small" href="<?= url('tracking.php?order_id=' . $order['id']) ?>">Track live</a>
                            <a class="btn btn-ghost btn-small" href="<?= url('invoice.php?order_id=' . $order['id']) ?>">Download invoice</a>
                            <a class="btn btn-ghost btn-small" href="<?= url('chat.php?order_id=' . $order['id'] . '&with=restaurant') ?>">Chat restaurant</a>
                            <?php if (!empty($order['delivery_status'])): ?>
                                <a class="btn btn-ghost btn-small" href="<?= url('chat.php?order_id=' . $order['id'] . '&with=rider') ?>">Chat rider</a>
                            <?php endif; ?>
                            <?php if ($order['order_status'] === 'Delivered'): ?>
                                <a class="btn btn-primary btn-small" href="<?= url('review.php?order_id=' . $order['id']) ?>">
                                    <?= $hasReview ? 'Edit review' : 'Write review' ?>
                                </a>
                                <a class="btn btn-ghost btn-small" href="<?= url('refunds.php?order_id=' . $order['id']) ?>">Request refund</a>
                            <?php endif; ?>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reorder">
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <button class="btn btn-ghost btn-small" type="submit">Reorder</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a class="<?= $page === $i ? 'active' : '' ?>" href="<?= url('orders.php?page=' . $i . ($status !== '' ? '&status=' . urlencode($status) : '')) ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
