<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$restaurantId = (int) $restaurant['id'];

$stmt = $pdo->prepare(
    'SELECT oi.item_name, SUM(oi.quantity) AS qty, SUM(oi.item_total) AS revenue
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     WHERE o.restaurant_id = ?
     GROUP BY oi.item_name
     ORDER BY qty DESC
     LIMIT 10'
);
$stmt->execute([$restaurantId]);
$bestItems = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS report_month, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue
     FROM orders
     WHERE restaurant_id = ? AND order_status <> 'Rejected'
     GROUP BY YEAR(created_at), MONTH(created_at)
     ORDER BY YEAR(created_at) DESC, MONTH(created_at) DESC"
);
$stmt->execute([$restaurantId]);
$monthlySales = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT order_status, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue
     FROM orders
     WHERE restaurant_id = ?
     GROUP BY order_status
     ORDER BY orders_count DESC'
);
$stmt->execute([$restaurantId]);
$orderTrends = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT HOUR(created_at) AS order_hour, COUNT(*) AS orders_count
     FROM orders
     WHERE restaurant_id = ?
     GROUP BY HOUR(created_at)
     ORDER BY orders_count DESC
     LIMIT 8"
);
$stmt->execute([$restaurantId]);
$peakHours = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT u.name, u.email, COUNT(o.id) AS orders_count, COALESCE(SUM(o.total), 0) AS spent
     FROM orders o
     JOIN users u ON u.id = o.user_id
     WHERE o.restaurant_id = ?
     GROUP BY u.id
     HAVING orders_count > 1
     ORDER BY orders_count DESC, spent DESC
     LIMIT 10'
);
$stmt->execute([$restaurantId]);
$retention = $stmt->fetchAll();

$itemChart = [
    'labels' => array_map(static fn($row) => $row['item_name'], array_slice($bestItems, 0, 6)),
    'values' => array_map(static fn($row) => (float) $row['qty'], array_slice($bestItems, 0, 6)),
];
$monthChart = [
    'labels' => array_map(static fn($row) => $row['report_month'], array_reverse($monthlySales)),
    'values' => array_map(static fn($row) => (float) $row['revenue'], array_reverse($monthlySales)),
];

$page_title = 'Seller Reports';
require_once __DIR__ . '/../includes/header.php';
$active = 'reports.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Reports</span>
                <h1>Reports and analytics</h1>
                <p>Best sellers, monthly sales, order trends, peak ordering hours, and customer retention.</p>
            </div>
        </div>

        <div class="admin-report-actions">
            <?php foreach (['best_items' => 'Best selling items', 'monthly_sales' => 'Monthly sales', 'order_trends' => 'Order trends', 'peak_hours' => 'Peak hours', 'retention' => 'Customer retention'] as $type => $label): ?>
                <div class="card card-body">
                    <h3><?= e($label) ?></h3>
                    <div class="actions">
                        <a class="btn btn-ghost btn-small" href="<?= url('seller/export.php?type=' . $type . '&format=csv') ?>">CSV</a>
                        <a class="btn btn-ghost btn-small" href="<?= url('seller/export.php?type=' . $type . '&format=excel') ?>">Excel</a>
                        <a class="btn btn-primary btn-small" target="_blank" href="<?= url('seller/export.php?type=' . $type . '&format=pdf') ?>">PDF</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="admin-chart-grid">
            <article class="card card-body admin-chart-card">
                <div class="admin-card-title"><div><h2>Best selling items</h2><p>Quantity sold by item.</p></div></div>
                <canvas data-admin-chart="donut" data-labels="<?= e(json_encode($itemChart['labels'])) ?>" data-values="<?= e(json_encode($itemChart['values'])) ?>"></canvas>
            </article>
            <article class="card card-body admin-chart-card">
                <div class="admin-card-title"><div><h2>Monthly sales</h2><p>Revenue by month.</p></div></div>
                <canvas data-admin-chart="bar" data-labels="<?= e(json_encode($monthChart['labels'])) ?>" data-values="<?= e(json_encode($monthChart['values'])) ?>"></canvas>
            </article>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <div class="card card-body"><h2>Order trends</h2><div class="table-wrap"><table><thead><tr><th>Status</th><th>Orders</th><th>Revenue</th></tr></thead><tbody><?php foreach ($orderTrends as $row): ?><tr><td><span class="badge badge-<?= status_class($row['order_status']) ?>"><?= e($row['order_status']) ?></span></td><td><?= (int) $row['orders_count'] ?></td><td><?= format_money($row['revenue']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
            <div class="card card-body"><h2>Peak ordering hours</h2><div class="table-wrap"><table><thead><tr><th>Hour</th><th>Orders</th></tr></thead><tbody><?php foreach ($peakHours as $row): ?><tr><td><?= e(date('h:00 A', strtotime($row['order_hour'] . ':00'))) ?></td><td><?= (int) $row['orders_count'] ?></td></tr><?php endforeach; ?></tbody></table></div></div>
            <div class="card card-body"><h2>Best selling items</h2><div class="table-wrap"><table><thead><tr><th>Item</th><th>Qty</th><th>Revenue</th></tr></thead><tbody><?php foreach ($bestItems as $row): ?><tr><td><?= e($row['item_name']) ?></td><td><?= (int) $row['qty'] ?></td><td><?= format_money($row['revenue']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
            <div class="card card-body"><h2>Returning customers</h2><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Orders</th><th>Spent</th></tr></thead><tbody><?php foreach ($retention as $row): ?><tr><td><?= e($row['name']) ?><br><span class="help-text"><?= e($row['email']) ?></span></td><td><?= (int) $row['orders_count'] ?></td><td><?= format_money($row['spent']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
