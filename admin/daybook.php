<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$allowedStatuses = ['Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected'];

$isValidDate = static function ($date) {
    $parsed = DateTime::createFromFormat('Y-m-d', (string) $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
};

$selectedDate = $isValidDate($_GET['date'] ?? $_POST['operation_date'] ?? '')
    ? ($_GET['date'] ?? $_POST['operation_date'])
    : date('Y-m-d');
$dayStart = $selectedDate . ' 00:00:00';
$dayEnd = date('Y-m-d', strtotime($selectedDate . ' +1 day')) . ' 00:00:00';
$prevDate = date('Y-m-d', strtotime($selectedDate . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($selectedDate . ' +1 day'));

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $orderId = (int) ($_POST['order_id'] ?? 0);

    $stmt = $pdo->prepare(
        'SELECT o.*, u.phone AS customer_phone, u.name AS customer_name, r.name AS restaurant_name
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
        redirect('admin/daybook.php?date=' . urlencode($selectedDate));
    }

    if ($action === 'update_order_status') {
        $nextStatus = $_POST['order_status'] ?? '';
        if (!in_array($nextStatus, $allowedStatuses, true)) {
            set_flash('error', 'Choose a valid order status.');
        } elseif (!can_transition_order_status($order['order_status'], $nextStatus)) {
            set_flash('error', 'Invalid order status change.');
        } else {
            $stmt = $pdo->prepare('UPDATE orders SET order_status = ? WHERE id = ?');
            $stmt->execute([$nextStatus, $orderId]);
            create_notification($pdo, 'customer', $order['user_id'], 'Order status updated', 'Your order ' . $order['order_number'] . ' is now ' . $nextStatus . '.', 'orders.php');
            set_flash('success', 'Order status updated.');
        }
    }

    if ($action === 'assign_rider') {
        $riderId = (int) ($_POST['rider_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM delivery_riders WHERE id = ? AND status = 'approved' LIMIT 1");
        $stmt->execute([$riderId]);
        $riderRow = $stmt->fetch();

        if (!$riderRow) {
            set_flash('error', 'Choose an approved rider.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO delivery_assignments (order_id, rider_id, assigned_by, status, delivery_fee, notes)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE rider_id = VALUES(rider_id), assigned_by = VALUES(assigned_by),
                    status = IF(status = "Delivered", status, "Pending"),
                    delivery_fee = VALUES(delivery_fee), notes = VALUES(notes), assigned_at = CURRENT_TIMESTAMP'
            );
            $stmt->execute([$orderId, $riderId, $admin['id'], 'Pending', delivery_fee_amount(), 'Assigned from daily operations']);
            $assignment = active_delivery_assignment($pdo, $orderId);
            if ($assignment) {
                log_delivery_tracking($pdo, $assignment, 'Pending', 'Rider assigned from daily operations.');
            }
            create_notification($pdo, 'rider', $riderId, 'New delivery assignment', 'Order ' . $order['order_number'] . ' has been assigned to you.', 'delivery/orders.php');
            create_notification($pdo, 'customer', $order['user_id'], 'Rider assigned', 'A delivery rider has been assigned to your order ' . $order['order_number'] . '.', 'tracking.php?order_id=' . $orderId);
            simulated_sms($pdo, $order['customer_phone'], 'customer', $order['user_id'], 'Muncho: Rider assigned for order ' . $order['order_number'] . '.');
            set_flash('success', 'Rider assigned.');
        }
    }

    if ($action === 'mark_cod_paid') {
        if ($order['payment_method'] !== 'Cash on Delivery') {
            set_flash('error', 'Only Cash on Delivery orders can be collected here.');
        } elseif ($order['payment_status'] === 'Paid') {
            set_flash('success', 'COD payment was already marked as paid.');
        } else {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE orders SET payment_status = 'Paid' WHERE id = ?");
            $stmt->execute([$orderId]);

            $payment = latest_payment_for_order($pdo, $orderId);
            if ($payment) {
                $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'Completed', paid_at = COALESCE(paid_at, NOW()), gateway_response = 'COD collected from daily operations' WHERE id = ?");
                $stmt->execute([$payment['id']]);
            } else {
                record_payment($pdo, $orderId, $order['user_id'], 'Cash on Delivery', $order['total'], 'Completed', 'COD collected from daily operations');
            }

            $stmt = $pdo->prepare("SELECT id FROM platform_finance_ledger WHERE entry_type = 'income' AND reference_type = 'order' AND reference_id = ? LIMIT 1");
            $stmt->execute([$orderId]);
            if (!$stmt->fetchColumn()) {
                record_finance_ledger($pdo, 'income', 'in', $order['total'], 'COD collected for order ' . $order['order_number'], $admin['id'], 'COD Collection', 'order', $orderId);
            }

            $pdo->commit();
            set_flash('success', 'COD payment marked collected.');
        }
    }

    redirect('admin/daybook.php?date=' . urlencode($selectedDate));
}

$dailyStatsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS orders_count,
        COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN total ELSE 0 END), 0) AS gross_sales,
        SUM(order_status = 'Pending') AS pending_orders,
        SUM(order_status = 'Preparing') AS preparing_orders,
        SUM(order_status = 'Out for delivery') AS out_orders,
        SUM(order_status = 'Delivered') AS delivered_orders,
        SUM(payment_status = 'Paid') AS paid_orders,
        COALESCE(SUM(CASE WHEN payment_method = 'Cash on Delivery' AND payment_status <> 'Paid' AND order_status <> 'Rejected' THEN total ELSE 0 END), 0) AS cod_pending_value
     FROM orders
     WHERE created_at >= ? AND created_at < ?"
);
$dailyStatsStmt->execute([$dayStart, $dayEnd]);
$dailyStats = $dailyStatsStmt->fetch();

