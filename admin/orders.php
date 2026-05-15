<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$allowedStatuses = ['Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected'];

if (is_post()) {
    verify_csrf();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $status = $_POST['order_status'] ?? '';

    if (in_array($status, $allowedStatuses, true)) {
        $stmt = $pdo->prepare('SELECT order_status, user_id, order_number FROM orders WHERE id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        $currentStatus = $order['order_status'] ?? null;

        if (!$currentStatus) {
            set_flash('error', 'Order not found.');
        } elseif (!can_transition_order_status($currentStatus, $status)) {
            set_flash('error', 'Invalid order status change.');
        } else {
            $stmt = $pdo->prepare('UPDATE orders SET order_status = ? WHERE id = ?');
            $stmt->execute([$status, $orderId]);
            create_notification(
                $pdo,
                'customer',
                $order['user_id'],
                'Order status updated',
                'Your order ' . $order['order_number'] . ' is now ' . $status . '.',
                'orders.php'
            );
            set_flash('success', 'Order status updated.');
        }
    }
    redirect('admin/orders.php');
}

$statusFilter = trim($_GET['status'] ?? '');
$q = trim($_GET['q'] ?? '');
$whereParts = [];
$params = [];
if (in_array($statusFilter, $allowedStatuses, true)) {
    $whereParts[] = 'o.order_status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $whereParts[] = '(o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR r.name LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term, $term);
}
$where = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$stmt = $pdo->prepare(
    "SELECT o.*, u.name AS customer_name, r.name AS restaurant_name
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     $where
     ORDER BY o.created_at DESC"
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$page_title = 'Monitor Orders';
require_once __DIR__ . '/../includes/header.php';
$active = 'orders.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Orders</span>
                <h1>Monitor all orders</h1>
                <p>View and update every platform order.</p>
            </div>
            <a class="btn btn-primary" href="<?= url('admin/delivery_assign.php') ?>">Assign riders</a>
        </div>

        <form class="filter-bar" method="get" style="margin: 0 0 22px;">
            <input name="q" value="<?= e($q) ?>" placeholder="Search order, customer, restaurant">
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($allowedStatuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/orders.php') ?>">Reset</a>
        </form>

        <div class="table-wrap admin-table-wrap admin-orders-table">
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
                    <th>Update</th>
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
                        <td><?= e($order['order_number']) ?><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span></td>
                        <td><?= e($order['customer_name']) ?></td>
                        <td><?= e($order['restaurant_name']) ?></td>
                        <td><?= format_money($order['total']) ?></td>
                        <td><?= e($order['payment_method']) ?></td>
                        <td><span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span></td>
                        <td><a class="btn btn-ghost btn-small" href="<?= url('admin/order_view.php?id=' . $order['id']) ?>">Open</a></td>
                        <td>
                            <form class="actions" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <select name="order_status">
                                    <?php foreach ($nextStatuses as $status): ?>
                                        <option value="<?= e($status) ?>" <?= $order['order_status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-ghost btn-small" type="submit" <?= count($nextStatuses) <= 1 ? 'disabled' : '' ?>>Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$orders): ?>
                    <tr><td colspan="8">No orders found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
