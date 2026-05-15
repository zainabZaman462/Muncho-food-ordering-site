<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $orderId = (int) ($_POST['order_id'] ?? 0);

    $stmt = $pdo->prepare(
        'SELECT o.*, u.phone AS customer_phone, r.name AS restaurant_name, r.city AS restaurant_city, r.location AS restaurant_location
         FROM orders o
         JOIN users u ON u.id = o.user_id
         JOIN restaurants r ON r.id = o.restaurant_id
         WHERE o.id = ?
         LIMIT 1'
    );
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        set_flash('error', 'Order not found.');
        redirect('admin/delivery_assign.php');
    }

    if ($action === 'assign') {
        $riderId = (int) ($_POST['rider_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM delivery_riders WHERE id = ? AND status = 'approved' LIMIT 1");
        $stmt->execute([$riderId]);
        $selectedRider = $stmt->fetch();

        if (!$selectedRider) {
            set_flash('error', 'Please choose an approved rider.');
            redirect('admin/delivery_assign.php');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO delivery_assignments (order_id, rider_id, assigned_by, status, delivery_fee, notes)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rider_id = VALUES(rider_id), assigned_by = VALUES(assigned_by),
                status = IF(status = "Delivered", status, "Pending"),
                delivery_fee = VALUES(delivery_fee), notes = VALUES(notes), assigned_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            $orderId,
            $riderId,
            $admin['id'],
            'Pending',
            delivery_fee_amount(),
            trim($_POST['notes'] ?? ''),
        ]);

        $assignment = active_delivery_assignment($pdo, $orderId);
        if ($assignment) {
            log_delivery_tracking($pdo, $assignment, 'Pending', 'Rider assigned by admin.');
        }
        create_notification($pdo, 'rider', $riderId, 'New delivery assignment', 'Order ' . $order['order_number'] . ' has been assigned to you.', 'delivery/orders.php');
        create_notification($pdo, 'customer', $order['user_id'], 'Rider assigned', 'A delivery rider has been assigned to your order ' . $order['order_number'] . '.', 'tracking.php?order_id=' . $orderId);
        simulated_sms($pdo, $order['customer_phone'], 'customer', $order['user_id'], 'Muncho: Rider assigned for order ' . $order['order_number'] . '.');
        set_flash('success', 'Rider assigned successfully.');
    }

    if ($action === 'remove') {
        $stmt = $pdo->prepare('DELETE FROM delivery_assignments WHERE order_id = ?');
        $stmt->execute([$orderId]);
        create_notification($pdo, 'customer', $order['user_id'], 'Delivery assignment updated', 'Your rider assignment for order ' . $order['order_number'] . ' is being updated.', 'orders.php');
        set_flash('success', 'Rider assignment removed.');
    }

    redirect('admin/delivery_assign.php');
}

$stmt = $pdo->query(
    "SELECT o.*, u.name AS customer_name, u.phone AS customer_phone,
            r.name AS restaurant_name, r.location AS restaurant_location, r.city AS restaurant_city,
            da.id AS assignment_id, da.status AS delivery_status, da.rider_id,
            dr.full_name AS rider_name, dr.city AS rider_city, dr.availability_status
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     LEFT JOIN delivery_riders dr ON dr.id = da.rider_id
     WHERE o.order_status IN ('Pending','Preparing','Out for delivery')
     ORDER BY o.created_at DESC"
);
$orders = $stmt->fetchAll();

$riders = $pdo->query(
    "SELECT id, full_name, phone, city, vehicle_type, vehicle_number, availability_status
     FROM delivery_riders
     WHERE status = 'approved'
     ORDER BY availability_status = 'Online' DESC, city, full_name"
)->fetchAll();

$ridersByCity = [];
foreach ($riders as $riderRow) {
    $ridersByCity[strtolower($riderRow['city'])][] = $riderRow;
}

$page_title = 'Delivery Assignment';
require_once __DIR__ . '/../includes/header.php';
$active = 'delivery_assign.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Delivery Assignment</span>
                <h1>Assign riders to orders</h1>
                <p>Assign, reassign, or remove riders. City-matched online riders are listed first.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/riders.php') ?>">Manage riders</a>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Open orders</span><strong><?= count($orders) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Approved riders</span><strong><?= count($riders) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Online riders</span><strong><?= count(array_filter($riders, fn($r) => $r['availability_status'] === 'Online')) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Delivery fee</span><strong><?= format_money(delivery_fee_amount()) ?></strong></div>
        </div>

        <div class="grid">
            <?php foreach ($orders as $order): ?>
                <?php
                $cityKey = strtolower((string) ($order['restaurant_city'] ?: $order['restaurant_location']));
                $matched = $ridersByCity[$cityKey] ?? [];
                $otherRiders = array_filter($riders, fn($r) => strtolower($r['city']) !== $cityKey);
                $orderedRiders = array_merge($matched, $otherRiders);
                ?>
                <article class="card card-body seller-order-card">
                    <div class="section-header">
                        <div>
                            <h2><?= e($order['order_number']) ?></h2>
                            <p><?= e($order['restaurant_name']) ?> - <?= e($order['customer_name']) ?> - <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></p>
                        </div>
                        <span class="badge badge-<?= status_class($order['delivery_status'] ?: 'Pending') ?>"><?= e($order['delivery_status'] ?: 'Unassigned') ?></span>
                    </div>

                    <div class="delivery-route-grid">
                        <span><strong>Pickup</strong><?= e($order['restaurant_location']) ?><?= $order['restaurant_city'] ? ', ' . e($order['restaurant_city']) : '' ?></span>
                        <span><strong>Drop-off</strong><?= e($order['delivery_address']) ?></span>
                        <span><strong>Current rider</strong><?= $order['rider_name'] ? e($order['rider_name'] . ' - ' . $order['availability_status']) : 'Not assigned' ?></span>
                        <span><strong>Total</strong><?= format_money($order['total']) ?></span>
                    </div>

                    <form class="actions" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="assign">
                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <select name="rider_id" required>
                            <option value="">Choose rider</option>
                            <?php foreach ($orderedRiders as $riderOption): ?>
                                <option value="<?= (int) $riderOption['id'] ?>" <?= (int) $order['rider_id'] === (int) $riderOption['id'] ? 'selected' : '' ?>>
                                    <?= e($riderOption['full_name']) ?> - <?= e($riderOption['city']) ?> - <?= e($riderOption['availability_status']) ?> - <?= e($riderOption['vehicle_type']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input name="notes" placeholder="Assignment note">
                        <button class="btn btn-primary btn-small" type="submit"><?= $order['rider_id'] ? 'Reassign' : 'Assign' ?></button>
                    </form>

                    <?php if ($order['rider_id']): ?>
                        <form method="post" style="margin-top: 10px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                            <button class="btn btn-danger btn-small" type="submit" data-confirm="Remove rider assignment?">Remove assignment</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php if (!$orders): ?>
                <div class="card empty-state">No pending or active delivery orders require assignment.</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
