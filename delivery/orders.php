<?php
require_once __DIR__ . '/../includes/init.php';

$rider = require_rider($pdo);
$statuses = ['Pending', 'Accepted', 'Picked Up', 'On The Way', 'Delivered', 'Cancelled'];
$statusFilter = trim($_GET['status'] ?? '');
$q = trim($_GET['q'] ?? '');
if ($statusFilter !== '' && !in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}

if (is_post()) {
    verify_csrf();
    $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
    $nextStatus = $_POST['status'] ?? '';

    $stmt = $pdo->prepare(
        'SELECT da.*, o.order_number, o.user_id, u.phone AS customer_phone
         FROM delivery_assignments da
         JOIN orders o ON o.id = da.order_id
         JOIN users u ON u.id = o.user_id
         WHERE da.id = ? AND da.rider_id = ?
         LIMIT 1'
    );
    $stmt->execute([$assignmentId, $rider['id']]);
    $assignment = $stmt->fetch();

    if (!$assignment || !in_array($nextStatus, $statuses, true)) {
        set_flash('error', 'Assignment not found.');
    } elseif (update_delivery_status($pdo, $assignment, $nextStatus, 'Status updated by rider')) {
        create_notification($pdo, 'customer', $assignment['user_id'], 'Delivery update', 'Your order ' . $assignment['order_number'] . ' is now ' . $nextStatus . '.', 'tracking.php?order_id=' . $assignment['order_id']);
        simulated_sms($pdo, $assignment['customer_phone'], 'customer', $assignment['user_id'], 'Muncho update: order ' . $assignment['order_number'] . ' is now ' . $nextStatus . '.');
        set_flash('success', 'Delivery status updated.');
    } else {
        set_flash('error', 'Invalid delivery status change.');
    }
    redirect('delivery/orders.php' . ($statusFilter !== '' ? '?status=' . urlencode($statusFilter) : ''));
}

$where = ['da.rider_id = ?'];
$params = [$rider['id']];
if ($statusFilter !== '') {
    $where[] = 'da.status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(o.order_number LIKE ? OR r.name LIKE ? OR o.delivery_address LIKE ? OR u.name LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term, $term);
}

$stmt = $pdo->prepare(
    'SELECT da.*, o.order_number, o.total, o.payment_method, o.payment_status, o.customer_note, o.delivery_address,
            u.name AS customer_name, u.phone AS customer_phone,
            r.name AS restaurant_name, r.location AS restaurant_location, r.city AS restaurant_city, r.latitude AS restaurant_latitude, r.longitude AS restaurant_longitude
     FROM delivery_assignments da
     JOIN orders o ON o.id = da.order_id
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY da.assigned_at DESC'
);
$stmt->execute($params);
$assignments = $stmt->fetchAll();

$page_title = 'Assigned Orders';
require_once __DIR__ . '/../includes/header.php';
$active = 'orders.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Assignments</span>
                <h1>Assigned delivery orders</h1>
                <p>Accept orders, update pickup and route status, and open delivery details.</p>
            </div>
        </div>

        <form class="filter-bar compact-filter" method="get">
            <input name="q" value="<?= e($q) ?>" placeholder="Search order, restaurant, customer, address">
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('delivery/orders.php') ?>">Reset</a>
        </form>

        <?php if (!$assignments): ?>
            <div class="card empty-state">No assigned delivery orders yet.</div>
        <?php endif; ?>

        <div class="grid">
            <?php foreach ($assignments as $assignment): ?>
                <?php
                $nextStatuses = array_values(array_filter($statuses, function ($next) use ($assignment) {
                    return can_transition_delivery_status($assignment['status'], $next);
                }));
                ?>
                <article class="card card-body seller-order-card delivery-order-card">
                    <div class="section-header">
                        <div>
                            <h2><?= e($assignment['order_number']) ?></h2>
                            <p><?= e($assignment['restaurant_name']) ?> pickup to <?= e($assignment['customer_name']) ?></p>
                        </div>
                        <span class="badge badge-<?= status_class($assignment['status']) ?>"><?= e($assignment['status']) ?></span>
                    </div>

                    <div class="delivery-route-grid">
                        <span><strong>Pickup</strong><?= e($assignment['restaurant_location']) ?><?= $assignment['restaurant_city'] ? ', ' . e($assignment['restaurant_city']) : '' ?></span>
                        <span><strong>Customer</strong><?= e($assignment['delivery_address']) ?></span>
                        <span><strong>Payment</strong><?= e($assignment['payment_method']) ?> - <?= e($assignment['payment_status']) ?></span>
                        <span><strong>Order amount</strong><?= format_money($assignment['total']) ?></span>
                    </div>

                    <?php if ($assignment['customer_note']): ?>
                        <p class="help-text">Order note: <?= e($assignment['customer_note']) ?></p>
                    <?php endif; ?>

                    <div class="actions">
                        <a class="btn btn-ghost btn-small" href="<?= url('delivery/order_details.php?id=' . $assignment['id']) ?>">Open details</a>
                        <a class="btn btn-primary btn-small" href="<?= url('delivery/chat.php?order_id=' . $assignment['order_id'] . '&with=customer') ?>">Chat customer</a>
                        <a class="btn btn-ghost btn-small" href="<?= url('delivery/chat.php?order_id=' . $assignment['order_id'] . '&with=seller') ?>">Chat restaurant</a>
                        <form class="actions" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="assignment_id" value="<?= (int) $assignment['id'] ?>">
                            <select name="status">
                                <?php foreach ($nextStatuses as $status): ?>
                                    <option value="<?= e($status) ?>"><?= e($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-primary btn-small" type="submit" <?= count($nextStatuses) <= 1 ? 'disabled' : '' ?>>Update</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
