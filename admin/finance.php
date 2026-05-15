<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$errors = [];

$isValidDate = static function ($date) {
    $parsed = DateTime::createFromFormat('Y-m-d', (string) $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
};

$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$dateFrom = $isValidDate($_GET['date_from'] ?? $_POST['date_from'] ?? '') ? ($_GET['date_from'] ?? $_POST['date_from']) : $monthStart;
$dateTo = $isValidDate($_GET['date_to'] ?? $_POST['date_to'] ?? '') ? ($_GET['date_to'] ?? $_POST['date_to']) : $today;
if ($dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}
$dateToExclusive = date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00';

$commissionRate = (float) platform_setting_value($pdo, 'commission_percent', 12);
$taxRate = (float) platform_setting_value($pdo, 'tax_percent', 5);
$payoutMethods = ['Bank Transfer', 'Cash', 'JazzCash', 'Easypaisa', 'Wallet Adjustment'];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'ledger_entry') {
        $entryType = $_POST['entry_type'] ?? 'capital';
        $amount = (float) ($_POST['amount'] ?? 0);
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $direction = $entryType === 'expense' ? 'out' : ($_POST['direction'] ?? 'in');

        if (!in_array($entryType, ['capital', 'expense', 'adjustment'], true)) {
            $errors[] = 'Choose a valid finance entry type.';
        }
        if ($amount <= 0) {
            $errors[] = 'Amount must be greater than zero.';
        }
        if ($description === '') {
            $errors[] = 'Description is required.';
        }

        if (!$errors) {
            record_finance_ledger($pdo, $entryType, $direction, $amount, $description, $admin['id'], $category);
            set_flash('success', 'Finance entry saved.');
            redirect('admin/finance.php');
        }
    }

    if ($action === 'mark_cod_paid') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND payment_method = 'Cash on Delivery' LIMIT 1");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            $errors[] = 'COD order not found.';
        } else {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE orders SET payment_status = 'Paid' WHERE id = ?");
            $stmt->execute([$orderId]);

            $payment = latest_payment_for_order($pdo, $orderId);
            if ($payment) {
                $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'Completed', paid_at = COALESCE(paid_at, NOW()), gateway_response = 'COD collected by admin' WHERE id = ?");
                $stmt->execute([$payment['id']]);
            } else {
                record_payment($pdo, $orderId, $order['user_id'], 'Cash on Delivery', $order['total'], 'Completed', 'COD collected by admin');
            }

            record_finance_ledger($pdo, 'income', 'in', $order['total'], 'COD collected for order ' . $order['order_number'], $admin['id'], 'COD Collection', 'order', $orderId);
            $pdo->commit();
            set_flash('success', 'COD payment marked as collected.');
            redirect('admin/finance.php');
        }
    }

    if ($action === 'create_seller_payout') {
        $restaurantId = (int) ($_POST['restaurant_id'] ?? 0);
        $method = in_array($_POST['payout_method'] ?? '', $payoutMethods, true) ? $_POST['payout_method'] : 'Bank Transfer';
        $notes = trim($_POST['notes'] ?? '');

        $stmt = $pdo->prepare('SELECT id, name FROM restaurants WHERE id = ? LIMIT 1');
        $stmt->execute([$restaurantId]);
        $restaurant = $stmt->fetch();

        if (!$restaurant) {
            $errors[] = 'Choose a valid restaurant.';
        }

        $stmt = $pdo->prepare("SELECT id FROM seller_payouts WHERE restaurant_id = ? AND date_from = ? AND date_to = ? AND status <> 'cancelled' LIMIT 1");
        $stmt->execute([$restaurantId, $dateFrom, $dateTo]);
        if ($stmt->fetchColumn()) {
            $errors[] = 'A seller payout already exists for this restaurant and date range.';
        }

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS orders_count,
                    COALESCE(SUM(subtotal), 0) AS subtotal,
                    COALESCE(SUM(discount_amount), 0) AS discounts
             FROM orders
             WHERE restaurant_id = ?
               AND order_status = 'Delivered'
               AND payment_status = 'Paid'
               AND created_at >= ?
               AND created_at < ?"
        );
        $stmt->execute([$restaurantId, $dateFrom . ' 00:00:00', $dateToExclusive]);
        $payoutBase = $stmt->fetch();
        $itemRevenue = max(0, (float) $payoutBase['subtotal'] - (float) $payoutBase['discounts']);
        $commission = round(($itemRevenue * $commissionRate) / 100, 2);
        $payoutAmount = max(0, $itemRevenue - $commission);

        if ($payoutAmount <= 0) {
            $errors[] = 'No payable delivered/paid orders found for this seller in this date range.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare(
                'INSERT INTO seller_payouts
                    (restaurant_id, date_from, date_to, orders_count, item_revenue, commission_amount, payout_amount, status, payout_method, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $restaurantId,
                $dateFrom,
                $dateTo,
                (int) $payoutBase['orders_count'],
                $itemRevenue,
                $commission,
                $payoutAmount,
                'pending',
                $method,
                $notes,
                $admin['id'],
            ]);
            set_flash('success', 'Seller payout created for ' . $restaurant['name'] . '.');
            redirect('admin/finance.php');
        }
    }

    if ($action === 'pay_seller_payout') {
        $payoutId = (int) ($_POST['payout_id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT sp.*, r.name AS restaurant_name
             FROM seller_payouts sp
             JOIN restaurants r ON r.id = sp.restaurant_id
             WHERE sp.id = ? AND sp.status = 'pending'
             LIMIT 1"
        );
        $stmt->execute([$payoutId]);
        $payout = $stmt->fetch();

        if (!$payout) {
            $errors[] = 'Pending seller payout not found.';
        } else {
            $transactionId = generate_transaction_id('SP');
            $stmt = $pdo->prepare("UPDATE seller_payouts SET status = 'paid', transaction_id = ?, paid_at = NOW() WHERE id = ?");
            $stmt->execute([$transactionId, $payoutId]);
            record_finance_ledger($pdo, 'seller_payout', 'out', $payout['payout_amount'], 'Seller payout to ' . $payout['restaurant_name'], $admin['id'], 'Seller Payout', 'seller_payout', $payoutId);
            create_notification($pdo, 'seller', $payout['restaurant_id'], 'Seller payout paid', 'Your payout of ' . format_money($payout['payout_amount']) . ' has been marked paid.', 'seller/earnings.php');
            set_flash('success', 'Seller payout marked as paid.');
            redirect('admin/finance.php');
        }
    }

    if ($action === 'create_rider_payout') {
        $riderId = (int) ($_POST['rider_id'] ?? 0);
        $method = in_array($_POST['payout_method'] ?? '', $payoutMethods, true) ? $_POST['payout_method'] : 'Cash';
        $notes = trim($_POST['notes'] ?? '');

        $stmt = $pdo->prepare('SELECT id, full_name FROM delivery_riders WHERE id = ? LIMIT 1');
        $stmt->execute([$riderId]);
        $riderRow = $stmt->fetch();

        if (!$riderRow) {
            $errors[] = 'Choose a valid rider.';
        }

        $stmt = $pdo->prepare("SELECT id FROM rider_payouts WHERE rider_id = ? AND date_from = ? AND date_to = ? AND status <> 'cancelled' LIMIT 1");
        $stmt->execute([$riderId, $dateFrom, $dateTo]);
        if ($stmt->fetchColumn()) {
            $errors[] = 'A rider payout already exists for this rider and date range.';
        }

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS deliveries_count, COALESCE(SUM(amount), 0) AS payout_amount
             FROM delivery_earnings
             WHERE rider_id = ?
               AND status = 'pending'
               AND earning_date >= ?
               AND earning_date <= ?"
        );
        $stmt->execute([$riderId, $dateFrom, $dateTo]);
        $payoutBase = $stmt->fetch();

        if ((float) $payoutBase['payout_amount'] <= 0) {
            $errors[] = 'No pending rider earnings found in this date range.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare(
                'INSERT INTO rider_payouts
                    (rider_id, date_from, date_to, deliveries_count, payout_amount, status, payout_method, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $riderId,
                $dateFrom,
                $dateTo,
                (int) $payoutBase['deliveries_count'],
                (float) $payoutBase['payout_amount'],
                'pending',
                $method,
                $notes,
                $admin['id'],
            ]);
            set_flash('success', 'Rider payout created for ' . $riderRow['full_name'] . '.');
            redirect('admin/finance.php');
        }
    }

    if ($action === 'pay_rider_payout') {
        $payoutId = (int) ($_POST['payout_id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT rp.*, dr.full_name AS rider_name
             FROM rider_payouts rp
             JOIN delivery_riders dr ON dr.id = rp.rider_id
             WHERE rp.id = ? AND rp.status = 'pending'
             LIMIT 1"
        );
        $stmt->execute([$payoutId]);
        $payout = $stmt->fetch();

        if (!$payout) {
            $errors[] = 'Pending rider payout not found.';
        } else {
            $transactionId = generate_transaction_id('RP');
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE rider_payouts SET status = 'paid', transaction_id = ?, paid_at = NOW() WHERE id = ?");
            $stmt->execute([$transactionId, $payoutId]);
            $stmt = $pdo->prepare(
                "UPDATE delivery_earnings
                 SET status = 'paid'
                 WHERE rider_id = ?
                   AND status = 'pending'
                   AND earning_date >= ?
                   AND earning_date <= ?"
            );
            $stmt->execute([$payout['rider_id'], $payout['date_from'], $payout['date_to']]);
            record_finance_ledger($pdo, 'rider_payout', 'out', $payout['payout_amount'], 'Rider payout to ' . $payout['rider_name'], $admin['id'], 'Rider Payout', 'rider_payout', $payoutId);
            create_notification($pdo, 'rider', $payout['rider_id'], 'Rider payout paid', 'Your delivery payout of ' . format_money($payout['payout_amount']) . ' has been marked paid.', 'delivery/earnings.php');
            $pdo->commit();
            set_flash('success', 'Rider payout marked as paid.');
            redirect('admin/finance.php');
        }
    }
}

