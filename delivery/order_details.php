<?php
require_once __DIR__ . '/../includes/init.php';

$rider = require_rider($pdo);
$assignmentId = (int) ($_GET['id'] ?? $_POST['assignment_id'] ?? 0);
$statuses = ['Pending', 'Accepted', 'Picked Up', 'On The Way', 'Delivered', 'Cancelled'];
$errors = [];

$stmt = $pdo->prepare(
    'SELECT da.*, o.order_number, o.user_id, o.total, o.payment_method, o.payment_status, o.customer_note, o.delivery_address, o.delivery_time_slot,
            u.name AS customer_name, u.phone AS customer_phone,
            a.latitude AS customer_latitude, a.longitude AS customer_longitude,
            r.name AS restaurant_name, r.location AS restaurant_location, r.phone AS restaurant_phone,
            r.latitude AS restaurant_latitude, r.longitude AS restaurant_longitude
     FROM delivery_assignments da
     JOIN orders o ON o.id = da.order_id
     JOIN users u ON u.id = o.user_id
     LEFT JOIN addresses a ON a.id = o.address_id
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE da.id = ? AND da.rider_id = ?
     LIMIT 1'
);
$stmt->execute([$assignmentId, $rider['id']]);
$assignment = $stmt->fetch();

if (!$assignment) {
    set_flash('error', 'Delivery assignment not found.');
    redirect('delivery/orders.php');
}

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'status') {
        $nextStatus = $_POST['status'] ?? '';
        if (in_array($nextStatus, $statuses, true) && update_delivery_status($pdo, $assignment, $nextStatus, 'Status updated from order details')) {
            create_notification($pdo, 'customer', $assignment['user_id'], 'Delivery update', 'Your order ' . $assignment['order_number'] . ' is now ' . $nextStatus . '.', 'tracking.php?order_id=' . $assignment['order_id']);
            simulated_sms($pdo, $assignment['customer_phone'], 'customer', $assignment['user_id'], 'Muncho update: order ' . $assignment['order_number'] . ' is now ' . $nextStatus . '.');
            set_flash('success', 'Delivery status updated.');
            redirect('delivery/order_details.php?id=' . $assignmentId);
        }
        $errors[] = 'Invalid delivery status change.';
    }

    if ($action === 'proof') {
        $proofType = ($_POST['proof_type'] ?? 'delivery_image') === 'signature_image' ? 'signature_image' : 'delivery_image';
        if (empty($_FILES['proof_file']) || ($_FILES['proof_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Choose a delivery proof image first.';
        } else {
            $file = $_FILES['proof_file'];
            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];
            $info = @getimagesize($file['tmp_name']);
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Upload failed. Try another image.';
            } elseif ($file['size'] > 2 * 1024 * 1024) {
                $errors[] = 'Proof image must be 2MB or smaller.';
            } elseif (!$info || empty($allowed[$info['mime']])) {
                $errors[] = 'Only JPG, PNG, or WEBP proof images are allowed.';
            } else {
                $dir = __DIR__ . '/../uploads/delivery_proofs';
                if (!is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                $fileName = 'proof_' . $assignment['order_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
                $target = $dir . '/' . $fileName;
                if (!move_uploaded_file($file['tmp_name'], $target)) {
                    $errors[] = 'Could not save proof image.';
                } else {
                    $path = 'uploads/delivery_proofs/' . $fileName;
                    $stmt = $pdo->prepare(
                        'INSERT INTO delivery_proofs (assignment_id, order_id, rider_id, proof_type, file_path)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([$assignment['id'], $assignment['order_id'], $rider['id'], $proofType, $path]);
                    set_flash('success', 'Delivery proof uploaded.');
                    redirect('delivery/order_details.php?id=' . $assignmentId);
                }
            }
        }
    }
}

$nextStatuses = array_values(array_filter($statuses, function ($next) use ($assignment) {
    return can_transition_delivery_status($assignment['status'], $next);
}));

$stmt = $pdo->prepare('SELECT * FROM delivery_tracking_logs WHERE assignment_id = ? ORDER BY created_at DESC');
$stmt->execute([$assignment['id']]);
$logs = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM delivery_proofs WHERE assignment_id = ? ORDER BY uploaded_at DESC');
$stmt->execute([$assignment['id']]);
$proofs = $stmt->fetchAll();

$page_title = 'Delivery Details';
require_once __DIR__ . '/../includes/header.php';
$active = 'orders.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Delivery Details</span>
                <h1><?= e($assignment['order_number']) ?></h1>
                <p>Pickup, customer address, route simulation, status workflow, and delivery proof.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-primary" href="<?= url('delivery/chat.php?order_id=' . $assignment['order_id'] . '&with=customer') ?>">Chat customer</a>
                <a class="btn btn-ghost" href="<?= url('delivery/chat.php?order_id=' . $assignment['order_id'] . '&with=seller') ?>">Chat restaurant</a>
                <a class="btn btn-ghost" href="<?= url('delivery/orders.php') ?>">Back to assigned orders</a>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Status</span><strong><?= e($assignment['status']) ?></strong><small>Delivery workflow</small></div>
            <div class="card stat-card admin-stat-card"><span>Order total</span><strong><?= format_money($assignment['total']) ?></strong><small><?= e($assignment['payment_method']) ?></small></div>
            <div class="card stat-card admin-stat-card"><span>Delivery fee</span><strong><?= format_money($assignment['delivery_fee']) ?></strong><small>Rider earning</small></div>
            <div class="card stat-card admin-stat-card"><span>Customer</span><strong><?= e($assignment['customer_name']) ?></strong><small><?= e($assignment['customer_phone']) ?></small></div>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body">
                <h2>Route details</h2>
                <div class="delivery-map map-panel">
                    <span class="map-pin restaurant-pin" style="left: 24%; top: 42%;">Restaurant</span>
                    <span class="map-pin rider-pin" style="left: 52%; top: 35%;">Rider</span>
                    <span class="map-pin customer-pin" style="left: 76%; top: 58%;">Customer</span>
                </div>
                <div class="delivery-route-grid">
                    <span><strong>Pickup</strong><?= e($assignment['restaurant_name']) ?> - <?= e($assignment['restaurant_location']) ?><?= $assignment['restaurant_phone'] ? ' - ' . e($assignment['restaurant_phone']) : '' ?></span>
                    <span><strong>Drop-off</strong><?= e($assignment['delivery_address']) ?></span>
                    <span><strong>Restaurant coordinates</strong><?= e(($assignment['restaurant_latitude'] ?: '31.5204') . ', ' . ($assignment['restaurant_longitude'] ?: '74.3587')) ?></span>
                    <span><strong>Customer coordinates</strong><?= e(($assignment['customer_latitude'] ?: '31.5000') . ', ' . ($assignment['customer_longitude'] ?: '74.3300')) ?></span>
                </div>
            </article>

            <article class="card card-body">
                <h2>Update status</h2>
                <form class="form-grid" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="assignment_id" value="<?= (int) $assignment['id'] ?>">
                    <div class="field">
                        <label>Next delivery status</label>
                        <select name="status">
                            <?php foreach ($nextStatuses as $status): ?>
                                <option value="<?= e($status) ?>"><?= e($status) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-primary" type="submit" <?= count($nextStatuses) <= 1 ? 'disabled' : '' ?>>Update delivery</button>
                </form>
                <p class="help-text">Workflow: Pending, Accepted, Picked Up, On The Way, Delivered, Cancelled.</p>

                <h2 style="margin-top: 22px;">Delivery proof</h2>
                <form class="form-grid" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="proof">
                    <input type="hidden" name="assignment_id" value="<?= (int) $assignment['id'] ?>">
                    <div class="field">
                        <label>Proof type</label>
                        <select name="proof_type">
                            <option value="delivery_image">Delivery image</option>
                            <option value="signature_image">Customer signature image</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Upload proof</label>
                        <input type="file" name="proof_file" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <button class="btn btn-secondary" type="submit">Upload proof</button>
                </form>
            </article>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body">
                <h2>Tracking logs</h2>
                <div class="admin-timeline">
                    <?php foreach ($logs as $log): ?>
                        <div class="active">
                            <i></i>
                            <strong><?= e($log['status']) ?></strong>
                            <span><?= e($log['message'] ?: 'Delivery status updated') ?> - <?= e(date('d M Y, h:i A', strtotime($log['created_at']))) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$logs): ?>
                        <p class="help-text">No tracking logs yet.</p>
                    <?php endif; ?>
                </div>
            </article>

            <article class="card card-body">
                <h2>Uploaded proofs</h2>
                <div class="grid grid-2">
                    <?php foreach ($proofs as $proof): ?>
                        <a class="proof-thumb" href="<?= url($proof['file_path']) ?>" target="_blank" rel="noreferrer">
                            <img src="<?= url($proof['file_path']) ?>" alt="<?= e($proof['proof_type']) ?>">
                            <span><?= e(str_replace('_', ' ', $proof['proof_type'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if (!$proofs): ?>
                    <p class="help-text">No proof uploaded yet.</p>
                <?php endif; ?>
            </article>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
