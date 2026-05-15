<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$restaurantId = (int) $restaurant['id'];

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS restaurant_operations (
        restaurant_id INT PRIMARY KEY,
        logo_url VARCHAR(500) NULL,
        banner_url VARCHAR(500) NULL,
        delivery_areas TEXT NULL,
        address_details VARCHAR(255) NULL,
        is_paused TINYINT(1) NOT NULL DEFAULT 0,
        holiday_note VARCHAR(255) NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_restaurant_operations_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
    ) ENGINE=InnoDB"
);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'restaurant_status') {
        $isPaused = isset($_POST['is_paused']) ? 1 : 0;
        $holidayNote = trim($_POST['holiday_note'] ?? '');
        $stmt = $pdo->prepare(
            'INSERT INTO restaurant_operations (restaurant_id, is_paused, holiday_note)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE is_paused = VALUES(is_paused), holiday_note = VALUES(holiday_note)'
        );
        $stmt->execute([$restaurantId, $isPaused, $holidayNote]);
        set_flash('success', 'Restaurant availability updated.');
    }

    if ($action === 'item_status') {
        foreach ($_POST['available'] ?? [] as $itemId => $value) {
            $itemId = (int) $itemId;
            $isAvailable = (int) $value ? 1 : 0;
            $stmt = $pdo->prepare('UPDATE menu_items SET is_available = ? WHERE id = ? AND restaurant_id = ?');
            $stmt->execute([$isAvailable, $itemId, $restaurantId]);
        }
        set_flash('success', 'Daily item availability updated.');
    }

    redirect('seller/availability.php');
}

$stmt = $pdo->prepare('SELECT * FROM restaurant_operations WHERE restaurant_id = ? LIMIT 1');
$stmt->execute([$restaurantId]);
$operations = $stmt->fetch() ?: ['is_paused' => 0, 'holiday_note' => ''];

$stmt = $pdo->prepare('SELECT * FROM menu_items WHERE restaurant_id = ? ORDER BY category, name');
$stmt->execute([$restaurantId]);
$items = $stmt->fetchAll();

$page_title = 'Availability Management';
require_once __DIR__ . '/../includes/header.php';
$active = 'availability.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Inventory</span>
                <h1>Availability management</h1>
                <p>Pause your restaurant temporarily, set holiday notes, and mark items in or out of stock.</p>
            </div>
        </div>

        <div class="seller-availability-grid">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="restaurant_status">
                <h2>Restaurant status</h2>
                <label class="meta-row">
                    <input type="checkbox" name="is_paused" <?= $operations['is_paused'] ? 'checked' : '' ?>>
                    Pause restaurant temporarily
                </label>
                <div class="field">
                    <label>Holiday / closure note</label>
                    <textarea name="holiday_note" placeholder="Closed for Eid holidays, reopening Monday..."><?= e($operations['holiday_note']) ?></textarea>
                </div>
                <button class="btn btn-primary" type="submit">Save availability</button>
                <p class="help-text">This keeps the seller portal future-ready. Menu item availability still controls what customers can order.</p>
            </form>

            <form class="card card-body" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="item_status">
                <div class="section-header">
                    <div>
                        <h2>Daily item availability</h2>
                        <p><?= count($items) ?> menu items.</p>
                    </div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Item</th><th>Category</th><th>Price</th><th>Available today</th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= e($item['name']) ?></td>
                                <td><?= e($item['category']) ?></td>
                                <td><?= format_money($item['price']) ?></td>
                                <td>
                                    <select name="available[<?= (int) $item['id'] ?>]">
                                        <option value="1" <?= $item['is_available'] ? 'selected' : '' ?>>Available</option>
                                        <option value="0" <?= !$item['is_available'] ? 'selected' : '' ?>>Out of stock</option>
                                    </select>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$items): ?>
                            <tr><td colspan="4">No menu items yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="actions" style="margin-top: 16px;">
                    <button class="btn btn-primary" type="submit">Save item status</button>
                    <a class="btn btn-ghost" href="<?= url('seller/menu.php') ?>">Manage menu</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
