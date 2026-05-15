<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$orderId = (int) ($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
$errors = [];
$reasons = ['wrong order', 'delayed delivery', 'missing item', 'payment issue', 'other'];

$stmt = $pdo->prepare(
    'SELECT o.*, r.name AS restaurant_name
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.id = ? AND o.user_id = ?
     LIMIT 1'
);
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect('orders.php');
}

if (is_post()) {
    verify_csrf();
    $reason = in_array($_POST['reason'] ?? '', $reasons, true) ? $_POST['reason'] : 'other';
    $details = trim($_POST['details'] ?? '');

    if ($details === '') {
        $errors[] = 'Please explain the refund request.';
    }

    $stmt = $pdo->prepare("SELECT id FROM refund_requests WHERE order_id = ? AND user_id = ? AND status IN ('pending','approved') LIMIT 1");
    $stmt->execute([$order['id'], $user['id']]);
    if ($stmt->fetchColumn()) {
        $errors[] = 'A refund request is already active for this order.';
    }

    if (!$errors) {
        $payment = latest_payment_for_order($pdo, $order['id']);
        $stmt = $pdo->prepare(
            'INSERT INTO refund_requests (order_id, user_id, restaurant_id, payment_id, reason, details, amount, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$order['id'], $user['id'], $order['restaurant_id'], $payment['id'] ?? null, $reason, $details, $order['total'], 'pending']);
        $stmt = $pdo->prepare("UPDATE orders SET refund_status = 'pending', payment_status = 'Refund Pending' WHERE id = ?");
        $stmt->execute([$order['id']]);
        if ($payment) {
            $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'Refund Pending' WHERE id = ?");
            $stmt->execute([$payment['id']]);
        }
        $adminStmt = $pdo->query('SELECT id FROM admins');
        foreach ($adminStmt->fetchAll() as $adminRow) {
            create_notification($pdo, 'admin', $adminRow['id'], 'Refund requested', 'Customer requested refund for order ' . $order['order_number'] . '.', 'admin/refunds.php');
        }
        create_notification($pdo, 'seller', $order['restaurant_id'], 'Refund requested', 'Refund request received for order ' . $order['order_number'] . '.', 'seller/refunds.php');
        set_flash('success', 'Refund request submitted.');
        redirect('orders.php');
    }
}

$stmt = $pdo->prepare('SELECT * FROM refund_requests WHERE order_id = ? ORDER BY requested_at DESC');
$stmt->execute([$order['id']]);
$refunds = $stmt->fetchAll();

$page_title = 'Request Refund';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Refunds</span>
                <h1>Request refund</h1>
                <p><?= e($order['order_number']) ?> from <?= e($order['restaurant_name']) ?> for <?= format_money($order['total']) ?>.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('orders.php') ?>">Back to orders</a>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                <h2>Refund details</h2>
                <div class="field">
                    <label>Reason</label>
                    <select name="reason">
                        <?php foreach ($reasons as $reason): ?>
                            <option value="<?= e($reason) ?>"><?= e(ucwords($reason)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Details</label>
                    <textarea name="details" placeholder="Describe the issue clearly" required></textarea>
                </div>
                <button class="btn btn-primary" type="submit">Submit refund request</button>
            </form>

            <div class="card card-body">
                <h2>Refund history</h2>
                <div class="admin-mini-list">
                    <?php foreach ($refunds as $refund): ?>
                        <div>
                            <strong><?= e(ucwords($refund['reason'])) ?> - <?= e($refund['status']) ?></strong>
                            <span><?= e($refund['details']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$refunds): ?>
                        <p class="help-text">No refund requests for this order yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
