<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM restaurants) AS total_restaurants,
        (SELECT COUNT(*) FROM restaurants WHERE status = 'pending') AS pending_restaurants,
        (SELECT COUNT(*) FROM restaurants WHERE status = 'approved') AS active_restaurants,
        (SELECT COUNT(*) FROM orders) AS total_orders,
        (SELECT COUNT(*) FROM orders WHERE order_status = 'Delivered') AS delivered_orders,
        (SELECT COUNT(*) FROM orders WHERE order_status = 'Rejected') AS cancelled_orders,
        (SELECT COUNT(*) FROM delivery_riders) AS total_riders,
        (SELECT COUNT(*) FROM delivery_riders WHERE availability_status = 'Online') AS online_riders,
        (SELECT COUNT(*) FROM delivery_assignments WHERE status IN ('Pending','Accepted','Picked Up','On The Way')) AS active_deliveries,
        (SELECT COUNT(*) FROM refund_requests WHERE status = 'pending') AS pending_refunds,
        (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_status = 'Completed') AS collected_payments,
        (SELECT COALESCE(SUM(total), 0) FROM orders WHERE order_status <> 'Rejected') AS total_revenue"
)->fetch();

$weeklySales = array_reverse($pdo->query(
    "SELECT DATE(created_at) AS label, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue
     FROM orders
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
       AND order_status <> 'Rejected'
     GROUP BY DATE(created_at)
     ORDER BY label DESC"
)->fetchAll());

$monthlyRevenue = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%b %Y') AS label, COALESCE(SUM(total), 0) AS revenue
     FROM orders
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
       AND order_status <> 'Rejected'
     GROUP BY YEAR(created_at), MONTH(created_at)
     ORDER BY YEAR(created_at), MONTH(created_at)"
)->fetchAll();

$topRestaurants = $pdo->query(
    "SELECT r.name, COUNT(o.id) AS orders_count, COALESCE(SUM(o.total), 0) AS revenue
     FROM restaurants r
     LEFT JOIN orders o ON o.restaurant_id = r.id AND o.order_status <> 'Rejected'
     GROUP BY r.id
     ORDER BY revenue DESC, orders_count DESC
     LIMIT 6"
)->fetchAll();

$topFoods = $pdo->query(
    'SELECT item_name, SUM(quantity) AS qty
     FROM order_items
     GROUP BY item_name
     ORDER BY qty DESC
     LIMIT 6'
)->fetchAll();

$ordersByStatus = $pdo->query(
    'SELECT order_status, COUNT(*) AS total
     FROM orders
     GROUP BY order_status
     ORDER BY total DESC'
)->fetchAll();

$recentOrders = $pdo->query(
    'SELECT o.*, u.name AS customer_name, r.name AS restaurant_name
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     ORDER BY o.created_at DESC
     LIMIT 7'
)->fetchAll();

$pendingApprovals = $pdo->query(
    "SELECT id, name, owner_name, cuisine, location, created_at
     FROM restaurants
     WHERE status = 'pending'
     ORDER BY created_at DESC
     LIMIT 5"
)->fetchAll();

$chart = static function (array $rows, string $labelKey, string $valueKey): array {
    return [
        'labels' => array_map(static fn($row) => (string) $row[$labelKey], $rows),
        'values' => array_map(static fn($row) => (float) $row[$valueKey], $rows),
    ];
};

$weeklyChart = $chart($weeklySales, 'label', 'orders_count');
$monthlyChart = $chart($monthlyRevenue, 'label', 'revenue');
$restaurantChart = $chart($topRestaurants, 'name', 'revenue');
$foodChart = $chart($topFoods, 'item_name', 'qty');
$statusChart = $chart($ordersByStatus, 'order_status', 'total');

$page_title = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
$active = 'dashboard.php';
?>

