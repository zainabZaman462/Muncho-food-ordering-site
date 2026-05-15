<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$statuses = ['pending', 'approved', 'blocked'];

if (is_post()) {
    verify_csrf();
    $riderId = (int) ($_POST['rider_id'] ?? 0);
    $status = in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'pending';
    $stmt = $pdo->prepare('UPDATE delivery_riders SET status = ? WHERE id = ?');
    $stmt->execute([$status, $riderId]);
    create_notification($pdo, 'rider', $riderId, 'Rider account updated', 'Your rider account status is now ' . $status . '.', 'delivery/dashboard.php');
    set_flash('success', 'Rider status updated.');
    redirect('admin/riders.php');
}

$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$where = [];
$params = [];
if (in_array($statusFilter, $statuses, true)) {
    $where[] = 'dr.status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(dr.full_name LIKE ? OR dr.email LIKE ? OR dr.phone LIKE ? OR dr.city LIKE ? OR dr.vehicle_number LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term, $term, $term);
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT dr.*,
            COUNT(da.id) AS assignments,
            SUM(da.status = 'Delivered') AS completed,
            COALESCE(SUM(de.amount), 0) AS earnings
     FROM delivery_riders dr
     LEFT JOIN delivery_assignments da ON da.rider_id = dr.id
     LEFT JOIN delivery_earnings de ON de.rider_id = dr.id
     $whereSql
     GROUP BY dr.id
     ORDER BY FIELD(dr.status, 'pending', 'approved', 'blocked'), dr.created_at DESC"
);
$stmt->execute($params);
$riders = $stmt->fetchAll();

$page_title = 'Rider Management';
require_once __DIR__ . '/../includes/header.php';
$active = 'riders.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Riders</span>
                <h1>Rider management</h1>
                <p>Review delivery partners, availability, completed deliveries, and earnings.</p>
            </div>
            <a class="btn btn-primary" href="<?= url('admin/delivery_assign.php') ?>">Assign deliveries</a>
        </div>

        <form class="filter-bar" method="get" style="margin-bottom: 22px;">
            <input name="q" value="<?= e($q) ?>" placeholder="Search rider, phone, city, vehicle">
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/riders.php') ?>">Reset</a>
        </form>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Rider</th><th>Vehicle</th><th>City</th><th>Availability</th><th>Deliveries</th><th>Earnings</th><th>Status</th><th>Update</th></tr></thead>
                <tbody>
                <?php foreach ($riders as $riderRow): ?>
                    <tr>
                        <td><strong><?= e($riderRow['full_name']) ?></strong><br><span class="help-text"><?= e($riderRow['email']) ?> - <?= e($riderRow['phone']) ?></span></td>
                        <td><?= e($riderRow['vehicle_type']) ?><br><span class="help-text"><?= e($riderRow['vehicle_number']) ?></span></td>
                        <td><?= e($riderRow['city']) ?></td>
                        <td><span class="badge badge-<?= $riderRow['availability_status'] === 'Online' ? 'success' : 'neutral' ?>"><?= e($riderRow['availability_status']) ?></span></td>
                        <td><?= (int) $riderRow['completed'] ?> / <?= (int) $riderRow['assignments'] ?></td>
                        <td><?= format_money($riderRow['earnings']) ?></td>
                        <td><span class="badge badge-<?= status_class($riderRow['status']) ?>"><?= e($riderRow['status']) ?></span></td>
                        <td>
                            <form class="actions" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="rider_id" value="<?= (int) $riderRow['id'] ?>">
                                <select name="status">
                                    <?php foreach ($statuses as $status): ?>
                                        <option value="<?= e($status) ?>" <?= $riderRow['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-ghost btn-small" type="submit">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$riders): ?>
                    <tr><td colspan="8">No riders found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
