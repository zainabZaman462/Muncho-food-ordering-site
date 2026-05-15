<?php
require_once __DIR__ . '/../includes/init.php';

$rider = require_rider($pdo);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'availability') {
        $next = ($_POST['availability_status'] ?? 'Offline') === 'Online' ? 'Online' : 'Offline';
        $lat = trim($_POST['current_lat'] ?? '');
        $long = trim($_POST['current_long'] ?? '');
        $stmt = $pdo->prepare('UPDATE delivery_riders SET availability_status = ?, current_lat = ?, current_long = ? WHERE id = ?');
        $stmt->execute([
            $next,
            $lat !== '' ? (float) $lat : null,
            $long !== '' ? (float) $long : null,
            $rider['id'],
        ]);
        set_flash('success', 'Availability updated to ' . $next . '.');
        redirect('delivery/dashboard.php');
    }
}

$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_deliveries,
        SUM(da.status = 'Delivered') AS completed_deliveries,
        SUM(da.status IN ('Pending','Accepted','Picked Up','On The Way')) AS pending_deliveries,
        SUM(da.status IN ('Accepted','Picked Up','On The Way')) AS active_deliveries
     FROM delivery_assignments da
     WHERE da.rider_id = ?"
);
$stmt->execute([$rider['id']]);
$stats = $stmt->fetch();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM delivery_earnings WHERE rider_id = ?');
$stmt->execute([$rider['id']]);
$totalEarnings = (float) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT da.*, o.order_number, o.total, o.delivery_address, r.name AS restaurant_name, r.location AS restaurant_location
     FROM delivery_assignments da
     JOIN orders o ON o.id = da.order_id
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE da.rider_id = ?
     ORDER BY da.assigned_at DESC
     LIMIT 5"
);
$stmt->execute([$rider['id']]);
$recentAssignments = $stmt->fetchAll();

$page_title = 'Rider Dashboard';
require_once __DIR__ . '/../includes/header.php';
$active = 'dashboard.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Delivery Control</span>
                <h1>Welcome, <?= e($rider['full_name']) ?></h1>
                <p>Manage assigned orders, route progress, delivery proof, and rider earnings.</p>
            </div>
            <form class="actions" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="availability">
                <input type="hidden" name="availability_status" value="<?= ($rider['availability_status'] ?? 'Offline') === 'Online' ? 'Offline' : 'Online' ?>">
                <input type="hidden" name="current_lat" value="<?= e($rider['current_lat'] ?? '31.5204') ?>">
                <input type="hidden" name="current_long" value="<?= e($rider['current_long'] ?? '74.3587') ?>">
                <button class="btn <?= ($rider['availability_status'] ?? 'Offline') === 'Online' ? 'btn-ghost' : 'btn-primary' ?>" type="submit">
                    Go <?= ($rider['availability_status'] ?? 'Offline') === 'Online' ? 'Offline' : 'Online' ?>
                </button>
            </form>
        </div>

        <div class="admin-stat-grid compact">
            <div class="card stat-card admin-stat-card"><span>Total deliveries</span><strong><?= (int) $stats['total_deliveries'] ?></strong><small>Assigned lifetime</small></div>
            <div class="card stat-card admin-stat-card"><span>Completed</span><strong><?= (int) $stats['completed_deliveries'] ?></strong><small>Delivered orders</small></div>
            <div class="card stat-card admin-stat-card"><span>Pending</span><strong><?= (int) $stats['pending_deliveries'] ?></strong><small>Need progress</small></div>
            <div class="card stat-card admin-stat-card"><span>Total earnings</span><strong><?= format_money($totalEarnings) ?></strong><small>Rs. 150 per delivery</small></div>
        </div>

        <div class="grid grid-2 admin-lower-grid">
            <article class="card card-body">
                <div class="admin-card-title">
                    <div>
                        <h2>Availability</h2>
                        <p>Admin assignment prioritizes riders in the same city and currently online.</p>
                    </div>
                    <span class="badge badge-<?= ($rider['availability_status'] ?? 'Offline') === 'Online' ? 'success' : 'neutral' ?>"><?= e($rider['availability_status']) ?></span>
                </div>
                <div class="admin-detail-list">
                    <span><strong>City</strong><?= e($rider['city']) ?></span>
                    <span><strong>Vehicle</strong><?= e($rider['vehicle_type']) ?> - <?= e($rider['vehicle_number']) ?></span>
                    <span><strong>Active deliveries</strong><?= (int) $stats['active_deliveries'] ?></span>
                </div>
            </article>

            <article class="card card-body">
                <div class="admin-card-title">
                    <div>
                        <h2>Recent assignments</h2>
                        <p>Newest delivery jobs assigned to your account.</p>
                    </div>
                    <a class="btn btn-ghost btn-small" href="<?= url('delivery/orders.php') ?>">View all</a>
                </div>
                <div class="admin-mini-list">
                    <?php foreach ($recentAssignments as $assignment): ?>
                        <a href="<?= url('delivery/order_details.php?id=' . $assignment['id']) ?>">
                            <strong><?= e($assignment['order_number']) ?> - <?= e($assignment['status']) ?></strong>
                            <span><?= e($assignment['restaurant_name']) ?> to <?= e($assignment['delivery_address']) ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$recentAssignments): ?>
                        <p class="help-text">No assignments yet. Keep your rider profile online when available.</p>
                    <?php endif; ?>
                </div>
            </article>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
