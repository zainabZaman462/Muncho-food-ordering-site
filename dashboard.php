<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);

$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS total_orders,
            COALESCE(SUM(total), 0) AS total_spent,
            SUM(order_status = "Delivered") AS delivered_orders
     FROM orders
     WHERE user_id = ?'
);
$stmt->execute([$user['id']]);
$stats = $stmt->fetch();

$stmt = $pdo->prepare(
    'SELECT o.*, r.name AS restaurant_name
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.user_id = ?
     ORDER BY o.created_at DESC
     LIMIT 5'
);
$stmt->execute([$user['id']]);
$orders = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT r.*, ROUND(AVG(rv.rating), 1) AS rating
     FROM favorite_restaurants f
     JOIN restaurants r ON r.id = f.restaurant_id
     LEFT JOIN reviews rv ON rv.restaurant_id = r.id
     WHERE f.user_id = ?
     GROUP BY r.id
     ORDER BY f.created_at DESC'
);
$stmt->execute([$user['id']]);
$favorites = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT mi.*, r.name AS restaurant_name, r.id AS restaurant_id
     FROM favorite_menu_items f
     JOIN menu_items mi ON mi.id = f.menu_item_id
     JOIN restaurants r ON r.id = mi.restaurant_id
     WHERE f.user_id = ? AND r.status = "approved"
     ORDER BY f.created_at DESC
     LIMIT 6'
);
$stmt->execute([$user['id']]);
$favoriteFoods = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC LIMIT 3');
$stmt->execute([$user['id']]);
$addresses = $stmt->fetchAll();
$walletBalance = wallet_balance($pdo, $user['id']);

$page_title = 'Customer Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section dashboard-hero">
    <div class="container">
        <span class="eyebrow">Customer Dashboard</span>
        <h1>Welcome back, <?= e($user['name']) ?></h1>
        <p>Track orders, revisit favorite restaurants, and manage your delivery details from one place.</p>
        <div class="hero-actions" style="margin-top: 18px;">
            <a class="btn btn-primary" href="<?= url('restaurants.php') ?>">Order food</a>
            <a class="btn btn-ghost" href="<?= url('support_chat.php') ?>">Support chat</a>
            <a class="btn btn-ghost" href="<?= url('wallet.php') ?>">Wallet</a>
        </div>
    </div>
</section>

<section class="section section-tight">
    <div class="container grid grid-4">
        <div class="card stat-card"><strong><?= (int) $stats['total_orders'] ?></strong><span>Total orders</span></div>
        <div class="card stat-card"><strong><?= format_money($stats['total_spent']) ?></strong><span>Total spent</span></div>
        <div class="card stat-card"><strong><?= (int) $stats['delivered_orders'] ?></strong><span>Delivered orders</span></div>
        <div class="card stat-card"><strong><?= format_money($walletBalance) ?></strong><span>Wallet balance</span></div>
    </div>
</section>

<section class="section">
    <div class="container dashboard-grid">
        <div>
            <div class="section-header">
                <div>
                    <span class="eyebrow">Orders</span>
                    <h2>Recent order history</h2>
                    <p>Latest status updates for your food orders.</p>
                </div>
                <a class="btn btn-ghost btn-small" href="<?= url('orders.php') ?>">View all</a>
            </div>
            <div class="grid">
                <?php foreach ($orders as $order): ?>
                    <article class="card card-body dashboard-order">
                        <div>
                            <strong><?= e($order['order_number']) ?></strong>
                            <p><?= e($order['restaurant_name']) ?> | <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></p>
                        </div>
                        <span class="badge badge-<?= status_class($order['order_status']) ?>"><?= e($order['order_status']) ?></span>
                        <strong><?= format_money($order['total']) ?></strong>
                    </article>
                <?php endforeach; ?>
                <?php if (!$orders): ?>
                    <div class="card empty-state">No orders yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <aside class="dashboard-side">
            <div class="card card-body">
                <h2>Saved addresses</h2>
                <?php foreach ($addresses as $address): ?>
                    <div class="address-mini">
                        <span class="badge <?= $address['is_default'] ? 'badge-success' : '' ?>"><?= e($address['label']) ?></span>
                        <p><?= e($address['address_line'] . ', ' . $address['area'] . ', ' . $address['city']) ?></p>
                    </div>
                <?php endforeach; ?>
                <a class="btn btn-primary btn-small" href="<?= url('profile.php') ?>">Manage profile</a>
            </div>
        </aside>
    </div>
</section>

<section class="section section-tight">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Favorites</span>
                <h2>Favorite restaurants</h2>
                <p>Your saved places for faster repeat ordering.</p>
            </div>
            <a class="btn btn-ghost btn-small" href="<?= url('restaurants.php') ?>">Find more</a>
        </div>

        <?php if (!$favorites): ?>
            <div class="card empty-state">No favorites yet. Save restaurants from the listing page.</div>
        <?php else: ?>
            <div class="horizontal-scroll">
                <?php foreach ($favorites as $restaurant): ?>
                    <article class="card restaurant-card scroll-card">
                        <img class="card-image" src="<?= e(safe_image($restaurant['image_url'])) ?>" alt="<?= e($restaurant['name']) ?>">
                        <div class="card-body">
                            <div class="meta-row">
                                <span class="badge"><?= e($restaurant['cuisine']) ?></span>
                                <span class="badge badge-success"><?= e(rating_stars($restaurant['rating'])) ?></span>
                            </div>
                            <h3><?= e($restaurant['name']) ?></h3>
                            <p><?= e($restaurant['location']) ?> | <?= delivery_minutes($restaurant['id']) ?> min</p>
                            <a class="btn btn-primary btn-small" href="<?= url('menu.php?id=' . $restaurant['id']) ?>">View menu</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section section-tight">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Wishlist</span>
                <h2>Favorite foods</h2>
                <p>Saved menu items for quick repeat decisions.</p>
            </div>
        </div>

        <?php if (!$favoriteFoods): ?>
            <div class="card empty-state">No favorite food items yet. Save dishes from any menu page.</div>
        <?php else: ?>
            <div class="grid grid-3">
                <?php foreach ($favoriteFoods as $item): ?>
                    <article class="card menu-card">
                        <img class="card-image" src="<?= e(optimized_image($item['image_url'], 520, 62)) ?>" alt="<?= e($item['name']) ?>" width="520" height="325" loading="lazy" decoding="async">
                        <div class="card-body">
                            <span class="badge"><?= e($item['restaurant_name']) ?></span>
                            <h3><?= e($item['name']) ?></h3>
                            <p><?= e($item['description']) ?></p>
                            <div class="summary-line">
                                <span class="price"><?= format_money($item['price']) ?></span>
                                <a class="btn btn-primary btn-small" href="<?= url('menu.php?id=' . $item['restaurant_id'] . '#menu-item-' . $item['id']) ?>">Order</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
