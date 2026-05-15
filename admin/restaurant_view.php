<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$restaurantId = (int) ($_GET['id'] ?? $_POST['restaurant_id'] ?? 0);
$allowedStatuses = ['pending', 'approved', 'rejected', 'suspended'];

$stmt = $pdo->prepare('SELECT * FROM restaurants WHERE id = ? LIMIT 1');
$stmt->execute([$restaurantId]);
$restaurant = $stmt->fetch();
if (!$restaurant) {
    set_flash('error', 'Restaurant not found.');
    redirect('admin/restaurants.php');
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'status') {
        $status = $_POST['status'] ?? 'pending';
        if (in_array($status, $allowedStatuses, true)) {
            $stmt = $pdo->prepare('UPDATE restaurants SET status = ? WHERE id = ?');
            $stmt->execute([$status, $restaurantId]);
            create_notification($pdo, 'seller', $restaurantId, 'Restaurant status updated', 'Your restaurant status is now ' . ucfirst($status) . '.', 'seller/dashboard.php');
            set_flash('success', 'Restaurant status updated.');
            redirect('admin/restaurant_view.php?id=' . $restaurantId);
        }
    }

    $ownerName = trim($_POST['owner_name'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $email = normalized_email($_POST['email'] ?? '');
    $phone = clean_phone($_POST['phone'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $cuisine = trim($_POST['cuisine'] ?? '');
    $openingHours = trim($_POST['opening_hours'] ?? '');
    $deliveryFee = max(0, (float) ($_POST['delivery_fee'] ?? 0));
    $minOrder = max(0, (float) ($_POST['min_order'] ?? 0));
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? $restaurant['status'];

    if ($ownerName === '' || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $location === '' || $cuisine === '') {
        $errors[] = 'Owner, restaurant name, valid email, phone, location, and cuisine are required.';
    }
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = 'Invalid restaurant status.';
    }
    $stmt = $pdo->prepare('SELECT id FROM restaurants WHERE email = ? AND id <> ? LIMIT 1');
    $stmt->execute([$email, $restaurantId]);
    if ($stmt->fetch()) {
        $errors[] = 'This email is already used by another restaurant.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'UPDATE restaurants
             SET owner_name = ?, name = ?, email = ?, phone = ?, location = ?, cuisine = ?, opening_hours = ?,
                 delivery_fee = ?, min_order = ?, description = ?, status = ?
             WHERE id = ?'
        );
        $stmt->execute([$ownerName, $name, $email, $phone, $location, $cuisine, $openingHours, $deliveryFee, $minOrder, $description, $status, $restaurantId]);
        set_flash('success', 'Restaurant details updated.');
        redirect('admin/restaurant_view.php?id=' . $restaurantId);
    }
}

$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS orders_count,
            COALESCE(SUM(CASE WHEN order_status <> 'Rejected' THEN total ELSE 0 END), 0) AS revenue,
            COALESCE(AVG(CASE WHEN order_status <> 'Rejected' THEN total END), 0) AS average_order,
            SUM(order_status = 'Delivered') AS delivered_count
     FROM orders
     WHERE restaurant_id = ?"
);
$stmt->execute([$restaurantId]);
$performance = $stmt->fetch();

$stmt = $pdo->prepare('SELECT * FROM menu_items WHERE restaurant_id = ? ORDER BY category, name');
$stmt->execute([$restaurantId]);
$items = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT rv.*, u.name AS customer_name
     FROM reviews rv
     JOIN users u ON u.id = rv.user_id
     WHERE rv.restaurant_id = ?
     ORDER BY rv.created_at DESC
     LIMIT 8'
);
$stmt->execute([$restaurantId]);
$reviews = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT o.*, u.name AS customer_name
     FROM orders o
     JOIN users u ON u.id = o.user_id
     WHERE o.restaurant_id = ?
     ORDER BY o.created_at DESC
     LIMIT 8'
);
$stmt->execute([$restaurantId]);
$orders = $stmt->fetchAll();

