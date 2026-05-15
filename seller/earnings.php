<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$restaurantId = (int) $restaurant['id'];

$pdo->exec("CREATE TABLE IF NOT EXISTS platform_settings (setting_key VARCHAR(80) PRIMARY KEY, setting_value TEXT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB");
$commissionRate = (float) ($pdo->query("SELECT setting_value FROM platform_settings WHERE setting_key = 'commission_percent' LIMIT 1")->fetchColumn() ?: 12);

$isValidDate = static function ($date) {
    $parsed = DateTime::createFromFormat('Y-m-d', (string) $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
};
$dateFrom = $isValidDate($_GET['date_from'] ?? '') ? $_GET['date_from'] : date('Y-m-01');
$dateTo = $isValidDate($_GET['date_to'] ?? '') ? $_GET['date_to'] : date('Y-m-d');
if ($dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$params = [$restaurantId, $dateFrom . ' 00:00:00', date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00'];

$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS orders_count,
            COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN subtotal ELSE 0 END), 0) AS subtotal,
            COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN discount_amount ELSE 0 END), 0) AS discounts,
            COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN delivery_fee ELSE 0 END), 0) AS delivery_fees,
            COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN total ELSE 0 END), 0) AS gross_revenue,
            COALESCE(SUM(CASE WHEN order_status = 'Delivered' THEN total ELSE 0 END), 0) AS completed_payments,
            COALESCE(SUM(CASE WHEN payment_status = 'Unpaid' AND order_status <> 'Rejected' THEN total ELSE 0 END), 0) AS pending_payments
     FROM orders
     WHERE restaurant_id = ? AND created_at >= ? AND created_at < ?"
);
$stmt->execute($params);
$summary = $stmt->fetch();

$itemRevenue = max(0, (float) $summary['subtotal'] - (float) $summary['discounts']);
$commission = ($itemRevenue * $commissionRate) / 100;
$netEarnings = max(0, $itemRevenue - $commission);

$stmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN status = 'paid' THEN payout_amount ELSE 0 END), 0) AS paid_payouts,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN payout_amount ELSE 0 END), 0) AS pending_payouts
     FROM seller_payouts
     WHERE restaurant_id = ?"
);
$stmt->execute([$restaurantId]);
$payoutStats = $stmt->fetch();

$stmt = $pdo->prepare(
    'SELECT * FROM seller_payouts WHERE restaurant_id = ? ORDER BY created_at DESC LIMIT 20'
);
$stmt->execute([$restaurantId]);
$payouts = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT DATE(created_at) AS report_date, COUNT(*) AS orders_count,
            COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN total ELSE 0 END), 0) AS revenue
     FROM orders
     WHERE restaurant_id = ? AND created_at >= ? AND created_at < ?
     GROUP BY DATE(created_at)
     ORDER BY report_date ASC"
);
$stmt->execute($params);
$dailyRows = $stmt->fetchAll();

$dailyChart = [
    'labels' => array_map(static fn($row) => date('d M', strtotime($row['report_date'])), $dailyRows),
    'values' => array_map(static fn($row) => (float) $row['revenue'], $dailyRows),
];

$page_title = 'Earnings Management';
require_once __DIR__ . '/../includes/header.php';
$active = 'earnings.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Earnings</span>
                <h1>Restaurant earnings</h1>
                <p>Track revenue, commission deductions, payable amount, and admin payout history.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('seller/export.php?type=earnings&format=csv&date_from=' . urlencode($dateFrom) . '&date_to=' . urlencode($dateTo)) ?>">Export CSV</a>
        </div>

        <form class="filter-bar finance-filter-bar" method="get" style="margin-bottom: 22px;">
            <div class="field"><label>From date</label><input type="date" name="date_from" value="<?= e($dateFrom) ?>"></div>
            <div class="field"><label>To date</label><input type="date" name="date_to" value="<?= e($dateTo) ?>"></div>
            <button class="btn btn-primary" type="submit">Apply filter</button>
            <a class="btn btn-ghost" href="<?= url('seller/earnings.php') ?>">Reset</a>
        </form>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Gross revenue</span><strong><?= format_money($summary['gross_revenue']) ?></strong></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Net earnings</span><strong><?= format_money($netEarnings) ?></strong></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Paid payouts</span><strong><?= format_money($payoutStats['paid_payouts']) ?></strong></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Pending payout</span><strong><?= format_money($payoutStats['pending_payouts']) ?></strong></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Completed payments</span><strong><?= format_money($summary['completed_payments']) ?></strong></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Pending payments</span><strong><?= format_money($summary['pending_payments']) ?></strong></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Commission deductions</span><strong><?= format_money($commission) ?></strong><small><?= e($commissionRate) ?>%</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Discounts</span><strong><?= format_money($summary['discounts']) ?></strong></div>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body admin-chart-card">
                <div class="admin-card-title"><div><h2>Revenue trend</h2><p>Daily revenue for the selected period.</p></div></div>
                <canvas data-admin-chart="bar" data-labels="<?= e(json_encode($dailyChart['labels'])) ?>" data-values="<?= e(json_encode($dailyChart['values'])) ?>"></canvas>
            </article>
            <article class="card card-body">
                <h2>Daily earnings breakdown</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Date</th><th>Orders</th><th>Revenue</th><th>Estimated net</th></tr></thead>
                        <tbody>
                        <?php foreach ($dailyRows as $row): ?>
                            <?php $dailyNet = (float) $row['revenue'] - (((float) $row['revenue'] * $commissionRate) / 100); ?>
                            <tr><td><?= e(date('d M Y', strtotime($row['report_date']))) ?></td><td><?= (int) $row['orders_count'] ?></td><td><?= format_money($row['revenue']) ?></td><td><?= format_money($dailyNet) ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$dailyRows): ?><tr><td colspan="4">No earnings found.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Payout history</h2>
                <p>Admin-created seller payouts for your restaurant.</p>
            </div>
        </div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Period</th><th>Orders</th><th>Item revenue</th><th>Commission</th><th>Payout</th><th>Status</th><th>Transaction</th></tr></thead>
                <tbody>
                <?php foreach ($payouts as $payout): ?>
                    <tr>
                        <td><?= e($payout['date_from']) ?> to <?= e($payout['date_to']) ?></td>
                        <td><?= (int) $payout['orders_count'] ?></td>
                        <td><?= format_money($payout['item_revenue']) ?></td>
                        <td><?= format_money($payout['commission_amount']) ?></td>
                        <td><?= format_money($payout['payout_amount']) ?></td>
                        <td><span class="badge badge-<?= status_class($payout['status']) ?>"><?= e($payout['status']) ?></span></td>
                        <td><?= e($payout['transaction_id'] ?: 'Waiting') ?><br><span class="help-text"><?= e($payout['payout_method']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$payouts): ?>
                    <tr><td colspan="7">No payouts created yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
