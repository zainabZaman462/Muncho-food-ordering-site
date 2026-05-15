<?php
require_once __DIR__ . '/includes/init.php';

$stats = [
    'restaurants' => (int) $pdo->query("SELECT COUNT(*) FROM restaurants WHERE status = 'approved'")->fetchColumn(),
    'menu_items' => (int) $pdo->query("SELECT COUNT(*) FROM menu_items WHERE is_available = 1")->fetchColumn(),
    'orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'reviews' => (int) $pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn(),
];

$partners = $pdo->query(
    "SELECT r.*,
            ROUND(AVG(rv.rating), 1) AS rating
     FROM restaurants r
     LEFT JOIN reviews rv ON rv.restaurant_id = r.id
     WHERE r.status = 'approved'
     GROUP BY r.id
     ORDER BY rating DESC, r.created_at DESC
     LIMIT 3"
)->fetchAll();

$features = [
    [
        'title' => 'More Choice Nearby',
        'text' => 'Explore local restaurants, compare menus, discover new cravings, and order from places that match your mood.',
    ],
    [
        'title' => 'Easy Ordering',
        'text' => 'Add meals to your cart, save delivery details, use offers, and place orders without a complicated checkout flow.',
    ],
    [
        'title' => 'Reliable Updates',
        'text' => 'Stay informed from order placement to delivery with clear status updates and simple order history.',
    ],
];

$flow = [
    'Search for food, cuisine, or restaurants near you',
    'Choose dishes, customize notes, and add them to cart',
    'Confirm your address and preferred delivery time',
    'Pay with Cash on Delivery when your meal arrives',
    'Track your order status and reorder favorites anytime',
];

$page_title = 'About Muncho';
require_once __DIR__ . '/includes/header.php';
?>

<section class="about-hero">
    <div class="container about-hero-grid">
        <div class="about-hero-copy">
            <span class="eyebrow">About Muncho</span>
            <h1>Food you crave, ordered without the fuss.</h1>
            <p>Muncho brings local restaurants, fresh menus, easy checkout, and reliable order updates together in one modern food ordering experience.</p>
            <div class="hero-actions">
                <a class="btn btn-primary" href="<?= url('restaurants.php') ?>">Explore Restaurants</a>
                <a class="btn btn-ghost" href="<?= url('contact.php') ?>">Contact Support</a>
            </div>
        </div>

        <div class="about-visual" aria-hidden="true">
            <img class="about-visual-main" src="https://images.unsplash.com/photo-1555396273-367ea4eb4db5?auto=format&fit=crop&w=900&q=80" alt="">
            <div class="about-floating-card about-floating-top">
                <span>Live restaurants</span>
                <strong><?= number_format($stats['restaurants']) ?> restaurants</strong>
            </div>
            <div class="about-floating-card about-floating-bottom">
                <span>Cash on Delivery</span>
                <strong>Simple checkout</strong>
            </div>
        </div>
    </div>
</section>

<section class="section section-tight">
    <div class="container grid grid-4 about-stats">
        <div class="card stat-card">
            <strong><?= number_format($stats['restaurants']) ?>+</strong>
            <span>Restaurant partners</span>
        </div>
        <div class="card stat-card">
            <strong><?= number_format($stats['menu_items']) ?>+</strong>
            <span>Fresh menu items</span>
        </div>
        <div class="card stat-card">
            <strong><?= number_format($stats['orders']) ?></strong>
            <span>Orders processed</span>
        </div>
        <div class="card stat-card">
            <strong><?= number_format($stats['reviews']) ?></strong>
            <span>Customer reviews</span>
        </div>
    </div>
</section>

<section class="section">
    <div class="container about-split">
        <div>
            <span class="eyebrow">Our Story</span>
            <h2>Making everyday meals easier to find and order.</h2>
            <p>Muncho was created for people who want good food without wasting time switching between menus, phone calls, and unclear order updates.</p>
            <p>We keep the experience simple: browse nearby restaurants, choose what looks delicious, checkout quickly, and follow your order until it arrives.</p>
        </div>
        <div class="card card-body about-highlight">
            <h3>What we care about</h3>
            <ul class="clean-list">
                <li>Clear restaurant menus with prices, photos, and useful details.</li>
                <li>Smooth checkout with saved delivery information.</li>
                <li>Simple Cash on Delivery for familiar local ordering.</li>
                <li>Responsive browsing on desktop and mobile screens.</li>
                <li>Helpful support when customers or restaurants need assistance.</li>
            </ul>
        </div>
    </div>
</section>

<section class="section section-muted">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Why Muncho</span>
                <h2>A cleaner way to order from local restaurants</h2>
                <p>From browsing to checkout, Muncho is designed to keep food ordering fast, visual, and easy to trust.</p>
            </div>
        </div>
        <div class="grid grid-3">
            <?php foreach ($features as $index => $feature): ?>
                <article class="card card-body about-feature-card">
                    <span class="feature-number">0<?= $index + 1 ?></span>
                    <h3><?= e($feature['title']) ?></h3>
                    <p><?= e($feature['text']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container about-flow-grid">
        <div>
            <span class="eyebrow">How It Works</span>
            <h2>From craving to checkout in a few steps</h2>
            <p>Whether it is lunch, dinner, dessert, or a quick snack, Muncho keeps the ordering journey simple from start to finish.</p>
        </div>
        <div class="flow-timeline">
            <?php foreach ($flow as $index => $step): ?>
                <div class="flow-timeline-item">
                    <span><?= $index + 1 ?></span>
                    <p><?= e($step) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if ($partners): ?>
    <section class="section">
        <div class="container">
            <div class="section-header">
                <div>
                    <span class="eyebrow">Partner Restaurants</span>
                    <h2>Popular places on Muncho</h2>
                    <p>Discover local restaurants customers already love and jump straight into their menus.</p>
                </div>
                <a class="btn btn-ghost" href="<?= url('restaurants.php') ?>">View all</a>
            </div>
            <div class="grid grid-3">
                <?php foreach ($partners as $restaurant): ?>
                    <article class="card restaurant-card">
                        <img class="card-image" src="<?= e(safe_image($restaurant['image_url'])) ?>" alt="<?= e($restaurant['name']) ?>">
                        <div class="card-body">
                            <div class="meta-row">
                                <span class="badge"><?= e($restaurant['cuisine']) ?></span>
                                <span class="badge badge-success"><?= e(rating_stars($restaurant['rating'])) ?></span>
                            </div>
                            <h3><?= e($restaurant['name']) ?></h3>
                            <p><?= e($restaurant['description']) ?></p>
                            <div class="summary-line">
                                <span><?= e($restaurant['location']) ?></span>
                                <a class="btn btn-primary btn-small" href="<?= url('menu.php?id=' . $restaurant['id']) ?>">View Menu</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
