<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$restaurantId = (int) $restaurant['id'];
$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $discountId = (int) ($_POST['discount_id'] ?? 0);

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM discounts WHERE id = ? AND restaurant_id = ?');
        $stmt->execute([$discountId, $restaurantId]);
        set_flash('success', 'Promotion deleted.');
        redirect('seller/promotions.php');
    }

    if ($action === 'toggle') {
        $stmt = $pdo->prepare('UPDATE discounts SET is_active = IF(is_active = 1, 0, 1) WHERE id = ? AND restaurant_id = ?');
        $stmt->execute([$discountId, $restaurantId]);
        set_flash('success', 'Promotion status updated.');
        redirect('seller/promotions.php');
    }

    if ($action === 'save') {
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
        if ($discountType === 'percentage' && $discountValue > 100) {
            $errors[] = 'Percentage discount cannot exceed 100.';
        }
        if ($startDate && $endDate && $startDate > $endDate) {
            $errors[] = 'End date must be after start date.';
        }

        $stmt = $pdo->prepare('SELECT id FROM discounts WHERE code = ? AND id <> ? LIMIT 1');
        $stmt->execute([$code, $discountId]);
        if ($stmt->fetch()) {
            $errors[] = 'This promo code already exists.';
        }

        if (!$errors) {
            if ($discountId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE discounts SET code = ?, description = ?, discount_type = ?, discount_value = ?, min_order = ?, start_date = ?, end_date = ?, is_active = ?
                     WHERE id = ? AND restaurant_id = ?'
                );
                $stmt->execute([$code, $description, $discountType, $discountValue, $minOrder, $startDate, $endDate, $isActive, $discountId, $restaurantId]);
                set_flash('success', 'Promotion updated.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO discounts (restaurant_id, code, description, discount_type, discount_value, min_order, start_date, end_date, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$restaurantId, $code, $description, $discountType, $discountValue, $minOrder, $startDate, $endDate, $isActive]);
                set_flash('success', 'Promotion created.');
            }
            redirect('seller/promotions.php');
        }
    }
}

if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM discounts WHERE id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$editId, $restaurantId]);
    $editing = $stmt->fetch();
}

$stmt = $pdo->prepare(
    'SELECT d.*, COUNT(o.id) AS usage_count, COALESCE(SUM(o.discount_amount), 0) AS discount_given
     FROM discounts d
     LEFT JOIN orders o ON o.discount_id = d.id
     WHERE d.restaurant_id = ?
     GROUP BY d.id
     ORDER BY d.created_at DESC'
);
$stmt->execute([$restaurantId]);
$promotions = $stmt->fetchAll();

$page_title = 'Promotions Management';
require_once __DIR__ . '/../includes/header.php';
$active = 'promotions.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Growth</span>
                <h1>Promotions management</h1>
                <p>Create promo codes, time-based discounts, flat discounts, percentage offers, and featured deal descriptions.</p>
            </div>
        </div>

        <?php if ($errors): ?><div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>

        <form class="card card-body form-grid" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="discount_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
            <h2><?= $editing ? 'Edit promotion' : 'Create promotion' ?></h2>
            <div class="form-grid two">
                <div class="field"><label>Promo code</label><input name="code" value="<?= e($editing['code'] ?? '') ?>" placeholder="SPICE20" required></div>
                <div class="field"><label>Type</label><select name="discount_type"><option value="percentage" <?= ($editing['discount_type'] ?? '') === 'percentage' ? 'selected' : '' ?>>Percentage</option><option value="fixed" <?= ($editing['discount_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Flat amount</option></select></div>
                <div class="field"><label>Value</label><input type="number" step="1" min="1" name="discount_value" value="<?= e($editing['discount_value'] ?? '') ?>" required></div>
                <div class="field"><label>Minimum order</label><input type="number" step="1" min="0" name="min_order" value="<?= e($editing['min_order'] ?? '0') ?>"></div>
                <div class="field"><label>Start date</label><input type="date" name="start_date" value="<?= e($editing['start_date'] ?? '') ?>"></div>
                <div class="field"><label>End date</label><input type="date" name="end_date" value="<?= e($editing['end_date'] ?? '') ?>"></div>
            </div>
            <div class="field"><label>Description / deal text</label><textarea name="description" placeholder="Buy 1 Get 1 style deal, lunch discount, featured combo..."><?= e($editing['description'] ?? '') ?></textarea></div>
            <label class="meta-row"><input type="checkbox" name="is_active" <?= !isset($editing['is_active']) || $editing['is_active'] ? 'checked' : '' ?>> Active promotion</label>
            <div class="actions"><button class="btn btn-primary" type="submit"><?= $editing ? 'Update promotion' : 'Create promotion' ?></button><?php if ($editing): ?><a class="btn btn-ghost" href="<?= url('seller/promotions.php') ?>">Cancel</a><?php endif; ?></div>
        </form>

        <div class="section-header admin-section-header"><div><h2>Your promotions</h2><p><?= count($promotions) ?> offers created.</p></div></div>
        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Code</th><th>Type</th><th>Value</th><th>Minimum</th><th>Dates</th><th>Usage</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($promotions as $promo): ?>
                    <tr>
                        <td><strong><?= e($promo['code']) ?></strong><br><span class="help-text"><?= e($promo['description']) ?></span></td>
                        <td><?= e($promo['discount_type']) ?></td>
                        <td><?= e($promo['discount_value']) ?></td>
                        <td><?= format_money($promo['min_order']) ?></td>
                        <td><?= e($promo['start_date'] ?: 'Any') ?> to <?= e($promo['end_date'] ?: 'Any') ?></td>
                        <td><?= (int) $promo['usage_count'] ?><br><span class="help-text"><?= format_money($promo['discount_given']) ?> saved</span></td>
                        <td><span class="badge badge-<?= $promo['is_active'] ? 'success' : 'danger' ?>"><?= $promo['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td><div class="actions"><a class="btn btn-ghost btn-small" href="<?= url('seller/promotions.php?edit=' . $promo['id']) ?>">Edit</a><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="discount_id" value="<?= (int) $promo['id'] ?>"><button class="btn btn-ghost btn-small" type="submit"><?= $promo['is_active'] ? 'Deactivate' : 'Activate' ?></button></form><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="discount_id" value="<?= (int) $promo['id'] ?>"><button class="btn btn-danger btn-small" type="submit" data-confirm="Delete this promotion?">Delete</button></form></div></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$promotions): ?><tr><td colspan="8">No promotions yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
