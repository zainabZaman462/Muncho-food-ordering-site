<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

$isValidDate = static function ($date) {
    $parsed = DateTime::createFromFormat('Y-m-d', (string) $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
};

$selectedDate = $isValidDate($_GET['date'] ?? $_POST['close_date'] ?? '')
    ? ($_GET['date'] ?? $_POST['close_date'])
    : date('Y-m-d');
$dayStart = $selectedDate . ' 00:00:00';
$dayEnd = date('Y-m-d', strtotime($selectedDate . ' +1 day')) . ' 00:00:00';
$prevDate = date('Y-m-d', strtotime($selectedDate . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($selectedDate . ' +1 day'));

$commissionRate = (float) platform_setting_value($pdo, 'commission_percent', 12);
$taxRate = (float) platform_setting_value($pdo, 'tax_percent', 5);
$dailyCloseTime = platform_setting_value($pdo, 'daily_close_time', '23:59');
$codPolicy = platform_setting_value($pdo, 'cod_collection_policy', 'Riders submit COD cash before daily close.');

$orderStatsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS orders_count,
        SUM(order_status = 'Delivered') AS delivered_orders,
        SUM(order_status = 'Rejected') AS rejected_orders,
        COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN subtotal ELSE 0 END), 0) AS subtotal,
        COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN discount_amount ELSE 0 END), 0) AS discounts,
        COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN delivery_fee ELSE 0 END), 0) AS delivery_revenue,
        COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN total ELSE 0 END), 0) AS gross_sales
     FROM orders
     WHERE created_at >= ? AND created_at < ?"
);
$orderStatsStmt->execute([$dayStart, $dayEnd]);
$orderStats = $orderStatsStmt->fetch();

$openOpsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS open_orders,
        COALESCE(SUM(total), 0) AS open_value,
        COALESCE(SUM(CASE WHEN payment_method = 'Cash on Delivery' AND payment_status <> 'Paid' THEN total ELSE 0 END), 0) AS cod_pending,
        SUM(da.id IS NULL) AS unassigned_orders
     FROM orders o
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     WHERE o.created_at < ?
       AND o.order_status IN ('Pending','Preparing','Out for delivery')"
);
$openOpsStmt->execute([$dayEnd]);
$openOps = $openOpsStmt->fetch();

$paymentTotalsStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN payment_status = 'Completed' THEN amount ELSE 0 END), 0) AS paid_collections,
        COALESCE(SUM(CASE WHEN payment_status = 'Completed' AND payment_method <> 'Cash on Delivery' THEN amount ELSE 0 END), 0) AS online_collections,
        COALESCE(SUM(CASE WHEN payment_status = 'Completed' AND payment_method = 'Cash on Delivery' THEN amount ELSE 0 END), 0) AS cod_collections,
        COALESCE(SUM(CASE WHEN payment_status = 'Failed' THEN amount ELSE 0 END), 0) AS failed_value
     FROM payments
     WHERE COALESCE(paid_at, created_at) >= ? AND COALESCE(paid_at, created_at) < ?"
);
$paymentTotalsStmt->execute([$dayStart, $dayEnd]);
$paymentTotals = $paymentTotalsStmt->fetch();

$paymentMixStmt = $pdo->prepare(
    "SELECT payment_method, payment_status, COUNT(*) AS payments_count, COALESCE(SUM(amount), 0) AS amount
     FROM payments
     WHERE created_at >= ? AND created_at < ?
     GROUP BY payment_method, payment_status
     ORDER BY payment_method, payment_status"
);
$paymentMixStmt->execute([$dayStart, $dayEnd]);
$paymentMix = $paymentMixStmt->fetchAll();

$refundTotalsStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN status = 'completed' AND COALESCE(resolved_at, requested_at) >= ? AND COALESCE(resolved_at, requested_at) < ? THEN amount ELSE 0 END), 0) AS refunds_completed,
        SUM(status = 'pending' AND requested_at < ?) AS pending_refunds
     FROM refund_requests"
);
$refundTotalsStmt->execute([$dayStart, $dayEnd, $dayEnd]);
$refundTotals = $refundTotalsStmt->fetch();

$ledgerTotalsStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN direction = 'out' AND entry_type IN ('expense','adjustment') THEN amount ELSE 0 END), 0) AS expenses,
        COALESCE(SUM(CASE WHEN direction = 'in' AND entry_type IN ('capital','adjustment') THEN amount ELSE 0 END), 0) AS capital_in
     FROM platform_finance_ledger
     WHERE created_at >= ? AND created_at < ?"
);
$ledgerTotalsStmt->execute([$dayStart, $dayEnd]);
$ledgerTotals = $ledgerTotalsStmt->fetch();

