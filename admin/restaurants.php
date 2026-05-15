<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$allowedStatuses = ['pending', 'approved', 'rejected', 'suspended'];

if (is_post()) {
    verify_csrf();
    $restaurantId = (int) ($_POST['restaurant_id'] ?? 0);
    $status = $_POST['status'] ?? 'pending';
    if (in_array($status, $allowedStatuses, true)) {
        $stmt = $pdo->prepare('UPDATE restaurants SET status = ? WHERE id = ? LIMIT 1');
        $stmt->execute([$status, $restaurantId]);
        $mailStmt = $pdo->prepare('SELECT email, name FROM restaurants WHERE id = ? LIMIT 1');
        $mailStmt->execute([$restaurantId]);
        $restaurantMail = $mailStmt->fetch();
        create_notification(
            $pdo,
            'seller',
            $restaurantId,
            'Restaurant ' . ucfirst($status),
            'Your restaurant registration/status is now ' . ucfirst($status) . '.',
            'seller/dashboard.php'
        );
        if ($restaurantMail && $status === 'approved') {
            send_muncho_email($pdo, $restaurantMail['email'], 'seller', $restaurantId, 'Restaurant approved', $restaurantMail['name'] . ' has been approved on Muncho. You can now manage orders and menus.');
        }
        set_flash('success', 'Restaurant status updated to ' . ucfirst($status) . '.');
    }
    redirect('admin/restaurants.php');
}

$statusFilter = trim($_GET['status'] ?? '');
$q = trim($_GET['q'] ?? '');
$whereParts = [];
$params = [];
if (in_array($statusFilter, $allowedStatuses, true)) {
    $whereParts[] = 'r.status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $whereParts[] = '(r.name LIKE ? OR r.owner_name LIKE ? OR r.email LIKE ? OR r.location LIKE ? OR r.cuisine LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term, $term, $term);
}
$where = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$stmt = $pdo->prepare(
    "SELECT r.*,
            COALESCE(mc.menu_count, 0) AS menu_count,
            rr.rating,
            COALESCE(os.orders_count, 0) AS orders_count,
            COALESCE(os.revenue, 0) AS revenue
     FROM restaurants r
     LEFT JOIN (
        SELECT restaurant_id, COUNT(*) AS menu_count
        FROM menu_items
        GROUP BY restaurant_id
     ) mc ON mc.restaurant_id = r.id
     LEFT JOIN (
        SELECT restaurant_id, ROUND(AVG(rating), 1) AS rating
        FROM reviews
        GROUP BY restaurant_id
     ) rr ON rr.restaurant_id = r.id
     LEFT JOIN (
        SELECT restaurant_id, COUNT(*) AS orders_count,
               SUM(CASE WHEN order_status <> 'Rejected' THEN total ELSE 0 END) AS revenue
        FROM orders
        GROUP BY restaurant_id
     ) os ON os.restaurant_id = r.id
     $where
     ORDER BY FIELD(r.status, 'pending', 'approved', 'suspended', 'rejected'), r.created_at DESC"
);
$stmt->execute($params);
$restaurants = $stmt->fetchAll();

$page_title = 'Manage Restaurants';
require_once __DIR__ . '/../includes/header.php';
$active = 'restaurants.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Restaurants</span>
                <h1>Approve restaurants</h1>
                <p>Approve or reject seller registrations before they can login.</p>
            </div>
        </div>

        <form class="filter-bar" method="get" style="margin: 0 0 22px;">
            <input name="q" value="<?= e($q) ?>" placeholder="Search restaurant, owner, cuisine, location">
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($allowedStatuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/restaurants.php') ?>">Reset</a>
        </form>

        <div class="grid grid-2">
            <?php foreach ($restaurants as $restaurant): ?>
                <article class="card restaurant-card">
                    <img class="card-image" src="<?= e(optimized_image($restaurant['image_url'], 620, 64)) ?>" alt="<?= e($restaurant['name']) ?>" width="620" height="388" loading="lazy" decoding="async">
                    <div class="card-body">
                        <div class="meta-row">
                            <span class="badge badge-<?= status_class($restaurant['status']) ?>"><?= e($restaurant['status']) ?></span>
                            <span class="badge"><?= (int) $restaurant['menu_count'] ?> menu items</span>
                            <span class="badge badge-info"><?= (int) $restaurant['orders_count'] ?> orders</span>
                            <span class="badge badge-success"><?= e($restaurant['rating'] ?: 'New') ?> rating</span>
                        </div>
                        <h2><?= e($restaurant['name']) ?></h2>
                        <p><?= e($restaurant['description']) ?></p>
                        <p><strong><?= format_money($restaurant['revenue']) ?></strong> earnings tracked by completed orders.</p>
                        <p class="help-text"><?= e($restaurant['owner_name']) ?> | <?= e($restaurant['email']) ?> | <?= e($restaurant['location']) ?></p>
                        <form class="actions" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant['id'] ?>">
                            <select name="status">
                                <?php foreach ($allowedStatuses as $status): ?>
                                    <option value="<?= e($status) ?>" <?= $restaurant['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-primary btn-small" type="submit">Save status</button>
                            <a class="btn btn-ghost btn-small" href="<?= url('admin/restaurant_view.php?id=' . $restaurant['id']) ?>">View details</a>
                        </form>
                        <?php if ($restaurant['status'] === 'pending'): ?>
                            <div class="actions" style="margin-top: 10px;">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant['id'] ?>">
                                    <input type="hidden" name="status" value="approved">
                                    <button class="btn btn-secondary btn-small" type="submit">Approve</button>
                                </form>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant['id'] ?>">
                                    <input type="hidden" name="status" value="rejected">
                                    <button class="btn btn-danger btn-small" type="submit">Reject</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (!$restaurants): ?>
                <div class="card empty-state">No restaurants found.</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
