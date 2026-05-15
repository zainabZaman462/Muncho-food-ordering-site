<?php
require_once __DIR__ . '/includes/init.php';

$restaurantId = (int) ($_GET['id'] ?? 0);
$category = trim($_GET['category'] ?? '');
$q = trim($_GET['q'] ?? '');

$stmt = $pdo->prepare("SELECT * FROM restaurants WHERE id = ? AND status = 'approved' LIMIT 1");
$stmt->execute([$restaurantId]);
$restaurant = $stmt->fetch();

if (!$restaurant) {
    set_flash('error', 'Restaurant not found or not approved.');
    redirect('restaurants.php');
}

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'favorite_item') {
        $user = require_customer($pdo);
        $menuItemId = (int) ($_POST['menu_item_id'] ?? 0);

        $stmt = $pdo->prepare('SELECT id FROM menu_items WHERE id = ? AND restaurant_id = ? LIMIT 1');
        $stmt->execute([$menuItemId, $restaurantId]);
        if (!$stmt->fetchColumn()) {
            set_flash('error', 'Menu item not found.');
            redirect('menu.php?id=' . $restaurantId);
        }

        if (is_favorite_menu_item($pdo, $user['id'], $menuItemId)) {
            $stmt = $pdo->prepare('DELETE FROM favorite_menu_items WHERE user_id = ? AND menu_item_id = ?');
            $stmt->execute([$user['id'], $menuItemId]);
            set_flash('success', 'Food item removed from wishlist.');
        } else {
            $stmt = $pdo->prepare('INSERT IGNORE INTO favorite_menu_items (user_id, menu_item_id) VALUES (?, ?)');
            $stmt->execute([$user['id'], $menuItemId]);
            set_flash('success', 'Food item saved to wishlist.');
        }

        redirect('menu.php?id=' . $restaurantId . ($category !== '' ? '&category=' . urlencode($category) : '') . '#menu-item-' . $menuItemId);
    }
}

$categoryStmt = $pdo->prepare('SELECT DISTINCT category FROM menu_items WHERE restaurant_id = ? ORDER BY category');
$categoryStmt->execute([$restaurantId]);
$categories = $categoryStmt->fetchAll();

$where = ['restaurant_id = ?'];
$params = [$restaurantId];
if ($category !== '') {
    $where[] = 'category = ?';
    $params[] = $category;
}
if ($q !== '') {
    $where[] = '(name LIKE ? OR category LIKE ? OR description LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term);
}

$stmt = $pdo->prepare('SELECT * FROM menu_items WHERE ' . implode(' AND ', $where) . ' ORDER BY category, name');
$stmt->execute($params);
$items = $stmt->fetchAll();

$rating = avg_rating($pdo, $restaurantId);

$page_title = $restaurant['name'] . ' Menu';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container menu-heading">
        <div>
            <span class="eyebrow"><?= e($restaurant['cuisine']) ?></span>
            <h1><?= e($restaurant['name']) ?></h1>
            <p><?= e($restaurant['description']) ?></p>
            <div class="meta-row">
                <span class="badge"><?= e($restaurant['location']) ?></span>
                <span class="badge badge-success"><?= e($rating) ?> rating</span>
                <span class="badge"><?= e($restaurant['opening_hours']) ?></span>
                <span class="badge"><?= format_money($restaurant['delivery_fee']) ?> delivery</span>
                <span class="badge"><?= format_money($restaurant['min_order']) ?> minimum</span>
            </div>
        </div>
        <img src="<?= e(safe_image($restaurant['image_url'])) ?>" alt="<?= e($restaurant['name']) ?>">
    </div>
</section>

<section class="section section-tight">
    <div class="container">
        <div class="category-tabs">
            <a class="<?= $category === '' ? 'active' : '' ?>" href="<?= url('menu.php?id=' . $restaurantId) ?>">All</a>
            <?php foreach ($categories as $item): ?>
                <a class="<?= $category === $item['category'] ? 'active' : '' ?>" href="<?= url('menu.php?id=' . $restaurantId . '&category=' . urlencode($item['category']) . ($q !== '' ? '&q=' . urlencode($q) : '')) ?>">
                    <?= e($item['category']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form class="filter-bar compact-filter" method="get" style="margin: 18px 0;">
            <input type="hidden" name="id" value="<?= (int) $restaurantId ?>">
            <input name="q" value="<?= e($q) ?>" placeholder="Search food by name, category, or restaurant">
            <select name="category">
                <option value="">All categories</option>
                <?php foreach ($categories as $item): ?>
                    <option value="<?= e($item['category']) ?>" <?= $category === $item['category'] ? 'selected' : '' ?>><?= e($item['category']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit">Search food</button>
            <a class="btn btn-ghost" href="<?= url('menu.php?id=' . $restaurantId) ?>">Reset</a>
        </form>

        <?php if (!$items): ?>
            <div class="card empty-state">No menu items found in this category.</div>
        <?php else: ?>
            <div class="grid grid-3">
                <?php foreach ($items as $item): ?>
                    <?php $favoriteItem = $currentCustomer ? is_favorite_menu_item($pdo, $currentCustomer['id'], $item['id']) : false; ?>
                    <article class="card menu-card" id="menu-item-<?= (int) $item['id'] ?>">
                        <img class="card-image" src="<?= e(safe_image($item['image_url'])) ?>" alt="<?= e($item['name']) ?>">
                        <div class="card-body">
                            <div class="meta-row">
                                <span class="badge"><?= e($item['category']) ?></span>
                                <span class="badge badge-<?= $item['is_available'] ? 'success' : 'danger' ?>">
                                    <?= $item['is_available'] ? 'Available' : 'Unavailable' ?>
                                </span>
                            </div>
                            <h3><?= e($item['name']) ?></h3>
                            <p><?= e($item['description']) ?></p>
                            <div class="summary-line">
                                <span class="price"><?= format_money($item['price']) ?></span>
                                <?php if ($currentCustomer): ?>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="favorite_item">
                                        <input type="hidden" name="menu_item_id" value="<?= (int) $item['id'] ?>">
                                        <button class="btn btn-ghost btn-small wishlist-button <?= $favoriteItem ? 'is-saved' : '' ?>" type="submit">
                                            <?= $favoriteItem ? 'Saved' : 'Wishlist' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <?php if ($item['is_available']): ?>
                                <?php if ($currentCustomer): ?>
                                    <form class="menu-order-form" method="post" action="<?= url('cart.php') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="menu_item_id" value="<?= (int) $item['id'] ?>">
                                        <input class="item-note-input" name="item_note" maxlength="255" placeholder="Add note: less spicy, extra sauce">
                                        <div class="actions">
                                            <div class="quantity-control" data-quantity>
                                                <button type="button" data-qty-minus>-</button>
                                                <input type="number" name="quantity" value="1" min="1" max="20" aria-label="Quantity">
                                                <button type="button" data-qty-plus>+</button>
                                            </div>
                                            <button class="btn btn-primary btn-small" type="submit">Add to cart</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <div class="actions" style="margin-top: 16px;">
                                        <a class="btn btn-primary btn-small" href="<?= url('login.php') ?>">Login to order</a>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
