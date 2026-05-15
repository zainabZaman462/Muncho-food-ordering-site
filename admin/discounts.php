<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $discountId = (int) ($_POST['discount_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM discounts WHERE id = ?');
        $stmt->execute([$discountId]);
        set_flash('success', 'Discount deleted.');
        redirect('admin/discounts.php');
    }

    if ($action === 'toggle') {
        $discountId = (int) ($_POST['discount_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE discounts SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$discountId]);
        set_flash('success', 'Discount status updated.');
        redirect('admin/discounts.php');
    }

    if ($action === 'save') {
        $discountId = (int) ($_POST['discount_id'] ?? 0);
        $restaurantId = (int) ($_POST['restaurant_id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $description = trim($_POST['description'] ?? '');
        $discountType = $_POST['discount_type'] === 'fixed' ? 'fixed' : 'percentage';
        $discountValue = (float) ($_POST['discount_value'] ?? 0);
        $minOrder = (float) ($_POST['min_order'] ?? 0);
        $startDate = trim($_POST['start_date'] ?? '') ?: null;
        $endDate = trim($_POST['end_date'] ?? '') ?: null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($code === '' || $description === '' || $discountValue <= 0) {
            $errors[] = 'Code, description, and discount value are required.';
        }
        if ($code !== '' && !preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
            $errors[] = 'Code can use letters, numbers, underscore, or hyphen only.';
        }
        if ($discountType === 'percentage' && $discountValue > 100) {
            $errors[] = 'Percentage discount cannot be more than 100.';
        }
        if ($startDate && $endDate && $startDate > $endDate) {
            $errors[] = 'End date must be after the start date.';
        }

        $stmt = $pdo->prepare('SELECT id FROM discounts WHERE code = ? AND id <> ? LIMIT 1');
        $stmt->execute([$code, $discountId]);
        if ($stmt->fetch()) {
            $errors[] = 'This discount code already exists.';
        }

        if (!$errors) {
            if ($discountId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE discounts
                     SET restaurant_id = ?, code = ?, description = ?, discount_type = ?, discount_value = ?,
                         min_order = ?, start_date = ?, end_date = ?, is_active = ?
                     WHERE id = ?'
                );
                $stmt->execute([$restaurantId ?: null, $code, $description, $discountType, $discountValue, $minOrder, $startDate, $endDate, $isActive, $discountId]);
                set_flash('success', 'Discount updated.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO discounts
                     (restaurant_id, code, description, discount_type, discount_value, min_order, start_date, end_date, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$restaurantId ?: null, $code, $description, $discountType, $discountValue, $minOrder, $startDate, $endDate, $isActive]);
                set_flash('success', 'Discount created.');
            }
            redirect('admin/discounts.php');
        }
    }
}

if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM discounts WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch();
}

$restaurants = $pdo->query("SELECT id, name FROM restaurants WHERE status = 'approved' ORDER BY name")->fetchAll();
$discounts = $pdo->query(
    'SELECT d.*, r.name AS restaurant_name,
            COUNT(o.id) AS usage_count,
            COALESCE(SUM(o.discount_amount), 0) AS total_discount
     FROM discounts d
     LEFT JOIN restaurants r ON r.id = d.restaurant_id
     LEFT JOIN orders o ON o.discount_id = d.id
     GROUP BY d.id
     ORDER BY d.created_at DESC'
)->fetchAll();

$page_title = 'Discounts and Offers';
require_once __DIR__ . '/../includes/header.php';
$active = 'discounts.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Offers</span>
                <h1>Manage discounts</h1>
                <p>Create platform-wide or restaurant-specific discount codes.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form class="card card-body form-grid" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="discount_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
            <h2><?= $editing ? 'Edit discount' : 'Add discount' ?></h2>
            <div class="form-grid two">
                <div class="field">
                    <label>Restaurant</label>
                    <select name="restaurant_id">
                        <option value="0">All restaurants</option>
                        <?php foreach ($restaurants as $restaurant): ?>
                            <option value="<?= (int) $restaurant['id'] ?>" <?= (int) ($editing['restaurant_id'] ?? 0) === (int) $restaurant['id'] ? 'selected' : '' ?>>
                                <?= e($restaurant['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Code</label>
                    <input name="code" value="<?= e($editing['code'] ?? '') ?>" placeholder="MUNCHO10" required>
                </div>
                <div class="field">
                    <label>Type</label>
                    <select name="discount_type">
                        <option value="percentage" <?= ($editing['discount_type'] ?? '') === 'percentage' ? 'selected' : '' ?>>Percentage</option>
                        <option value="fixed" <?= ($editing['discount_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed amount</option>
                    </select>
                </div>
                <div class="field">
                    <label>Value</label>
                    <input type="number" step="1" min="1" name="discount_value" value="<?= e($editing['discount_value'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label>Minimum order</label>
                    <input type="number" step="1" min="0" name="min_order" value="<?= e($editing['min_order'] ?? '0') ?>">
                </div>
                <div class="field">
                    <label>Start date</label>
                    <input type="date" name="start_date" value="<?= e($editing['start_date'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>End date</label>
                    <input type="date" name="end_date" value="<?= e($editing['end_date'] ?? '') ?>">
                </div>
            </div>
            <div class="field">
                <label>Description</label>
                <textarea name="description"><?= e($editing['description'] ?? '') ?></textarea>
            </div>
            <label class="meta-row">
                <input type="checkbox" name="is_active" <?= !isset($editing['is_active']) || $editing['is_active'] ? 'checked' : '' ?>>
                Active offer
            </label>
            <div class="actions">
                <button class="btn btn-primary" type="submit"><?= $editing ? 'Update discount' : 'Create discount' ?></button>
                <?php if ($editing): ?>
                    <a class="btn btn-ghost" href="<?= url('admin/discounts.php') ?>">Cancel edit</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="section-header" style="margin-top: 28px;">
            <div>
                <h2>Active and inactive offers</h2>
                <p><?= count($discounts) ?> discount codes available.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Code</th>
                    <th>Restaurant</th>
                    <th>Type</th>
                    <th>Value</th>
                    <th>Minimum</th>
                    <th>Usage</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($discounts as $discount): ?>
                    <tr>
                        <td><strong><?= e($discount['code']) ?></strong><br><span class="help-text"><?= e($discount['description']) ?></span></td>
                        <td><?= e($discount['restaurant_name'] ?: 'All restaurants') ?></td>
                        <td><?= e($discount['discount_type']) ?></td>
                        <td><?= e($discount['discount_value']) ?></td>
                        <td><?= format_money($discount['min_order']) ?></td>
                        <td><?= (int) $discount['usage_count'] ?><br><span class="help-text"><?= format_money($discount['total_discount']) ?> saved</span></td>
                        <td><span class="badge badge-<?= $discount['is_active'] ? 'success' : 'danger' ?>"><?= $discount['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td>
                            <div class="actions">
                                <a class="btn btn-ghost btn-small" href="<?= url('admin/discounts.php?edit=' . $discount['id']) ?>">Edit</a>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="discount_id" value="<?= (int) $discount['id'] ?>">
                                    <button class="btn btn-ghost btn-small" type="submit"><?= $discount['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="discount_id" value="<?= (int) $discount['id'] ?>">
                                    <button class="btn btn-danger btn-small" type="submit" data-confirm="Delete this discount?">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$discounts): ?>
                    <tr><td colspan="8">No discounts yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