$opsStats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM orders o LEFT JOIN delivery_assignments da ON da.order_id = o.id WHERE o.order_status IN ('Pending','Preparing','Out for delivery') AND da.id IS NULL) AS unassigned_orders,
        (SELECT COUNT(*) FROM delivery_assignments WHERE status IN ('Pending','Accepted','Picked Up','On The Way')) AS active_deliveries,
        (SELECT COUNT(*) FROM refund_requests WHERE status = 'pending') AS pending_refunds,
        (SELECT COUNT(*) FROM delivery_riders WHERE availability_status = 'Online' AND status = 'approved') AS online_riders,
        (SELECT COUNT(*) FROM users WHERE created_at >= CURDATE()) AS new_customers_today,
        (SELECT COUNT(*) FROM restaurants WHERE status = 'pending') AS pending_restaurants"
)->fetch();

$paymentStatsStmt = $pdo->prepare(
    "SELECT payment_method, payment_status, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount
     FROM payments
     WHERE created_at >= ? AND created_at < ?
     GROUP BY payment_method, payment_status
     ORDER BY payment_method, payment_status"
);
$paymentStatsStmt->execute([$dayStart, $dayEnd]);
$paymentStats = $paymentStatsStmt->fetchAll();

$ordersStmt = $pdo->prepare(
    "SELECT o.*, u.name AS customer_name, u.phone AS customer_phone, r.name AS restaurant_name, r.city AS restaurant_city,
            da.status AS delivery_status, da.rider_id, dr.full_name AS rider_name, p.transaction_id
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     LEFT JOIN delivery_riders dr ON dr.id = da.rider_id
     LEFT JOIN payments p ON p.id = (SELECT MAX(lp.id) FROM payments lp WHERE lp.order_id = o.id)
     WHERE (o.created_at >= ? AND o.created_at < ?)
        OR o.order_status IN ('Pending','Preparing','Out for delivery')
        OR (o.payment_method = 'Cash on Delivery' AND o.payment_status <> 'Paid' AND o.order_status <> 'Rejected')
     ORDER BY FIELD(o.order_status, 'Pending','Preparing','Out for delivery','Delivered','Rejected'), o.created_at DESC"
);
$ordersStmt->execute([$dayStart, $dayEnd]);
$orders = $ordersStmt->fetchAll();

$riders = $pdo->query(
    "SELECT id, full_name, city, vehicle_type, availability_status
     FROM delivery_riders
     WHERE status = 'approved'
     ORDER BY availability_status = 'Online' DESC, city, full_name"
)->fetchAll();

