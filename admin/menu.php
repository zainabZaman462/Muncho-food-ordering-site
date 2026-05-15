<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $itemId = (int) ($_POST['item_id'] ?? 0);

    if ($action === 'toggle') {
        $isAvailable = isset($_POST['is_available']) ? 1 : 0;
        $stmt = $pdo->prepare('UPDATE menu_items SET is_available = ? WHERE id = ?');
        $stmt->execute([$isAvailable, $itemId]);
        set_flash('success', 'Menu item availability updated.');
    }

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $price = (float) ($_POST['price'] ?? 0);
        $isAvailable = isset($_POST['is_available']) ? 1 : 0;

        if ($name !== '' && $category !== '' && $price > 0) {
            $stmt = $pdo->prepare('UPDATE menu_items SET name = ?, category = ?, price = ?, is_available = ? WHERE id = ?');
            $stmt->execute([$name, $category, $price, $isAvailable, $itemId]);
            set_flash('success', 'Menu item updated.');
        } else {
            set_flash('error', 'Name, category, and a valid price are required.');
        }
    }

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM menu_items WHERE id = ?');
        $stmt->execute([$itemId]);
        set_flash('success', 'Menu listing deleted.');
    }

    redirect('admin/menu.php');
}

$restaurantId = (int) ($_GET['restaurant_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$availability = trim($_GET['availability'] ?? '');
$restaurants = $pdo->query("SELECT id, name FROM restaurants ORDER BY name")->fetchAll();

$whereParts = [];
$params = [];
if ($restaurantId > 0) {
    $whereParts[] = 'mi.restaurant_id = ?';
    $params[] = $restaurantId;
}
if ($q !== '') {
    $whereParts[] = '(mi.name LIKE ? OR mi.category LIKE ? OR r.name LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term);
}
if ($availability === 'available' || $availability === 'unavailable') {
    $whereParts[] = 'mi.is_available = ?';
    $params[] = $availability === 'available' ? 1 : 0;
}
$where = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$stmt = $pdo->prepare(
    "SELECT mi.*, r.name AS restaurant_name, r.status AS restaurant_status
     FROM menu_items mi
     JOIN restaurants r ON r.id = mi.restaurant_id
     $where
     ORDER BY r.name, mi.category, mi.name"
);
$stmt->execute($params);
$items = $stmt->fetchAll();

$page_title = 'Manage Menu Listings';
require_once __DIR__ . '/../includes/header.php';
$active = 'menu.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Menus</span>
                <h1>Manage menu listings</h1>
                <p>Admin moderation for all restaurant menu items.</p>
            </div>
        </div>

        <form class="filter-bar" method="get" style="margin: 0 0 22px;">
            <input name="q" value="<?= e($q) ?>" placeholder="Search item, category, restaurant">
            <select name="restaurant_id">
                <option value="0">All restaurants</option>
                <?php foreach ($restaurants as $restaurant): ?>
                    <option value="<?= (int) $restaurant['id'] ?>" <?= $restaurantId === (int) $restaurant['id'] ? 'selected' : '' ?>>
                        <?= e($restaurant['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="availability">
                <option value="">All availability</option>
                <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Available</option>
                <option value="unavailable" <?= $availability === 'unavailable' ? 'selected' : '' ?>>Unavailable</option>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/menu.php') ?>">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Item</th>
                    <th>Restaurant</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Available</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $formId = 'menu-item-' . (int) $item['id']; ?>
                    <tr>
                        <td><input class="table-input" form="<?= e($formId) ?>" name="name" value="<?= e($item['name']) ?>"></td>
                        <td><?= e($item['restaurant_name']) ?> <span class="badge badge-<?= status_class($item['restaurant_status']) ?>"><?= e($item['restaurant_status']) ?></span></td>
                        <td><input class="table-input" form="<?= e($formId) ?>" name="category" value="<?= e($item['category']) ?>"></td>
                        <td><input class="table-input small" form="<?= e($formId) ?>" type="number" step="1" min="1" name="price" value="<?= e($item['price']) ?>"></td>
                        <td>
                            <label>
                                <input form="<?= e($formId) ?>" type="checkbox" name="is_available" <?= $item['is_available'] ? 'checked' : '' ?>>
                                Available
                            </label>
                        </td>
                        <td>
                            <div class="actions">
                                <form id="<?= e($formId) ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="save">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                    <button class="btn btn-ghost btn-small" type="submit">Save</button>
                                </form>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                    <button class="btn btn-danger btn-small" type="submit" data-confirm="Delete this menu listing?">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?>
                    <tr><td colspan="6">No menu listings found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