$allowedStatuses = ['Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected'];
$paymentStatuses = ['Unpaid', 'Paid', 'Failed', 'Refund Pending', 'Refunded'];
$statusFilter = trim($_GET['status'] ?? '');
$paymentFilter = trim($_GET['payment_status'] ?? '');

$whereParts = ['o.created_at >= ?', 'o.created_at < ?'];
$params = [$dateFrom . ' 00:00:00', $dateToExclusive];
if (in_array($statusFilter, $allowedStatuses, true)) {
    $whereParts[] = 'o.order_status = ?';
    $params[] = $statusFilter;
}
if (in_array($paymentFilter, $paymentStatuses, true)) {
    $whereParts[] = 'o.payment_status = ?';
    $params[] = $paymentFilter;
}
$where = 'WHERE ' . implode(' AND ', $whereParts);

$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        SUM(o.order_status <> 'Rejected') AS valid_orders,
        COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.subtotal ELSE 0 END), 0) AS subtotal,
        COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.discount_amount ELSE 0 END), 0) AS discounts,
        COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.delivery_fee ELSE 0 END), 0) AS delivery_fees,
        COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS gross_revenue,
        COALESCE(SUM(CASE WHEN o.order_status = 'Delivered' THEN o.total ELSE 0 END), 0) AS delivered_revenue,
        COALESCE(SUM(CASE WHEN o.payment_status = 'Paid' AND o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS collected_amount,
        COALESCE(SUM(CASE WHEN o.payment_status IN ('Unpaid','Failed') AND o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS pending_collection,
        COALESCE(SUM(CASE WHEN o.payment_method = 'Cash on Delivery' AND o.payment_status = 'Unpaid' AND o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS cod_pending,
        COALESCE(SUM(CASE WHEN o.order_status = 'Rejected' THEN o.total ELSE 0 END), 0) AS cancelled_value
     FROM orders o
     $where"
);
$stmt->execute($params);
$summary = $stmt->fetch();

$itemRevenue = max(0, (float) $summary['subtotal'] - (float) $summary['discounts']);
$platformCommission = round(($itemRevenue * $commissionRate) / 100, 2);
$taxEstimate = round(((float) $summary['gross_revenue'] * $taxRate) / 100, 2);
$restaurantPayoutEstimate = max(0, $itemRevenue - $platformCommission);
$platformServiceEarning = $platformCommission + (float) $summary['delivery_fees'];

$cashStats = $pdo->query(
    "SELECT
        COALESCE((SELECT SUM(total) FROM orders WHERE payment_status = 'Paid' AND order_status <> 'Rejected'), 0) AS collected_all,
        COALESCE((SELECT SUM(amount) FROM platform_finance_ledger WHERE direction = 'in' AND entry_type IN ('capital','adjustment')), 0) AS manual_in,
        COALESCE((SELECT SUM(amount) FROM platform_finance_ledger WHERE direction = 'out' AND entry_type IN ('expense','adjustment')), 0) AS manual_out,
        COALESCE((SELECT SUM(payout_amount) FROM seller_payouts WHERE status = 'paid'), 0) AS seller_paid,
        COALESCE((SELECT SUM(payout_amount) FROM seller_payouts WHERE status = 'pending'), 0) AS seller_pending,
        COALESCE((SELECT SUM(payout_amount) FROM rider_payouts WHERE status = 'paid'), 0) AS rider_paid,
        COALESCE((SELECT SUM(payout_amount) FROM rider_payouts WHERE status = 'pending'), 0) AS rider_pending,
        COALESCE((SELECT SUM(amount) FROM refund_requests WHERE status = 'completed'), 0) AS refunds_completed,
        COALESCE((SELECT SUM(amount) FROM delivery_earnings WHERE status = 'pending'), 0) AS rider_payable"
)->fetch();

$sellerEarned = $pdo->query(
    "SELECT COALESCE(SUM(subtotal - discount_amount), 0)
     FROM orders
     WHERE order_status = 'Delivered' AND payment_status = 'Paid'"
)->fetchColumn();
$sellerPayableTotal = max(0, (float) $sellerEarned - (((float) $sellerEarned * $commissionRate) / 100));
$sellerOutstanding = max(0, $sellerPayableTotal - (float) $cashStats['seller_paid'] - (float) $cashStats['seller_pending']);
$availableCash = (float) $cashStats['collected_all'] + (float) $cashStats['manual_in'] - (float) $cashStats['manual_out'] - (float) $cashStats['seller_paid'] - (float) $cashStats['rider_paid'] - (float) $cashStats['refunds_completed'];
$netPlatformPosition = $platformServiceEarning - (float) $cashStats['rider_paid'] - (float) $cashStats['manual_out'] - $taxEstimate;

$dailyRowsStmt = $pdo->prepare(
    "SELECT DATE(o.created_at) AS report_date,
            COUNT(*) AS orders_count,
            COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS revenue,
            COALESCE(SUM(CASE WHEN o.payment_status = 'Paid' AND o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS collected,
            COALESCE(SUM(CASE WHEN o.payment_status <> 'Paid' AND o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS pending
     FROM orders o
     $where
     GROUP BY DATE(o.created_at)
     ORDER BY report_date ASC"
);
$dailyRowsStmt->execute($params);
$dailyRows = $dailyRowsStmt->fetchAll();

$restaurantRowsStmt = $pdo->prepare(
    "SELECT r.id, r.name AS restaurant_name,
            COUNT(o.id) AS orders_count,
            COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.subtotal ELSE 0 END), 0) AS subtotal,
            COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.discount_amount ELSE 0 END), 0) AS discounts,
            COALESCE(SUM(CASE WHEN o.order_status <> 'Rejected' THEN o.total ELSE 0 END), 0) AS gross_revenue,
            COALESCE(AVG(CASE WHEN o.order_status <> 'Rejected' THEN o.total END), 0) AS average_order
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     $where
     GROUP BY r.id
     ORDER BY gross_revenue DESC"
);
$restaurantRowsStmt->execute($params);
$restaurantRows = $restaurantRowsStmt->fetchAll();

$codStmt = $pdo->prepare(
    "SELECT o.*, u.name AS customer_name, r.name AS restaurant_name
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.payment_method = 'Cash on Delivery'
       AND o.payment_status = 'Unpaid'
       AND o.order_status <> 'Rejected'
     ORDER BY o.created_at DESC
     LIMIT 20"
);
$codStmt->execute();
$codOrders = $codStmt->fetchAll();

$sellerPayouts = $pdo->query(
    "SELECT sp.*, r.name AS restaurant_name
     FROM seller_payouts sp
     JOIN restaurants r ON r.id = sp.restaurant_id
     ORDER BY sp.created_at DESC
     LIMIT 30"
)->fetchAll();

$riderPayouts = $pdo->query(
    "SELECT rp.*, dr.full_name AS rider_name
     FROM rider_payouts rp
     JOIN delivery_riders dr ON dr.id = rp.rider_id
     ORDER BY rp.created_at DESC
     LIMIT 30"
)->fetchAll();

$ledgerRows = $pdo->query(
    "SELECT l.*, a.name AS admin_name
     FROM platform_finance_ledger l
     LEFT JOIN admins a ON a.id = l.created_by
     ORDER BY l.created_at DESC
     LIMIT 40"
)->fetchAll();

$restaurants = $pdo->query("SELECT id, name FROM restaurants WHERE status = 'approved' ORDER BY name")->fetchAll();
$riders = $pdo->query("SELECT id, full_name, city FROM delivery_riders WHERE status = 'approved' ORDER BY full_name")->fetchAll();

$dailyChart = [
    'labels' => array_map(static fn($row) => date('d M', strtotime($row['report_date'])), $dailyRows),
    'values' => array_map(static fn($row) => (float) $row['revenue'], $dailyRows),
];
$restaurantChart = [
    'labels' => array_map(static fn($row) => $row['restaurant_name'], array_slice($restaurantRows, 0, 6)),
    'values' => array_map(static fn($row) => (float) $row['gross_revenue'], array_slice($restaurantRows, 0, 6)),
];

$queryForExport = http_build_query([
    'type' => 'finance',
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'status' => $statusFilter,
    'payment_status' => $paymentFilter,
]);

$page_title = 'Finance Control';
require_once __DIR__ . '/../includes/header.php';
$active = 'finance.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Finance Control</span>
                <h1>Business money flow</h1>
                <p>Track capital, collections, expenses, seller payouts, rider payouts, refunds, and available platform cash.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-ghost" href="<?= url('admin/daily_close.php?date=' . urlencode($dateTo)) ?>">Close day</a>
                <a class="btn btn-ghost" href="<?= url('admin/export.php?' . $queryForExport . '&format=csv') ?>">CSV</a>
                <a class="btn btn-ghost" href="<?= url('admin/payments.php') ?>">Payments</a>
                <a class="btn btn-primary" href="<?= url('admin/refunds.php') ?>">Refunds</a>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form class="filter-bar finance-filter-bar" method="get" style="margin-bottom: 22px;">
            <div class="field"><label>From date</label><input type="date" name="date_from" value="<?= e($dateFrom) ?>"></div>
            <div class="field"><label>To date</label><input type="date" name="date_to" value="<?= e($dateTo) ?>"></div>
            <div class="field">
                <label>Order status</label>
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($allowedStatuses as $status): ?>
                        <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Payment status</label>
                <select name="payment_status">
                    <option value="">All payments</option>
                    <?php foreach ($paymentStatuses as $status): ?>
                        <option value="<?= e($status) ?>" <?= $paymentFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Apply filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/finance.php') ?>">Reset</a>
        </form>

        <div class="admin-stat-grid finance-stat-grid">
            <div class="card stat-card admin-stat-card"><span>Available cash</span><strong><?= format_money($availableCash) ?></strong><small>Collected + capital - payouts - expenses - refunds</small></div>
            <div class="card stat-card admin-stat-card"><span>Collected orders</span><strong><?= format_money($cashStats['collected_all']) ?></strong><small>All paid non-rejected orders</small></div>
            <div class="card stat-card admin-stat-card"><span>Owner capital</span><strong><?= format_money($cashStats['manual_in']) ?></strong><small>Manual money added by admin</small></div>
            <div class="card stat-card admin-stat-card"><span>Business expenses</span><strong><?= format_money($cashStats['manual_out']) ?></strong><small>Marketing, rent, salaries, tools</small></div>
            <div class="card stat-card admin-stat-card"><span>Seller payable</span><strong><?= format_money($sellerOutstanding) ?></strong><small>Earned but not scheduled/paid</small></div>
            <div class="card stat-card admin-stat-card"><span>Rider payable</span><strong><?= format_money($cashStats['rider_payable']) ?></strong><small>Completed deliveries waiting payout</small></div>
            <div class="card stat-card admin-stat-card"><span>Pending COD</span><strong><?= format_money($summary['cod_pending']) ?></strong><small>Cash still to collect</small></div>
            <div class="card stat-card admin-stat-card"><span>Net platform position</span><strong><?= format_money($netPlatformPosition) ?></strong><small>Commission + delivery - costs - tax estimate</small></div>
        </div>

        <div class="grid grid-3 admin-lower-grid">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="ledger_entry">
                <h2>Add money / expense</h2>
                <div class="field">
                    <label>Entry type</label>
                    <select name="entry_type">
                        <option value="capital">Owner capital / investment</option>
                        <option value="expense">Business expense</option>
                        <option value="adjustment">Manual adjustment</option>
                    </select>
                </div>
                <div class="field">
                    <label>Direction</label>
                    <select name="direction">
                        <option value="in">Money in</option>
                        <option value="out">Money out</option>
                    </select>
                </div>
                <div class="field"><label>Category</label><input name="category" placeholder="Marketing, rent, salary, owner cash"></div>
                <div class="field"><label>Amount</label><input type="number" name="amount" min="1" step="1" required></div>
                <div class="field"><label>Description</label><textarea name="description" required></textarea></div>
                <button class="btn btn-primary" type="submit">Save finance entry</button>
            </form>

            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_seller_payout">
                <input type="hidden" name="date_from" value="<?= e($dateFrom) ?>">
                <input type="hidden" name="date_to" value="<?= e($dateTo) ?>">
                <h2>Create seller payout</h2>
                <div class="field">
                    <label>Restaurant</label>
                    <select name="restaurant_id" required>
                        <option value="">Choose restaurant</option>
                        <?php foreach ($restaurants as $restaurant): ?>
                            <option value="<?= (int) $restaurant['id'] ?>"><?= e($restaurant['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Payout method</label>
                    <select name="payout_method">
                        <?php foreach ($payoutMethods as $method): ?><option value="<?= e($method) ?>"><?= e($method) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label>Notes</label><textarea name="notes" placeholder="Optional payout note"></textarea></div>
                <p class="help-text">Uses selected date filter. Only delivered and paid orders are included.</p>
                <button class="btn btn-secondary" type="submit">Create seller payout</button>
            </form>

            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_rider_payout">
                <input type="hidden" name="date_from" value="<?= e($dateFrom) ?>">
                <input type="hidden" name="date_to" value="<?= e($dateTo) ?>">
                <h2>Create rider payout</h2>
                <div class="field">
                    <label>Rider</label>
                    <select name="rider_id" required>
                        <option value="">Choose rider</option>
                        <?php foreach ($riders as $riderRow): ?>
                            <option value="<?= (int) $riderRow['id'] ?>"><?= e($riderRow['full_name'] . ' - ' . $riderRow['city']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Payout method</label>
                    <select name="payout_method">
                        <?php foreach ($payoutMethods as $method): ?><option value="<?= e($method) ?>"><?= e($method) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label>Notes</label><textarea name="notes" placeholder="Optional payout note"></textarea></div>
                <p class="help-text">Uses selected date filter. Only pending rider earnings are included.</p>
                <button class="btn btn-secondary" type="submit">Create rider payout</button>
            </form>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body finance-formula-card">
                <h2>Selected period summary</h2>
                <div class="finance-summary-list">
                    <span><strong>Gross revenue</strong><em><?= format_money($summary['gross_revenue']) ?></em></span>
                    <span><strong>Collected amount</strong><em><?= format_money($summary['collected_amount']) ?></em></span>
                    <span><strong>Pending collection</strong><em><?= format_money($summary['pending_collection']) ?></em></span>
                    <span><strong>Item revenue</strong><em><?= format_money($itemRevenue) ?></em></span>
                    <span><strong>Platform commission</strong><em><?= format_money($platformCommission) ?> (<?= e($commissionRate) ?>%)</em></span>
                    <span><strong>Restaurant payout estimate</strong><em><?= format_money($restaurantPayoutEstimate) ?></em></span>
                    <span><strong>Tax estimate</strong><em><?= format_money($taxEstimate) ?> (<?= e($taxRate) ?>%)</em></span>
                    <span><strong>Cancelled value</strong><em><?= format_money($summary['cancelled_value']) ?></em></span>
                </div>
            </article>

            <article class="card card-body finance-formula-card">
                <h2>How the business works</h2>
                <div class="finance-summary-list">
                    <span><strong>Customer pays</strong><em>Money enters platform collection.</em></span>
                    <span><strong>Restaurant earns</strong><em>Item revenue minus Muncho commission.</em></span>
                    <span><strong>Rider earns</strong><em>Fixed delivery fee after delivered order.</em></span>
                    <span><strong>Admin pays</strong><em>Seller/rider payouts reduce platform cash.</em></span>
                    <span><strong>Admin adds money</strong><em>Owner capital supports expenses and payouts.</em></span>
                </div>
                <a class="btn btn-ghost btn-small" href="<?= url('admin/settings.php') ?>">Change commission/tax</a>
            </article>
        </div>

        <div class="admin-chart-grid">
            <article class="card card-body admin-chart-card">
                <div class="admin-card-title"><div><h2>Revenue by day</h2><p>Daily revenue inside the selected date range.</p></div></div>
                <canvas data-admin-chart="bar" data-labels="<?= e(json_encode($dailyChart['labels'])) ?>" data-values="<?= e(json_encode($dailyChart['values'])) ?>"></canvas>
            </article>
            <article class="card card-body admin-chart-card">
                <div class="admin-card-title"><div><h2>Restaurant revenue</h2><p>Top restaurants by gross revenue.</p></div></div>
                <canvas data-admin-chart="horizontal" data-labels="<?= e(json_encode($restaurantChart['labels'])) ?>" data-values="<?= e(json_encode($restaurantChart['values'])) ?>"></canvas>
            </article>
        </div>

        <div class="section-header admin-section-header">
            <div><h2>COD collection</h2><p>Mark Cash on Delivery orders as collected when money reaches the business.</p></div>
        </div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Customer</th><th>Restaurant</th><th>Total</th><th>Status</th><th>Collect</th></tr></thead>
                <tbody>
                <?php foreach ($codOrders as $order): ?>
                    <tr>
                        <td><strong><?= e($order['order_number']) ?></strong><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span></td>
                        <td><?= e($order['customer_name']) ?></td>
                        <td><?= e($order['restaurant_name']) ?></td>
                        <td><?= format_money($order['total']) ?></td>
                        <td><span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span></td>
                        <td>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_cod_paid">
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <button class="btn btn-primary btn-small" type="submit">Mark collected</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$codOrders): ?><tr><td colspan="6">No pending COD collections.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body">
                <h2>Seller payouts</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Restaurant</th><th>Period</th><th>Orders</th><th>Payout</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php foreach ($sellerPayouts as $payout): ?>
                            <tr>
                                <td><?= e($payout['restaurant_name']) ?><br><span class="help-text"><?= e($payout['payout_method']) ?> <?= $payout['transaction_id'] ? '- ' . e($payout['transaction_id']) : '' ?></span></td>
                                <td><?= e($payout['date_from']) ?> to <?= e($payout['date_to']) ?></td>
                                <td><?= (int) $payout['orders_count'] ?></td>
                                <td><?= format_money($payout['payout_amount']) ?></td>
                                <td><span class="badge badge-<?= status_class($payout['status']) ?>"><?= e($payout['status']) ?></span></td>
                                <td>
                                    <?php if ($payout['status'] === 'pending'): ?>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="pay_seller_payout">
                                            <input type="hidden" name="payout_id" value="<?= (int) $payout['id'] ?>">
                                            <button class="btn btn-primary btn-small" type="submit">Mark paid</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="help-text"><?= $payout['paid_at'] ? e(date('d M Y', strtotime($payout['paid_at']))) : 'Done' ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$sellerPayouts): ?><tr><td colspan="6">No seller payouts yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="card card-body">
                <h2>Rider payouts</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Rider</th><th>Period</th><th>Deliveries</th><th>Payout</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php foreach ($riderPayouts as $payout): ?>
                            <tr>
                                <td><?= e($payout['rider_name']) ?><br><span class="help-text"><?= e($payout['payout_method']) ?> <?= $payout['transaction_id'] ? '- ' . e($payout['transaction_id']) : '' ?></span></td>
                                <td><?= e($payout['date_from']) ?> to <?= e($payout['date_to']) ?></td>
                                <td><?= (int) $payout['deliveries_count'] ?></td>
                                <td><?= format_money($payout['payout_amount']) ?></td>
                                <td><span class="badge badge-<?= status_class($payout['status']) ?>"><?= e($payout['status']) ?></span></td>
                                <td>
                                    <?php if ($payout['status'] === 'pending'): ?>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="pay_rider_payout">
                                            <input type="hidden" name="payout_id" value="<?= (int) $payout['id'] ?>">
                                            <button class="btn btn-primary btn-small" type="submit">Mark paid</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="help-text"><?= $payout['paid_at'] ? e(date('d M Y', strtotime($payout['paid_at']))) : 'Done' ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$riderPayouts): ?><tr><td colspan="6">No rider payouts yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        </div>

        <div class="section-header admin-section-header">
            <div><h2>Restaurant payout details</h2><p>Revenue, commission, and payout calculated for each restaurant in the selected period.</p></div>
        </div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Restaurant</th><th>Orders</th><th>Gross</th><th>Item revenue</th><th>Commission</th><th>Estimated payout</th><th>Avg order</th></tr></thead>
                <tbody>
                <?php foreach ($restaurantRows as $row): ?>
                    <?php
                    $restaurantItemRevenue = max(0, (float) $row['subtotal'] - (float) $row['discounts']);
                    $restaurantCommission = round(($restaurantItemRevenue * $commissionRate) / 100, 2);
                    $restaurantNet = max(0, $restaurantItemRevenue - $restaurantCommission);
                    ?>
                    <tr>
                        <td><?= e($row['restaurant_name']) ?></td>
                        <td><?= (int) $row['orders_count'] ?></td>
                        <td><?= format_money($row['gross_revenue']) ?></td>
                        <td><?= format_money($restaurantItemRevenue) ?></td>
                        <td><?= format_money($restaurantCommission) ?></td>
                        <td><?= format_money($restaurantNet) ?></td>
                        <td><?= format_money($row['average_order']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$restaurantRows): ?><tr><td colspan="7">No restaurant finance data found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="section-header admin-section-header">
            <div><h2>Finance ledger</h2><p>Audit trail for owner capital, expenses, payouts, refunds, and adjustments.</p></div>
        </div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Type</th><th>Direction</th><th>Category</th><th>Amount</th><th>Description</th><th>Admin</th></tr></thead>
                <tbody>
                <?php foreach ($ledgerRows as $ledger): ?>
                    <tr>
                        <td><?= e(date('d M Y, h:i A', strtotime($ledger['created_at']))) ?></td>
                        <td><?= e($ledger['entry_type']) ?></td>
                        <td><span class="badge badge-<?= $ledger['direction'] === 'in' ? 'success' : 'warning' ?>"><?= e($ledger['direction']) ?></span></td>
                        <td><?= e($ledger['category']) ?></td>
                        <td><?= format_money($ledger['amount']) ?></td>
                        <td><?= e($ledger['description']) ?></td>
                        <td><?= e($ledger['admin_name'] ?: 'System') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$ledgerRows): ?><tr><td colspan="7">No ledger entries yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