$payoutTotalsStmt = $pdo->prepare(
    "SELECT
        COALESCE((SELECT SUM(payout_amount) FROM seller_payouts WHERE status = 'paid' AND paid_at >= ? AND paid_at < ?), 0) AS seller_payouts_paid,
        COALESCE((SELECT SUM(payout_amount) FROM rider_payouts WHERE status = 'paid' AND paid_at >= ? AND paid_at < ?), 0) AS rider_payouts_paid"
);
$payoutTotalsStmt->execute([$dayStart, $dayEnd, $dayStart, $dayEnd]);
$payoutTotals = $payoutTotalsStmt->fetch();

$riderCostStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount), 0)
     FROM delivery_earnings
     WHERE earning_date = ?"
);
$riderCostStmt->execute([$selectedDate]);
$riderCost = (float) $riderCostStmt->fetchColumn();

$itemRevenue = max(0, (float) $orderStats['subtotal'] - (float) $orderStats['discounts']);
$platformCommission = round(($itemRevenue * $commissionRate) / 100, 2);
$taxEstimate = round(((float) $orderStats['gross_sales'] * $taxRate) / 100, 2);
$sellerPayable = max(0, $itemRevenue - $platformCommission);
$cashIn = (float) $paymentTotals['paid_collections'] + (float) $ledgerTotals['capital_in'];
$cashOut = (float) $ledgerTotals['expenses'] + (float) $payoutTotals['seller_payouts_paid'] + (float) $payoutTotals['rider_payouts_paid'] + (float) $refundTotals['refunds_completed'];
$cashMovement = $cashIn - $cashOut;
$netProfit = $platformCommission + (float) $orderStats['delivery_revenue'] - $riderCost - (float) $ledgerTotals['expenses'] - (float) $refundTotals['refunds_completed'] - $taxEstimate;

$metrics = [
    'orders_count' => (int) $orderStats['orders_count'],
    'delivered_orders' => (int) $orderStats['delivered_orders'],
    'open_orders' => (int) $openOps['open_orders'],
    'rejected_orders' => (int) $orderStats['rejected_orders'],
    'gross_sales' => round((float) $orderStats['gross_sales'], 2),
    'paid_collections' => round((float) $paymentTotals['paid_collections'], 2),
    'online_collections' => round((float) $paymentTotals['online_collections'], 2),
    'cod_collections' => round((float) $paymentTotals['cod_collections'], 2),
    'cod_pending' => round((float) $openOps['cod_pending'], 2),
    'item_revenue' => round($itemRevenue, 2),
    'platform_commission' => round($platformCommission, 2),
    'tax_estimate' => round($taxEstimate, 2),
    'delivery_revenue' => round((float) $orderStats['delivery_revenue'], 2),
    'rider_cost' => round($riderCost, 2),
    'seller_payable' => round($sellerPayable, 2),
    'refunds_completed' => round((float) $refundTotals['refunds_completed'], 2),
    'expenses' => round((float) $ledgerTotals['expenses'], 2),
    'capital_in' => round((float) $ledgerTotals['capital_in'], 2),
    'seller_payouts_paid' => round((float) $payoutTotals['seller_payouts_paid'], 2),
    'rider_payouts_paid' => round((float) $payoutTotals['rider_payouts_paid'], 2),
    'net_profit' => round($netProfit, 2),
    'cash_in' => round($cashIn, 2),
    'cash_out' => round($cashOut, 2),
    'cash_movement' => round($cashMovement, 2),
];

if (is_post()) {
    verify_csrf();
    $notes = trim($_POST['notes'] ?? '');

    $columns = array_keys($metrics);
    $insertColumns = array_merge(['close_date'], $columns, ['status', 'notes', 'closed_by']);
    $placeholders = implode(', ', array_fill(0, count($insertColumns), '?'));
    $updates = implode(', ', array_map(static fn($column) => $column . ' = VALUES(' . $column . ')', array_merge($columns, ['status', 'notes', 'closed_by'])));
    $stmt = $pdo->prepare(
        'INSERT INTO daily_closing_reports (' . implode(', ', $insertColumns) . ')
         VALUES (' . $placeholders . ')
         ON DUPLICATE KEY UPDATE ' . $updates . ', closed_at = CURRENT_TIMESTAMP'
    );
    $stmt->execute(array_merge([$selectedDate], array_values($metrics), ['closed', substr($notes, 0, 255), $admin['id']]));

    set_flash('success', 'Daily closing report saved for ' . date('d M Y', strtotime($selectedDate)) . '.');
    redirect('admin/daily_close.php?date=' . urlencode($selectedDate));
}

