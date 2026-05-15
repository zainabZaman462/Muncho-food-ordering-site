<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

$ordersByStatus = $pdo->query(
    'SELECT order_status, COUNT(*) AS total, COALESCE(SUM(total), 0) AS value
     FROM orders
     GROUP BY order_status
     ORDER BY total DESC'
)->fetchAll();

$restaurantRevenue = $pdo->query(
    "SELECT r.name, COUNT(o.id) AS orders_count, COALESCE(SUM(o.total), 0) AS revenue
     FROM restaurants r
     LEFT JOIN orders o ON o.restaurant_id = r.id AND o.order_status <> 'Rejected'
     GROUP BY r.id
     ORDER BY revenue DESC
     LIMIT 10"
)->fetchAll();

$topItems = $pdo->query(
    'SELECT item_name, SUM(quantity) AS qty, SUM(item_total) AS revenue
     FROM order_items
     GROUP BY item_name
     ORDER BY qty DESC
     LIMIT 10'
)->fetchAll();

$customerOrders = $pdo->query(
    'SELECT u.name, u.email, COUNT(o.id) AS orders_count, COALESCE(SUM(o.total), 0) AS spent
     FROM users u
     LEFT JOIN orders o ON o.user_id = u.id
     GROUP BY u.id
     ORDER BY spent DESC
     LIMIT 10'
)->fetchAll();

$page_title = 'Reports';
require_once __DIR__ . '/../includes/header.php';
$active = 'reports.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Reports</span>
                <h1>Reports and analytics</h1>
                <p>Download daily sales, revenue, restaurant performance, user growth, and completion reports.</p>
            </div>
        </div>

        <div class="admin-report-actions">
            <?php
            $reportTypes = [
                'daily_sales' => 'Daily sales',
                'monthly_revenue' => 'Monthly revenue',
                'restaurant_performance' => 'Restaurant performance',
                'user_growth' => 'User growth',
                'order_completion' => 'Order completion',
                'daily_close' => 'Daily closing',
            ];
            ?>
            <?php foreach ($reportTypes as $type => $label): ?>
                <div class="card card-body">
                    <h3><?= e($label) ?></h3>
                    <div class="actions">
                        <a class="btn btn-ghost btn-small" href="<?= url('admin/export.php?type=' . $type . '&format=csv') ?>">CSV</a>
                        <a class="btn btn-ghost btn-small" href="<?= url('admin/export.php?type=' . $type . '&format=excel') ?>">Excel</a>
                        <a class="btn btn-primary btn-small" href="<?= url('admin/export.php?type=' . $type . '&format=pdf') ?>" target="_blank">PDF</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-2">
            <div class="card card-body">
                <h2>Orders by status</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Status</th><th>Orders</th><th>Value</th></tr></thead>
                        <tbody>
                        <?php foreach ($ordersByStatus as $row): ?>
                            <tr>
                                <td><span class="badge badge-<?= status_class($row['order_status']) ?>"><?= e($row['order_status']) ?></span></td>
                                <td><?= (int) $row['total'] ?></td>
                                <td><?= format_money($row['value']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$ordersByStatus): ?>
                            <tr><td colspan="3">No order data.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card card-body">
                <h2>Restaurant revenue</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Restaurant</th><th>Orders</th><th>Revenue</th></tr></thead>
                        <tbody>
                        <?php foreach ($restaurantRevenue as $row): ?>
                            <tr>
                                <td><?= e($row['name']) ?></td>
                                <td><?= (int) $row['orders_count'] ?></td>
                                <td><?= format_money($row['revenue']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card card-body">
                <h2>Top selling items</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Item</th><th>Qty</th><th>Revenue</th></tr></thead>
                        <tbody>
                        <?php foreach ($topItems as $row): ?>
                            <tr>
                                <td><?= e($row['item_name']) ?></td>
                                <td><?= (int) $row['qty'] ?></td>
                                <td><?= format_money($row['revenue']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$topItems): ?>
                            <tr><td colspan="3">No item sales yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card card-body">
                <h2>Customer spending</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Customer</th><th>Orders</th><th>Spent</th></tr></thead>
                        <tbody>
                        <?php foreach ($customerOrders as $row): ?>
                            <tr>
                                <td><?= e($row['name']) ?><br><span class="help-text"><?= e($row['email']) ?></span></td>
                                <td><?= (int) $row['orders_count'] ?></td>
                                <td><?= format_money($row['spent']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
