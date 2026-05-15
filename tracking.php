<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$orderId = (int) ($_GET['order_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT o.*, r.name AS restaurant_name, r.location AS restaurant_location, r.latitude AS restaurant_latitude, r.longitude AS restaurant_longitude,
            a.latitude AS customer_latitude, a.longitude AS customer_longitude,
            da.status AS delivery_status, dr.full_name AS rider_name, dr.phone AS rider_phone, dr.current_lat AS rider_latitude, dr.current_long AS rider_longitude
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     LEFT JOIN addresses a ON a.id = o.address_id
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     LEFT JOIN delivery_riders dr ON dr.id = da.rider_id
     WHERE o.id = ? AND o.user_id = ?
     LIMIT 1'
);
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect('orders.php');
}

$page_title = 'Live Order Tracking';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Live Tracking</span>
                <h1><?= e($order['order_number']) ?></h1>
                <p>Follow your <?= e($order['restaurant_name']) ?> order from confirmation to delivery.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('orders.php') ?>">Back to orders</a>
        </div>

        <div class="card card-body tracking-panel" data-order-tracker data-order-id="<?= (int) $order['id'] ?>">
            <span class="badge badge-<?= status_class($order['order_status']) ?>" data-track-badge><?= e($order['order_status']) ?></span>
            <h2 data-track-title><?= e($order['order_status']) ?></h2>
            <p data-track-meta>Last updated: <?= e(date('d M Y, h:i A', strtotime($order['updated_at']))) ?></p>
            <div class="tracking-info-grid">
                <span><strong><?= e(delivery_eta_text($order)) ?></strong> Estimated arrival</span>
                <span><strong><?= e($order['delivery_time_slot'] ?: 'ASAP - 30 to 45 minutes') ?></strong> Delivery slot</span>
                <span><strong><?= e($order['payment_method']) ?></strong> <?= e($order['payment_status']) ?></span>
            </div>
            <div class="map-panel live-tracking-map">
                <span class="map-pin restaurant-pin" style="left: 22%; top: 52%;">Restaurant</span>
                <span class="map-pin rider-pin" style="left: 48%; top: 40%;">Rider</span>
                <span class="map-pin customer-pin" style="left: 76%; top: 60%;">You</span>
            </div>
            <div class="delivery-route-grid">
                <span><strong>Restaurant</strong><?= e($order['restaurant_name']) ?> - <?= e($order['restaurant_location']) ?><small><?= e(($order['restaurant_latitude'] ?: '31.5204') . ', ' . ($order['restaurant_longitude'] ?: '74.3587')) ?></small></span>
                <span><strong>Rider</strong><?= e($order['rider_name'] ?: 'Waiting for assignment') ?><?= $order['rider_phone'] ? ' - ' . e($order['rider_phone']) : '' ?><small><?= e(($order['rider_latitude'] ?: '31.5100') . ', ' . ($order['rider_longitude'] ?: '74.3400')) ?></small></span>
                <span><strong>Customer</strong><?= e($order['delivery_address']) ?><small><?= e(($order['customer_latitude'] ?: '31.5000') . ', ' . ($order['customer_longitude'] ?: '74.3300')) ?></small></span>
            </div>
            <div class="tracking-progress">
                <i data-track-progress style="width: 0%;"></i>
            </div>
            <div class="flow-steps tracking-steps" data-track-steps>
                <span>Pending</span>
                <span>Preparing</span>
                <span>Out for delivery</span>
                <span>Delivered</span>
            </div>
            <p class="help-text">Status refreshes automatically so you can keep an eye on your meal.</p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