$closedStmt = $pdo->prepare(
    "SELECT dcr.*, a.name AS admin_name
     FROM daily_closing_reports dcr
     LEFT JOIN admins a ON a.id = dcr.closed_by
     WHERE dcr.close_date = ?
     LIMIT 1"
);
$closedStmt->execute([$selectedDate]);
$closedReport = $closedStmt->fetch();

$recentClosings = $pdo->query(
    "SELECT dcr.*, a.name AS admin_name
     FROM daily_closing_reports dcr
     LEFT JOIN admins a ON a.id = dcr.closed_by
     ORDER BY dcr.close_date DESC
     LIMIT 10"
)->fetchAll();

$restaurantRowsStmt = $pdo->prepare(
    "SELECT r.name AS restaurant_name,
            COUNT(o.id) AS orders_count,
            COALESCE(SUM(o.subtotal - o.discount_amount), 0) AS item_revenue,
            COALESCE(SUM(o.total), 0) AS gross_sales
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.created_at >= ? AND o.created_at < ?
       AND o.order_status = 'Delivered'
       AND o.payment_status = 'Paid'
     GROUP BY r.id
     ORDER BY gross_sales DESC"
);
$restaurantRowsStmt->execute([$dayStart, $dayEnd]);
$restaurantRows = $restaurantRowsStmt->fetchAll();

$riderRowsStmt = $pdo->prepare(
    "SELECT dr.full_name, COUNT(de.id) AS deliveries_count, COALESCE(SUM(de.amount), 0) AS amount, de.status
     FROM delivery_earnings de
     JOIN delivery_riders dr ON dr.id = de.rider_id
     WHERE de.earning_date = ?
     GROUP BY dr.id, de.status
     ORDER BY amount DESC"
);
$riderRowsStmt->execute([$selectedDate]);
$riderRows = $riderRowsStmt->fetchAll();

$ledgerRowsStmt = $pdo->prepare(
    "SELECT *
     FROM platform_finance_ledger
     WHERE created_at >= ? AND created_at < ?
     ORDER BY created_at DESC
     LIMIT 20"
);
$ledgerRowsStmt->execute([$dayStart, $dayEnd]);
$ledgerRows = $ledgerRowsStmt->fetchAll();

$readyChecks = [
    ['Open orders', (int) $openOps['open_orders'], 'All orders should be delivered or rejected.'],
    ['Unassigned deliveries', (int) $openOps['unassigned_orders'], 'Assign riders before closing operations.'],
    ['COD pending', (float) $openOps['cod_pending'], 'Cash on Delivery should be collected.'],
    ['Pending refunds', (int) $refundTotals['pending_refunds'], 'Review unresolved customer refunds.'],
];

$page_title = 'Daily Closing Report';
require_once __DIR__ . '/../includes/header.php';
$active = 'daily_close.php';
?>