$riderRowsStmt = $pdo->prepare(
    "SELECT dr.full_name, dr.availability_status,
            COUNT(da.id) AS assigned_count,
            SUM(da.status = 'Delivered') AS delivered_count,
            COALESCE(SUM(CASE WHEN da.status = 'Delivered' THEN da.delivery_fee ELSE 0 END), 0) AS earned
     FROM delivery_riders dr
     LEFT JOIN delivery_assignments da ON da.rider_id = dr.id AND da.assigned_at >= ? AND da.assigned_at < ?
     WHERE dr.status = 'approved'
     GROUP BY dr.id
     ORDER BY assigned_count DESC, dr.availability_status = 'Online' DESC, dr.full_name
     LIMIT 12"
);
$riderRowsStmt->execute([$dayStart, $dayEnd]);
$riderRows = $riderRowsStmt->fetchAll();

$refundsStmt = $pdo->prepare(
    "SELECT rr.*, o.order_number, u.name AS customer_name, r.name AS restaurant_name
     FROM refund_requests rr
     JOIN orders o ON o.id = rr.order_id
     JOIN users u ON u.id = rr.user_id
     JOIN restaurants r ON r.id = rr.restaurant_id
     WHERE rr.requested_at >= ? AND rr.requested_at < ?
        OR rr.status = 'pending'
     ORDER BY rr.status = 'pending' DESC, rr.requested_at DESC
     LIMIT 12"
);
$refundsStmt->execute([$dayStart, $dayEnd]);
$refunds = $refundsStmt->fetchAll();

$page_title = 'Daily Operations';
require_once __DIR__ . '/../includes/header.php';
$active = 'daybook.php';
?>

