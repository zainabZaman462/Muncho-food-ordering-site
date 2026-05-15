<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM menu_items WHERE id = ? AND restaurant_id = ?');
        $stmt->execute([$itemId, $restaurant['id']]);
        set_flash('success', 'Menu item deleted.');
        redirect('seller/menu.php');
    }

    if ($action === 'toggle') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE menu_items SET is_available = IF(is_available = 1, 0, 1) WHERE id = ? AND restaurant_id = ?');
        $stmt->execute([$itemId, $restaurant['id']]);
        set_flash('success', 'Food availability updated.');
        redirect('seller/menu.php');
    }

    if ($action === 'save') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $price = (float) ($_POST['price'] ?? 0);
        $imageUrl = trim($_POST['image_url'] ?? '');
        $isAvailable = isset($_POST['is_available']) ? 1 : 0;

        try {
            $uploadedImage = handle_uploaded_image('image_file', 'menu');
            if ($uploadedImage) {
                $imageUrl = $uploadedImage;
            }
        } catch (RuntimeException $exception) {
            $errors[] = $exception->getMessage();
        }

        if ($name === '' || $category === '' || $price <= 0) {
            $errors[] = 'Name, category, and a valid price are required.';
        }
        if ($imageUrl !== '' && !preg_match('/^https?:\/\//i', $imageUrl) && !str_starts_with($imageUrl, 'storage/uploads/')) {
            $errors[] = 'Use a valid image URL or upload an image file.';
        }

        if (!$errors) {
            if ($itemId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE menu_items
                     SET name = ?, description = ?, category = ?, price = ?, image_url = ?, is_available = ?
                     WHERE id = ? AND restaurant_id = ?'
                );
                $stmt->execute([$name, $description, $category, $price, $imageUrl, $isAvailable, $itemId, $restaurant['id']]);
                set_flash('success', 'Menu item updated.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$restaurant['id'], $name, $description, $category, $price, $imageUrl, $isAvailable]);
                set_flash('success', 'Menu item added.');
            }
            redirect('seller/menu.php');
        }
    }
}

if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM menu_items WHERE id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$editId, $restaurant['id']]);
    $editing = $stmt->fetch();
}

$stmt = $pdo->prepare('SELECT * FROM menu_items WHERE restaurant_id = ? ORDER BY category, name');
$stmt->execute([$restaurant['id']]);
$items = $stmt->fetchAll();

$page_title = 'Manage Menu';
require_once __DIR__ . '/../includes/header.php';
$active = 'menu.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Menu</span>
                <h1>Menu items</h1>
                <p>Add, edit, delete, price, and availability controls.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form class="card card-body form-grid" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="item_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
            <h2><?= $editing ? 'Edit menu item' : 'Add menu item' ?></h2>
            <div class="form-grid two">
                <div class="field">
                    <label>Name</label>
                    <input name="name" value="<?= e($editing['name'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label>Category</label>
                    <input name="category" value="<?= e($editing['category'] ?? '') ?>" placeholder="Burgers, Drinks" required>
                </div>
                <div class="field">
                    <label>Price</label>
                    <input type="number" step="1" min="1" name="price" value="<?= e($editing['price'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label>Image URL</label>
                    <input name="image_url" value="<?= e($editing['image_url'] ?? '') ?>">
                    <span class="help-text">Paste a URL or upload a local image below.</span>
                </div>
                <div class="field">
                    <label>Upload image</label>
                    <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif">
                </div>
            </div>
            <div class="field">
                <label>Description</label>
                <textarea name="description"><?= e($editing['description'] ?? '') ?></textarea>
            </div>
            <label class="meta-row">
                <input type="checkbox" name="is_available" <?= !isset($editing['is_available']) || $editing['is_available'] ? 'checked' : '' ?>>
                Available for ordering
            </label>
            <div class="actions">
                <button class="btn btn-primary" type="submit"><?= $editing ? 'Update item' : 'Add item' ?></button>
                <?php if ($editing): ?>
                    <a class="btn btn-ghost" href="<?= url('seller/menu.php') ?>">Cancel edit</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="section-header" style="margin-top: 28px;">
            <div>
                <h2>Current menu</h2>
                <p><?= count($items) ?> items listed.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Photo</th>
                    <th>Item</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><img class="table-thumb" src="<?= e(optimized_image($item['image_url'], 120, 58)) ?>" alt="<?= e($item['name']) ?>" loading="lazy" decoding="async"></td>
                        <td><?= e($item['name']) ?></td>
                        <td><?= e($item['category']) ?></td>
                        <td><?= format_money($item['price']) ?></td>
                        <td><span class="badge badge-<?= $item['is_available'] ? 'success' : 'danger' ?>"><?= $item['is_available'] ? 'Available' : 'Unavailable' ?></span></td>
                        <td>
                            <div class="actions">
                                <a class="btn btn-ghost btn-small" href="<?= url('seller/menu.php?edit=' . $item['id']) ?>">Edit</a>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                    <button class="btn btn-ghost btn-small" type="submit"><?= $item['is_available'] ? 'Mark unavailable' : 'Mark available' ?></button>
                                </form>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                    <button class="btn btn-danger btn-small" type="submit" data-confirm="Delete this menu item?">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?>
                    <tr><td colspan="6">No menu items yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
