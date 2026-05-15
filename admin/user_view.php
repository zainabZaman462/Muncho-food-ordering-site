<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$userId = (int) ($_GET['id'] ?? $_POST['user_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) {
    set_flash('error', 'Customer not found.');
    redirect('admin/users.php');
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = normalized_email($_POST['email'] ?? '');
    $phone = clean_phone($_POST['phone'] ?? '');
    $status = $_POST['status'] === 'blocked' ? 'blocked' : 'active';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') {
        $errors[] = 'Name, valid email, and phone are required.';
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $stmt->execute([$email, $userId]);
    if ($stmt->fetch()) {
        $errors[] = 'This email is already used by another customer.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, status = ? WHERE id = ?');
        $stmt->execute([$name, $email, $phone, $status, $userId]);
        set_flash('success', 'Customer profile updated.');
        redirect('admin/user_view.php?id=' . $userId);
    }
}

$stmt = $pdo->prepare(
    'SELECT o.*, r.name AS restaurant_name
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.user_id = ?
     ORDER BY o.created_at DESC'
);
$stmt->execute([$userId]);
$orders = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC');
$stmt->execute([$userId]);
$addresses = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM support_messages WHERE user_id = ? ORDER BY created_at DESC LIMIT 8');
$stmt->execute([$userId]);
$complaints = $stmt->fetchAll();

$summary = [
    'orders' => count($orders),
    'spent' => array_reduce($orders, static fn($sum, $order) => $sum + ($order['order_status'] !== 'Rejected' ? (float) $order['total'] : 0), 0),
    'addresses' => count($addresses),
    'complaints' => count($complaints),
];

$page_title = 'Customer Details';
require_once __DIR__ . '/../includes/header.php';
$active = 'users.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Customer Profile</span>
                <h1><?= e($user['name']) ?></h1>
                <p>View profile, saved addresses, order history, and support complaints.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/users.php') ?>">Back to users</a>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Orders</span><strong><?= (int) $summary['orders'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Total spent</span><strong><?= format_money($summary['spent']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Addresses</span><strong><?= (int) $summary['addresses'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Support messages</span><strong><?= (int) $summary['complaints'] ?></strong></div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin: 18px 0;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2 admin-lower-grid">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                <h2>Edit customer</h2>
                <div class="field">
                    <label>Name</label>
                    <input name="name" value="<?= e($user['name']) ?>" required>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input type="email" name="email" value="<?= e($user['email']) ?>" required>
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input name="phone" value="<?= e($user['phone']) ?>" required>
                </div>
                <div class="field">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= $user['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="blocked" <?= $user['status'] === 'blocked' ? 'selected' : '' ?>>Suspended</option>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit">Save customer</button>
            </form>

            <div class="card card-body">
                <h2>Saved addresses</h2>
                <div class="admin-mini-list">
                    <?php foreach ($addresses as $address): ?>
                        <div>
                            <strong><?= e($address['label']) ?> <?= $address['is_default'] ? '(Default)' : '' ?></strong>
                            <span><?= e($address['full_name']) ?>, <?= e($address['phone']) ?> - <?= e($address['address_line']) ?>, <?= e($address['area']) ?>, <?= e($address['city']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$addresses): ?>
                        <p class="help-text">No saved addresses.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Order history</h2>
                <p>All orders placed by this customer.</p>
            </div>
        </div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Restaurant</th><th>Total</th><th>Payment</th><th>Status</th><th>Details</th></tr></thead>
                <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td><?= e($order['order_number']) ?><br><span class="help-text"><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span></td>
                        <td><?= e($order['restaurant_name']) ?></td>
                        <td><?= format_money($order['total']) ?></td>
                        <td><span class="badge badge-<?= status_class($order['payment_status']) ?>"><?= e($order['payment_status']) ?></span></td>
                        <td><span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span></td>
                        <td><a class="btn btn-ghost btn-small" href="<?= url('admin/order_view.php?id=' . $order['id']) ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$orders): ?>
                    <tr><td colspan="6">No orders yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Customer complaints</h2>
                <p>Recent support chat messages linked to this customer.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/support.php?user_id=' . $user['id']) ?>">Open support thread</a>
        </div>
        <div class="admin-mini-list card card-body">
            <?php foreach ($complaints as $message): ?>
                <div>
                    <strong><?= e(ucfirst($message['sender_type'])) ?> - <?= e(date('d M, h:i A', strtotime($message['created_at']))) ?></strong>
                    <span><?= e($message['message']) ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$complaints): ?>
                <p class="help-text">No support messages yet.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
