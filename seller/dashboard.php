<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$restaurantId = (int) $restaurant['id'];

$stmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND DATE(created_at) = CURDATE()) AS today_orders,
        (SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())) AS monthly_orders,
        (SELECT COALESCE(SUM(total), 0) FROM orders WHERE restaurant_id = ? AND order_status <> 'Rejected') AS total_revenue,
        (SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND order_status = 'Pending') AS pending_orders,
        (SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND order_status = 'Delivered') AS completed_orders,
        (SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND order_status = 'Rejected') AS cancelled_orders,
        (SELECT COUNT(*) FROM menu_items WHERE restaurant_id = ?) AS menu_items,
        (SELECT ROUND(AVG(rating), 1) FROM reviews WHERE restaurant_id = ?) AS rating_score"
);
$stmt->execute([$restaurantId, $restaurantId, $restaurantId, $restaurantId, $restaurantId, $restaurantId, $restaurantId, $restaurantId]);
$stats = $stmt->fetch();

$stmt = $pdo->prepare(
    "SELECT DATE(created_at) AS label, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue
     FROM orders
     WHERE restaurant_id = ?
       AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
       AND order_status <> 'Rejected'
     GROUP BY DATE(created_at)
     ORDER BY label ASC"
);
$stmt->execute([$restaurantId]);
$weeklySales = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT DATE_FORMAT(created_at, '%b %Y') AS label, COALESCE(SUM(total), 0) AS revenue
     FROM orders
     WHERE restaurant_id = ?
       AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
       AND order_status <> 'Rejected'
     GROUP BY YEAR(created_at), MONTH(created_at)
     ORDER BY YEAR(created_at), MONTH(created_at)"
);
$stmt->execute([$restaurantId]);
$monthlyEarnings = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT oi.item_name, SUM(oi.quantity) AS qty
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     WHERE o.restaurant_id = ?
     GROUP BY oi.item_name
     ORDER BY qty DESC
     LIMIT 6'
);
$stmt->execute([$restaurantId]);
$topFoods = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT DATE(o.created_at) AS label, COUNT(DISTINCT o.user_id) AS customers
     FROM orders o
     WHERE o.restaurant_id = ?
       AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(o.created_at)
     ORDER BY label ASC"
);
$stmt->execute([$restaurantId]);
$customerGrowth = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT o.*, u.name AS customer_name
     FROM orders o
     JOIN users u ON u.id = o.user_id
     WHERE o.restaurant_id = ?
     ORDER BY o.created_at DESC
     LIMIT 7'
);
$stmt->execute([$restaurantId]);
$recentOrders = $stmt->fetchAll();

$chart = static function (array $rows, string $labelKey, string $valueKey): array {
    return [
        'labels' => array_map(static fn($row) => (string) $row[$labelKey], $rows),
        'values' => array_map(static fn($row) => (float) $row[$valueKey], $rows),
    ];
};

$weeklyChart = $chart($weeklySales, 'label', 'orders_count');
$monthlyChart = $chart($monthlyEarnings, 'label', 'revenue');
$foodChart = $chart($topFoods, 'item_name', 'qty');
$customerChart = $chart($customerGrowth, 'label', 'customers');

$page_title = 'Seller Dashboard';
require_once __DIR__ . '/../includes/header.php';
$active = 'dashboard.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Merchant Control Center</span>
                <h1><?= e($restaurant['name']) ?> dashboard</h1>
                <p>Track restaurant sales, customer demand, order flow, menu health, and ratings from one portal.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-ghost" href="<?= url('seller/reports.php') ?>">Reports</a>
                <a class="btn btn-primary" href="<?= url('seller/orders.php?status=Pending') ?>">Incoming orders</a>
            </div>
        </div>

        <div class="admin-stat-grid">
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Total orders today</span><strong><?= (int) $stats['today_orders'] ?></strong><small>Orders placed today</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Monthly orders</span><strong><?= (int) $stats['monthly_orders'] ?></strong><small>This month</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Total revenue</span><strong><?= format_money($stats['total_revenue']) ?></strong><small>Non-cancelled sales</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Pending orders</span><strong><?= (int) $stats['pending_orders'] ?></strong><small>Need action</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Completed orders</span><strong><?= (int) $stats['completed_orders'] ?></strong><small>Delivered orders</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Cancelled orders</span><strong><?= (int) $stats['cancelled_orders'] ?></strong><small>Rejected/cancelled</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Total menu items</span><strong><?= (int) $stats['menu_items'] ?></strong><small>Listed foods</small></div>
            <div class="card stat-card admin-stat-card seller-kpi-card"><span>Rating score</span><strong><?= e($stats['rating_score'] ?: 'New') ?></strong><small>Customer reviews</small></div>
        </div>

        <div class="admin-chart-grid">
            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Weekly sales</h2>
                        <p>Order volume from the last seven days.</p>
                    </div>
                    <span class="badge badge-info">Orders</span>
                </div>
                <canvas data-admin-chart="line" data-labels="<?= e(json_encode($weeklyChart['labels'])) ?>" data-values="<?= e(json_encode($weeklyChart['values'])) ?>"></canvas>
            </article>

            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Monthly earnings</h2>
                        <p>Revenue trend from successful orders.</p>
                    </div>
                    <span class="badge badge-success">Revenue</span>
                </div>
                <canvas data-admin-chart="bar" data-labels="<?= e(json_encode($monthlyChart['labels'])) ?>" data-values="<?= e(json_encode($monthlyChart['values'])) ?>"></canvas>
            </article>

            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Most ordered foods</h2>
                        <p>Items customers buy most often.</p>
                    </div>
                </div>
                <canvas data-admin-chart="donut" data-labels="<?= e(json_encode($foodChart['labels'])) ?>" data-values="<?= e(json_encode($foodChart['values'])) ?>"></canvas>
            </article>

            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Customer growth</h2>
                        <p>Unique customers ordering each day.</p>
                    </div>
                </div>
                <canvas data-admin-chart="line" data-labels="<?= e(json_encode($customerChart['labels'])) ?>" data-values="<?= e(json_encode($customerChart['values'])) ?>"></canvas>
            </article>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Recent orders</h2>
                <p>Latest customer orders for this restaurant.</p>
            </div>
            <a class="btn btn-ghost btn-small" href="<?= url('seller/orders.php') ?>">View all</a>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td><strong><?= e($order['order_number']) ?></strong></td>
                        <td><?= e($order['customer_name']) ?></td>
                        <td><?= format_money($order['total']) ?></td>
                        <td><span class="badge badge-<?= status_class($order['payment_status']) ?>"><?= e($order['payment_status']) ?></span></td>
                        <td><span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span></td>
                        <td><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recentOrders): ?>
                    <tr><td colspan="6">No orders yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