<section class="container dashboard-shell admin-dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Control Center</span>
                <h1>Dashboard overview</h1>
                <p>Live platform performance, approvals, revenue, orders, and operational health.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-primary" href="<?= url('admin/daybook.php') ?>">Daily ops</a>
                <a class="btn btn-ghost" href="<?= url('admin/daily_close.php') ?>">Close day</a>
                <a class="btn btn-ghost" href="<?= url('admin/delivery_assign.php') ?>">Assign riders</a>
                <a class="btn btn-ghost" href="<?= url('admin/reports.php') ?>">Open reports</a>
                <a class="btn btn-ghost" href="<?= url('admin/restaurants.php?status=pending') ?>">Review approvals</a>
            </div>
        </div>

        <div class="admin-stat-grid">
            <div class="card stat-card admin-stat-card"><span>Total users</span><strong><?= (int) $stats['total_users'] ?></strong><small>Registered customers</small></div>
            <div class="card stat-card admin-stat-card"><span>Total restaurants</span><strong><?= (int) $stats['total_restaurants'] ?></strong><small>All seller accounts</small></div>
            <div class="card stat-card admin-stat-card"><span>Total orders</span><strong><?= (int) $stats['total_orders'] ?></strong><small>Platform orders</small></div>
            <div class="card stat-card admin-stat-card"><span>Total revenue</span><strong><?= format_money($stats['total_revenue']) ?></strong><small>Non-rejected orders</small></div>
            <div class="card stat-card admin-stat-card"><span>Pending approvals</span><strong><?= (int) $stats['pending_restaurants'] ?></strong><small>Need admin review</small></div>
            <div class="card stat-card admin-stat-card"><span>Active restaurants</span><strong><?= (int) $stats['active_restaurants'] ?></strong><small>Approved sellers</small></div>
            <div class="card stat-card admin-stat-card"><span>Delivered orders</span><strong><?= (int) $stats['delivered_orders'] ?></strong><small>Completed successfully</small></div>
            <div class="card stat-card admin-stat-card"><span>Cancelled orders</span><strong><?= (int) $stats['cancelled_orders'] ?></strong><small>Rejected/cancelled</small></div>
            <div class="card stat-card admin-stat-card"><span>Total riders</span><strong><?= (int) $stats['total_riders'] ?></strong><small><?= (int) $stats['online_riders'] ?> online now</small></div>
            <div class="card stat-card admin-stat-card"><span>Active deliveries</span><strong><?= (int) $stats['active_deliveries'] ?></strong><small>Rider workflow</small></div>
            <div class="card stat-card admin-stat-card"><span>Pending refunds</span><strong><?= (int) $stats['pending_refunds'] ?></strong><small>Need decision</small></div>
            <div class="card stat-card admin-stat-card"><span>Collected payments</span><strong><?= format_money($stats['collected_payments']) ?></strong><small>Simulated gateway</small></div>
        </div>

        <div class="admin-chart-grid">
            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Weekly sales</h2>
                        <p>Orders placed during the last seven days.</p>
                    </div>
                    <span class="badge badge-info">Orders</span>
                </div>
                <canvas data-admin-chart="line" data-labels="<?= e(json_encode($weeklyChart['labels'])) ?>" data-values="<?= e(json_encode($weeklyChart['values'])) ?>"></canvas>
            </article>

            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Monthly revenue</h2>
                        <p>Revenue trend from successful orders.</p>
                    </div>
                    <span class="badge badge-success">Revenue</span>
                </div>
                <canvas data-admin-chart="bar" data-labels="<?= e(json_encode($monthlyChart['labels'])) ?>" data-values="<?= e(json_encode($monthlyChart['values'])) ?>"></canvas>
            </article>

            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Top restaurants</h2>
                        <p>Restaurants ranked by order value.</p>
                    </div>
                    <a class="btn btn-ghost btn-small" href="<?= url('admin/restaurants.php') ?>">Manage</a>
                </div>
                <canvas data-admin-chart="horizontal" data-labels="<?= e(json_encode($restaurantChart['labels'])) ?>" data-values="<?= e(json_encode($restaurantChart['values'])) ?>"></canvas>
            </article>

            <article class="card card-body admin-chart-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Most ordered foods</h2>
                        <p>Food demand across all restaurants.</p>
                    </div>
                    <span class="badge badge-warning">Quantity</span>
                </div>
                <canvas data-admin-chart="donut" data-labels="<?= e(json_encode($foodChart['labels'])) ?>" data-values="<?= e(json_encode($foodChart['values'])) ?>"></canvas>
            </article>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body analytics-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Order status mix</h2>
                        <p>Current fulfillment state of platform orders.</p>
                    </div>
                </div>
                <?php $maxStatus = max(1, ...array_map(fn($row) => (int) $row['total'], $ordersByStatus ?: [['total' => 1]])); ?>
                <?php foreach ($ordersByStatus as $row): ?>
                    <div class="chart-row">
                        <span><?= e($row['order_status']) ?></span>
                        <div><i style="width: <?= max(8, ((int) $row['total'] / $maxStatus) * 100) ?>%;"></i></div>
                        <strong><?= (int) $row['total'] ?></strong>
                    </div>
                <?php endforeach; ?>
                <?php if (!$ordersByStatus): ?>
                    <p class="help-text">No order status data yet.</p>
                <?php endif; ?>
            </article>

            <article class="card card-body">
                <div class="admin-card-title">
                    <div>
                        <h2>Pending restaurant approvals</h2>
                        <p>New seller applications waiting for review.</p>
                    </div>
                    <a class="btn btn-ghost btn-small" href="<?= url('admin/restaurants.php?status=pending') ?>">View all</a>
                </div>
                <div class="admin-mini-list">
                    <?php foreach ($pendingApprovals as $restaurant): ?>
                        <a href="<?= url('admin/restaurant_view.php?id=' . $restaurant['id']) ?>">
                            <strong><?= e($restaurant['name']) ?></strong>
                            <span><?= e($restaurant['owner_name']) ?> - <?= e($restaurant['cuisine']) ?> - <?= e($restaurant['location']) ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$pendingApprovals): ?>
                        <p class="help-text">No pending approvals right now.</p>
                    <?php endif; ?>
                </div>
            </article>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Recent orders</h2>
                <p>Quick operational view for support and fulfillment monitoring.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/orders.php') ?>">Manage all orders</a>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Restaurant</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Details</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td><strong><?= e($order['order_number']) ?></strong><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span></td>
                        <td><?= e($order['customer_name']) ?></td>
                        <td><?= e($order['restaurant_name']) ?></td>
                        <td><?= format_money($order['total']) ?></td>
                        <td><span class="badge badge-<?= status_class($order['payment_status']) ?>"><?= e($order['payment_status']) ?></span></td>
                        <td><span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span></td>
                        <td><a class="btn btn-ghost btn-small" href="<?= url('admin/order_view.php?id=' . $order['id']) ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recentOrders): ?>
                    <tr><td colspan="7">No orders yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
