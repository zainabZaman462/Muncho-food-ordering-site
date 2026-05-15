<?php
require_once __DIR__ . '/../includes/init.php';

$rider = require_rider($pdo);

$stmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN earning_date = CURDATE() THEN amount ELSE 0 END), 0) AS daily,
        COALESCE(SUM(CASE WHEN earning_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) THEN amount ELSE 0 END), 0) AS weekly,
        COALESCE(SUM(CASE WHEN earning_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01') THEN amount ELSE 0 END), 0) AS monthly,
        COALESCE(SUM(amount), 0) AS lifetime,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_payout,
        COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) AS paid_payout,
        COUNT(*) AS completed
     FROM delivery_earnings
     WHERE rider_id = ?"
);
$stmt->execute([$rider['id']]);
$stats = $stmt->fetch();

$stmt = $pdo->prepare(
    'SELECT de.*, o.order_number, r.name AS restaurant_name
     FROM delivery_earnings de
     JOIN orders o ON o.id = de.order_id
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE de.rider_id = ?
     ORDER BY de.created_at DESC'
);
$stmt->execute([$rider['id']]);
$earnings = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM rider_payouts WHERE rider_id = ? ORDER BY created_at DESC LIMIT 20');
$stmt->execute([$rider['id']]);
$payouts = $stmt->fetchAll();

$page_title = 'Rider Earnings';
require_once __DIR__ . '/../includes/header.php';
$active = 'earnings.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Earnings</span>
                <h1>Delivery earnings</h1>
                <p>Fixed rider fee is <?= format_money(delivery_fee_amount()) ?> per completed delivery. Admin payout records show when money is actually paid.</p>
            </div>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Today</span><strong><?= format_money($stats['daily']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>This week</span><strong><?= format_money($stats['weekly']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>This month</span><strong><?= format_money($stats['monthly']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Lifetime</span><strong><?= format_money($stats['lifetime']) ?></strong><small><?= (int) $stats['completed'] ?> deliveries</small></div>
            <div class="card stat-card admin-stat-card"><span>Pending payout</span><strong><?= format_money($stats['pending_payout']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Paid payout</span><strong><?= format_money($stats['paid_payout']) ?></strong></div>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Order</th><th>Restaurant</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($earnings as $earning): ?>
                    <tr>
                        <td><?= e(date('d M Y', strtotime($earning['earning_date']))) ?></td>
                        <td><?= e($earning['order_number']) ?></td>
                        <td><?= e($earning['restaurant_name']) ?></td>
                        <td><?= format_money($earning['amount']) ?></td>
                        <td><span class="badge badge-<?= status_class($earning['status']) ?>"><?= e($earning['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$earnings): ?>
                    <tr><td colspan="5">No completed delivery earnings yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Payout history</h2>
                <p>Admin-created payouts for your completed delivery earnings.</p>
            </div>
        </div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Period</th><th>Deliveries</th><th>Amount</th><th>Status</th><th>Method</th><th>Transaction</th></tr></thead>
                <tbody>
                <?php foreach ($payouts as $payout): ?>
                    <tr>
                        <td><?= e($payout['date_from']) ?> to <?= e($payout['date_to']) ?></td>
                        <td><?= (int) $payout['deliveries_count'] ?></td>
                        <td><?= format_money($payout['payout_amount']) ?></td>
                        <td><span class="badge badge-<?= status_class($payout['status']) ?>"><?= e($payout['status']) ?></span></td>
                        <td><?= e($payout['payout_method']) ?></td>
                        <td><?= e($payout['transaction_id'] ?: 'Waiting') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$payouts): ?>
                    <tr><td colspan="6">No rider payouts created yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