<section class="container dashboard-shell admin-dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Daily Close</span>
                <h1>Daily closing report</h1>
                <p>Close each business day with sales, cash, COD, payouts, refunds, expenses, and estimated profit.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-ghost" href="<?= url('admin/daily_close.php?date=' . urlencode($prevDate)) ?>">Previous day</a>
                <a class="btn btn-ghost" href="<?= url('admin/daily_close.php?date=' . urlencode($nextDate)) ?>">Next day</a>
                <button class="btn btn-primary" type="button" onclick="window.print()">Print / PDF</button>
            </div>
        </div>

        <form class="filter-bar compact-filter daybook-date-filter" method="get">
            <input type="date" name="date" value="<?= e($selectedDate) ?>">
            <button class="btn btn-primary" type="submit">View day</button>
            <a class="btn btn-ghost" href="<?= url('admin/daily_close.php') ?>">Today</a>
        </form>

        <?php if ($closedReport): ?>
            <div class="alert badge-success daily-close-alert">
                Closed by <?= e($closedReport['admin_name'] ?? 'Admin') ?> on <?= e(date('d M Y, h:i A', strtotime($closedReport['closed_at']))) ?>.
                <?= $closedReport['notes'] ? 'Note: ' . e($closedReport['notes']) : '' ?>
            </div>
        <?php endif; ?>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Gross sales</span><strong><?= format_money($metrics['gross_sales']) ?></strong><small><?= e(date('d M Y', strtotime($selectedDate))) ?></small></div>
            <div class="card stat-card admin-stat-card"><span>Paid collections</span><strong><?= format_money($metrics['paid_collections']) ?></strong><small>Online + COD collected</small></div>
            <div class="card stat-card admin-stat-card"><span>COD pending</span><strong><?= format_money($metrics['cod_pending']) ?></strong><small><?= e($codPolicy) ?></small></div>
            <div class="card stat-card admin-stat-card"><span>Net profit estimate</span><strong><?= format_money($metrics['net_profit']) ?></strong><small>Commission + delivery - costs</small></div>
            <div class="card stat-card admin-stat-card"><span>Open orders</span><strong><?= (int) $metrics['open_orders'] ?></strong><small>Before close time <?= e($dailyCloseTime) ?></small></div>
            <div class="card stat-card admin-stat-card"><span>Seller payable</span><strong><?= format_money($metrics['seller_payable']) ?></strong><small>Delivered paid items less commission</small></div>
            <div class="card stat-card admin-stat-card"><span>Rider cost</span><strong><?= format_money($metrics['rider_cost']) ?></strong><small>Delivery earnings for the day</small></div>
            <div class="card stat-card admin-stat-card"><span>Cash movement</span><strong><?= format_money($metrics['cash_movement']) ?></strong><small>Cash in minus cash out</small></div>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body daily-close-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Close readiness</h2>
                        <p>These checks show what still needs attention before the day is cleanly closed.</p>
                    </div>
                    <span class="badge <?= ((int) $metrics['open_orders'] === 0 && (float) $metrics['cod_pending'] <= 0 && (int) $refundTotals['pending_refunds'] === 0) ? 'badge-success' : 'badge-warning' ?>">
                        <?= ((int) $metrics['open_orders'] === 0 && (float) $metrics['cod_pending'] <= 0 && (int) $refundTotals['pending_refunds'] === 0) ? 'Ready' : 'Review needed' ?>
                    </span>
                </div>
                <div class="daily-close-checks">
                    <?php foreach ($readyChecks as [$label, $value, $help]): ?>
                        <div>
                            <span class="badge <?= (float) $value <= 0 ? 'badge-success' : 'badge-warning' ?>"><?= (float) $value <= 0 ? 'OK' : 'Open' ?></span>
                            <strong><?= e($label) ?></strong>
                            <em><?= is_float($value) ? format_money($value) : (int) $value ?></em>
                            <small><?= e($help) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </article>

            <form class="card card-body form-grid daily-close-card" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="close_date" value="<?= e($selectedDate) ?>">
                <h2><?= $closedReport ? 'Update closing snapshot' : 'Close business day' ?></h2>
                <p class="help-text">This saves a snapshot of today’s calculated finance and operations numbers. You can re-close the same date if data changes.</p>
                <div class="field">
                    <label>Admin note</label>
                    <textarea name="notes" placeholder="Example: COD checked, refunds reviewed, seller payout pending."><?= e($closedReport['notes'] ?? '') ?></textarea>
                </div>
                <button class="btn btn-primary" type="submit"><?= $closedReport ? 'Update close report' : 'Save close report' ?></button>
                <a class="btn btn-ghost" href="<?= url('admin/daybook.php?date=' . urlencode($selectedDate)) ?>">Back to Daily Ops</a>
            </form>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body finance-formula-card">
                <h2>Profit formula</h2>
                <div class="finance-summary-list">
                    <span><strong>Item revenue</strong><em><?= format_money($metrics['item_revenue']) ?></em></span>
                    <span><strong>Platform commission (<?= e($commissionRate) ?>%)</strong><em><?= format_money($metrics['platform_commission']) ?></em></span>
                    <span><strong>Delivery revenue</strong><em><?= format_money($metrics['delivery_revenue']) ?></em></span>
                    <span><strong>Rider cost</strong><em>-<?= format_money($metrics['rider_cost']) ?></em></span>
                    <span><strong>Expenses</strong><em>-<?= format_money($metrics['expenses']) ?></em></span>
                    <span><strong>Refunds completed</strong><em>-<?= format_money($metrics['refunds_completed']) ?></em></span>
                    <span><strong>Tax estimate (<?= e($taxRate) ?>%)</strong><em>-<?= format_money($metrics['tax_estimate']) ?></em></span>
                    <span><strong>Net profit estimate</strong><em><?= format_money($metrics['net_profit']) ?></em></span>
                </div>
            </article>

            <article class="card card-body">
                <h2>Payment collection mix</h2>
                <div class="finance-summary-list">
                    <span><strong>Online collections</strong><em><?= format_money($metrics['online_collections']) ?></em></span>
                    <span><strong>COD collected</strong><em><?= format_money($metrics['cod_collections']) ?></em></span>
                    <span><strong>Failed payment value</strong><em><?= format_money($paymentTotals['failed_value']) ?></em></span>
                    <span><strong>Capital added</strong><em><?= format_money($metrics['capital_in']) ?></em></span>
                    <span><strong>Cash in</strong><em><?= format_money($metrics['cash_in']) ?></em></span>
                    <span><strong>Cash out</strong><em><?= format_money($metrics['cash_out']) ?></em></span>
                </div>
            </article>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Restaurant settlement view</h2>
                <p>Delivered and paid orders created on the selected date.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/finance.php?date_from=' . urlencode($selectedDate) . '&date_to=' . urlencode($selectedDate)) ?>">Open finance</a>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Restaurant</th><th>Orders</th><th>Item revenue</th><th>Commission</th><th>Seller payable</th><th>Gross sales</th></tr></thead>
                <tbody>
                <?php foreach ($restaurantRows as $row): ?>
                    <?php $commission = round(((float) $row['item_revenue'] * $commissionRate) / 100, 2); ?>
                    <tr>
                        <td><?= e($row['restaurant_name']) ?></td>
                        <td><?= (int) $row['orders_count'] ?></td>
                        <td><?= format_money($row['item_revenue']) ?></td>
                        <td><?= format_money($commission) ?></td>
                        <td><?= format_money(max(0, (float) $row['item_revenue'] - $commission)) ?></td>
                        <td><?= format_money($row['gross_sales']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$restaurantRows): ?>
                    <tr><td colspan="6">No delivered paid restaurant orders for this day.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body">
                <div class="admin-card-title"><div><h2>Rider earnings</h2><p>Delivery earnings generated on this day.</p></div></div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Rider</th><th>Deliveries</th><th>Amount</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($riderRows as $row): ?>
                            <tr><td><?= e($row['full_name']) ?></td><td><?= (int) $row['deliveries_count'] ?></td><td><?= format_money($row['amount']) ?></td><td><span class="badge badge-<?= $row['status'] === 'paid' ? 'success' : 'warning' ?>"><?= e($row['status']) ?></span></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$riderRows): ?><tr><td colspan="4">No rider earnings for this day.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="card card-body">
                <div class="admin-card-title"><div><h2>Payment records</h2><p>Gateway/COD records created on this day.</p></div></div>
                <div class="admin-mini-list">
                    <?php foreach ($paymentMix as $payment): ?>
                        <div class="daybook-mini-row">
                            <strong><?= e($payment['payment_method']) ?> <span class="badge badge-<?= status_class($payment['payment_status']) ?>"><?= e($payment['payment_status']) ?></span></strong>
                            <span><?= (int) $payment['payments_count'] ?> payments | <?= format_money($payment['amount']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$paymentMix): ?><p class="help-text">No payment records for this day.</p><?php endif; ?>
                </div>
            </article>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body">
                <div class="admin-card-title"><div><h2>Ledger entries</h2><p>Capital, expenses, and adjustments recorded on this day.</p></div></div>
                <div class="admin-mini-list">
                    <?php foreach ($ledgerRows as $row): ?>
                        <div class="daybook-mini-row">
                            <strong><?= e(ucwords(str_replace('_', ' ', $row['entry_type']))) ?> <span class="badge badge-<?= $row['direction'] === 'in' ? 'success' : 'danger' ?>"><?= e($row['direction']) ?></span></strong>
                            <span><?= format_money($row['amount']) ?> | <?= e($row['category'] ?: 'General') ?> | <?= e($row['description']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$ledgerRows): ?><p class="help-text">No ledger entries for this day.</p><?php endif; ?>
                </div>
            </article>

            <article class="card card-body">
                <div class="admin-card-title"><div><h2>Recent closes</h2><p>Saved daily closing snapshots.</p></div></div>
                <div class="admin-mini-list">
                    <?php foreach ($recentClosings as $close): ?>
                        <a href="<?= url('admin/daily_close.php?date=' . urlencode($close['close_date'])) ?>">
                            <strong><?= e(date('d M Y', strtotime($close['close_date']))) ?> - <?= format_money($close['net_profit']) ?></strong>
                            <span><?= (int) $close['orders_count'] ?> orders | Cash movement <?= format_money($close['cash_movement']) ?> | <?= e($close['admin_name'] ?? 'Admin') ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$recentClosings): ?><p class="help-text">No daily closing reports saved yet.</p><?php endif; ?>
                </div>
            </article>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