<section class="container dashboard-shell admin-dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Daily Ops</span>
                <h1>Daily operations</h1>
                <p>Run the business day by day: orders, riders, COD, refunds, and payment health.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-ghost" href="<?= url('admin/daybook.php?date=' . urlencode($prevDate)) ?>">Previous day</a>
                <a class="btn btn-ghost" href="<?= url('admin/daybook.php?date=' . urlencode($nextDate)) ?>">Next day</a>
                <a class="btn btn-ghost" href="<?= url('admin/daily_close.php?date=' . urlencode($selectedDate)) ?>">Close day</a>
                <a class="btn btn-primary" href="<?= url('admin/orders.php') ?>">All orders</a>
            </div>
        </div>

        <form class="filter-bar compact-filter daybook-date-filter" method="get">
            <input type="date" name="date" value="<?= e($selectedDate) ?>">
            <button class="btn btn-primary" type="submit">View day</button>
            <a class="btn btn-ghost" href="<?= url('admin/daybook.php') ?>">Today</a>
        </form>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Orders on day</span><strong><?= (int) $dailyStats['orders_count'] ?></strong><small><?= e(date('d M Y', strtotime($selectedDate))) ?></small></div>
            <div class="card stat-card admin-stat-card"><span>Gross sales</span><strong><?= format_money($dailyStats['gross_sales']) ?></strong><small>Non-rejected orders</small></div>
            <div class="card stat-card admin-stat-card"><span>Pending/preparing</span><strong><?= (int) $dailyStats['pending_orders'] + (int) $dailyStats['preparing_orders'] ?></strong><small>Kitchen attention</small></div>
            <div class="card stat-card admin-stat-card"><span>Out for delivery</span><strong><?= (int) $dailyStats['out_orders'] ?></strong><small>On route</small></div>
            <div class="card stat-card admin-stat-card"><span>Delivered</span><strong><?= (int) $dailyStats['delivered_orders'] ?></strong><small>Completed orders</small></div>
            <div class="card stat-card admin-stat-card"><span>COD pending</span><strong><?= format_money($dailyStats['cod_pending_value']) ?></strong><small>Need collection</small></div>
            <div class="card stat-card admin-stat-card"><span>Unassigned</span><strong><?= (int) $opsStats['unassigned_orders'] ?></strong><small>Need rider</small></div>
            <div class="card stat-card admin-stat-card"><span>Pending refunds</span><strong><?= (int) $opsStats['pending_refunds'] ?></strong><small>Need decision</small></div>
        </div>

        <article class="card card-body daybook-workflow-card">
            <div class="admin-card-title">
                <div>
                    <h2>Business day checklist</h2>
                    <p>Close the selected day with rider, cash, refund, approval, and finance checks.</p>
                </div>
                <a class="btn btn-ghost btn-small" href="<?= url('admin/finance.php?date_from=' . urlencode($selectedDate) . '&date_to=' . urlencode($selectedDate)) ?>">Open day finance</a>
            </div>
            <div class="daybook-workflow-grid">
                <a href="<?= url('admin/daybook.php?date=' . urlencode($selectedDate) . '#order-queue') ?>">
                    <span><?= (int) $opsStats['unassigned_orders'] ?></span>
                    <strong>Assign open riders</strong>
                    <small>Orders waiting for delivery ownership</small>
                </a>
                <a href="<?= url('admin/daybook.php?date=' . urlencode($selectedDate) . '#order-queue') ?>">
                    <span><?= format_money($dailyStats['cod_pending_value']) ?></span>
                    <strong>Collect COD</strong>
                    <small>Cash still not marked paid</small>
                </a>
                <a href="<?= url('admin/refunds.php?status=pending') ?>">
                    <span><?= (int) $opsStats['pending_refunds'] ?></span>
                    <strong>Resolve refunds</strong>
                    <small>Customer refund decisions pending</small>
                </a>
                <a href="<?= url('admin/restaurants.php?status=pending') ?>">
                    <span><?= (int) $opsStats['pending_restaurants'] ?></span>
                    <strong>Review sellers</strong>
                    <small>Restaurant approvals pending</small>
                </a>
                <a href="<?= url('admin/daily_close.php?date=' . urlencode($selectedDate)) ?>">
                    <span><?= e(date('d M', strtotime($selectedDate))) ?></span>
                    <strong>Close business day</strong>
                    <small>Save sales, COD, payouts, and profit snapshot</small>
                </a>
            </div>
        </article>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body">
                <div class="admin-card-title">
                    <div>
                        <h2>Daily payment mix</h2>
                        <p>Payments created on this selected business day.</p>
                    </div>
                    <a class="btn btn-ghost btn-small" href="<?= url('admin/payments.php') ?>">Payments</a>
                </div>
                <div class="admin-mini-list">
                    <?php foreach ($paymentStats as $payment): ?>
                        <div class="daybook-mini-row">
                            <strong><?= e($payment['payment_method']) ?> - <?= e($payment['payment_status']) ?></strong>
                            <span><?= (int) $payment['total'] ?> payments | <?= format_money($payment['amount']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$paymentStats): ?>
                        <p class="help-text">No payments recorded for this day.</p>
                    <?php endif; ?>
                </div>
            </article>

            <article class="card card-body">
                <div class="admin-card-title">
                    <div>
                        <h2>Rider activity</h2>
                        <p>Assignments and delivery earnings for the selected day.</p>
                    </div>
                    <a class="btn btn-ghost btn-small" href="<?= url('admin/riders.php') ?>">Riders</a>
                </div>
                <div class="admin-mini-list">
                    <?php foreach ($riderRows as $riderRow): ?>
                        <div class="daybook-mini-row">
                            <strong><?= e($riderRow['full_name']) ?> <span class="badge badge-<?= $riderRow['availability_status'] === 'Online' ? 'success' : 'neutral' ?>"><?= e($riderRow['availability_status']) ?></span></strong>
                            <span><?= (int) $riderRow['assigned_count'] ?> assigned | <?= (int) $riderRow['delivered_count'] ?> delivered | <?= format_money($riderRow['earned']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$riderRows): ?>
                        <p class="help-text">No rider records yet.</p>
                    <?php endif; ?>
                </div>
            </article>
        </div>

        <div class="section-header admin-section-header" id="order-queue">
            <div>
                <h2>Operational order queue</h2>
                <p>Includes selected day orders plus still-open orders from previous days.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/delivery_assign.php') ?>">Bulk rider assignment</a>
        </div>

        <div class="table-wrap admin-table-wrap daybook-order-table">
            <table>
                <thead>
                <tr>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Restaurant</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Rider</th>
                    <th>Update</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $order): ?>
                    <?php
                    $nextStatuses = array_values(array_filter($allowedStatuses, function ($next) use ($order) {
                        return can_transition_order_status($order['order_status'], $next);
                    }));
                    ?>
                    <tr>
                        <td><strong><?= e($order['order_number']) ?></strong><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span><br><span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span></td>
                        <td><?= e($order['customer_name']) ?><br><span class="help-text"><?= e($order['customer_phone']) ?></span></td>
                        <td><?= e($order['restaurant_name']) ?></td>
                        <td><?= format_money($order['total']) ?></td>
                        <td><?= e($order['payment_method']) ?><br><span class="badge badge-<?= status_class($order['payment_status']) ?>"><?= e($order['payment_status']) ?></span><?= $order['transaction_id'] ? '<br><span class="help-text">' . e($order['transaction_id']) . '</span>' : '' ?></td>
                        <td><?= $order['rider_name'] ? e($order['rider_name']) . '<br><span class="help-text">' . e($order['delivery_status']) . '</span>' : '<span class="badge badge-warning">Unassigned</span>' ?></td>
                        <td>
                            <form class="actions daybook-inline-form" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_order_status">
                                <input type="hidden" name="operation_date" value="<?= e($selectedDate) ?>">
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <select name="order_status">
                                    <?php foreach ($nextStatuses as $status): ?>
                                        <option value="<?= e($status) ?>" <?= $order['order_status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-ghost btn-small" type="submit" <?= count($nextStatuses) <= 1 ? 'disabled' : '' ?>>Save</button>
                            </form>
                        </td>
                        <td>
                            <div class="daybook-action-stack">
                                <?php if (!in_array($order['order_status'], ['Delivered', 'Rejected'], true)): ?>
                                    <form class="actions daybook-inline-form" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="assign_rider">
                                        <input type="hidden" name="operation_date" value="<?= e($selectedDate) ?>">
                                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                        <select name="rider_id" required>
                                            <option value="">Rider</option>
                                            <?php foreach ($riders as $rider): ?>
                                                <option value="<?= (int) $rider['id'] ?>" <?= (int) $order['rider_id'] === (int) $rider['id'] ? 'selected' : '' ?>>
                                                    <?= e($rider['full_name']) ?> - <?= e($rider['city']) ?> - <?= e($rider['availability_status']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="btn btn-primary btn-small" type="submit"><?= $order['rider_id'] ? 'Reassign' : 'Assign' ?></button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($order['payment_method'] === 'Cash on Delivery' && $order['payment_status'] !== 'Paid' && $order['order_status'] !== 'Rejected'): ?>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_cod_paid">
                                        <input type="hidden" name="operation_date" value="<?= e($selectedDate) ?>">
                                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                        <button class="btn btn-secondary btn-small" type="submit">Collect COD</button>
                                    </form>
                                <?php endif; ?>

                                <a class="btn btn-ghost btn-small" href="<?= url('admin/order_view.php?id=' . $order['id']) ?>">Open</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$orders): ?>
                    <tr><td colspan="8">No orders found for this day.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Refund watch</h2>
                <p>Refunds requested on the selected day plus unresolved pending requests.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/refunds.php') ?>">Manage refunds</a>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Customer</th><th>Restaurant</th><th>Reason</th><th>Amount</th><th>Status</th><th>Open</th></tr></thead>
                <tbody>
                <?php foreach ($refunds as $refund): ?>
                    <tr>
                        <td><?= e($refund['order_number']) ?><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($refund['requested_at']))) ?></span></td>
                        <td><?= e($refund['customer_name']) ?></td>
                        <td><?= e($refund['restaurant_name']) ?></td>
                        <td><?= e(ucwords($refund['reason'])) ?><br><span class="help-text"><?= e($refund['details']) ?></span></td>
                        <td><?= format_money($refund['amount']) ?></td>
                        <td><span class="badge badge-<?= status_class($refund['status']) ?>"><?= e($refund['status']) ?></span></td>
                        <td><a class="btn btn-ghost btn-small" href="<?= url('admin/refunds.php?status=' . urlencode($refund['status'])) ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$refunds): ?>
                    <tr><td colspan="7">No refund activity for this day.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