$page_title = 'Restaurant Details';
require_once __DIR__ . '/../includes/header.php';
$active = 'restaurants.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Restaurant Control</span>
                <h1><?= e($restaurant['name']) ?></h1>
                <p>Approve, suspend, edit, and monitor restaurant performance.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/restaurants.php') ?>">Back to restaurants</a>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Earnings</span><strong><?= format_money($performance['revenue']) ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Orders</span><strong><?= (int) $performance['orders_count'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Delivered</span><strong><?= (int) $performance['delivered_count'] ?></strong></div>
            <div class="card stat-card admin-stat-card"><span>Avg order</span><strong><?= format_money($performance['average_order']) ?></strong></div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin: 18px 0;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2 admin-lower-grid">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant['id'] ?>">
                <input type="hidden" name="action" value="save">
                <h2>Edit restaurant</h2>
                <div class="form-grid two">
                    <div class="field"><label>Owner</label><input name="owner_name" value="<?= e($restaurant['owner_name']) ?>" required></div>
                    <div class="field"><label>Restaurant name</label><input name="name" value="<?= e($restaurant['name']) ?>" required></div>
                    <div class="field"><label>Email</label><input type="email" name="email" value="<?= e($restaurant['email']) ?>" required></div>
                    <div class="field"><label>Phone</label><input name="phone" value="<?= e($restaurant['phone']) ?>" required></div>
                    <div class="field"><label>Location</label><input name="location" value="<?= e($restaurant['location']) ?>" required></div>
                    <div class="field"><label>Cuisine</label><input name="cuisine" value="<?= e($restaurant['cuisine']) ?>" required></div>
                    <div class="field"><label>Opening hours</label><input name="opening_hours" value="<?= e($restaurant['opening_hours']) ?>"></div>
                    <div class="field"><label>Status</label><select name="status"><?php foreach ($allowedStatuses as $status): ?><option value="<?= e($status) ?>" <?= $restaurant['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></div>
                    <div class="field"><label>Delivery fee</label><input type="number" step="1" min="0" name="delivery_fee" value="<?= e($restaurant['delivery_fee']) ?>"></div>
                    <div class="field"><label>Minimum order</label><input type="number" step="1" min="0" name="min_order" value="<?= e($restaurant['min_order']) ?>"></div>
                </div>
                <div class="field"><label>Description</label><textarea name="description"><?= e($restaurant['description']) ?></textarea></div>
                <button class="btn btn-primary" type="submit">Save restaurant</button>
            </form>

            <div class="card card-body">
                <h2>Verification checklist</h2>
                <div class="admin-checklist">
                    <span class="badge badge-success">Owner profile received</span>
                    <span class="badge badge-success">Menu data available</span>
                    <span class="badge <?= $restaurant['status'] === 'approved' ? 'badge-success' : 'badge-warning' ?>">Admin approval</span>
                    <span class="badge badge-info">Documents ready for review</span>
                </div>
                <p class="help-text">Document verification is shown as a future-ready admin workflow. Real file uploads can be connected later.</p>
                <form class="actions" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant['id'] ?>">
                    <input type="hidden" name="action" value="status">
                    <select name="status">
                        <?php foreach ($allowedStatuses as $status): ?>
                            <option value="<?= e($status) ?>" <?= $restaurant['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-small" type="submit">Update status</button>
                </form>
            </div>
        </div>

        <div class="section-header admin-section-header"><div><h2>Menu items</h2><p><?= count($items) ?> items listed by this restaurant.</p></div><a class="btn btn-ghost" href="<?= url('admin/menu.php?restaurant_id=' . $restaurant['id']) ?>">Moderate menu</a></div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Item</th><th>Category</th><th>Price</th><th>Availability</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr><td><?= e($item['name']) ?></td><td><?= e($item['category']) ?></td><td><?= format_money($item['price']) ?></td><td><span class="badge badge-<?= $item['is_available'] ? 'success' : 'danger' ?>"><?= $item['is_available'] ? 'Available' : 'Unavailable' ?></span></td></tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="4">No menu items yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <div class="card card-body">
                <h2>Recent orders</h2>
                <div class="admin-mini-list">
                    <?php foreach ($orders as $order): ?>
                        <a href="<?= url('admin/order_view.php?id=' . $order['id']) ?>"><strong><?= e($order['order_number']) ?> - <?= format_money($order['total']) ?></strong><span><?= e($order['customer_name']) ?> - <?= e($order['order_status']) ?></span></a>
                    <?php endforeach; ?>
                    <?php if (!$orders): ?><p class="help-text">No orders yet.</p><?php endif; ?>
                </div>
            </div>
            <div class="card card-body">
                <h2>Reviews</h2>
                <div class="admin-mini-list">
                    <?php foreach ($reviews as $review): ?>
                        <div><strong><?= e($review['customer_name']) ?> - <?= (int) $review['rating'] ?>/5</strong><span><?= e($review['comment']) ?></span></div>
                    <?php endforeach; ?>
                    <?php if (!$reviews): ?><p class="help-text">No reviews yet.</p><?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
