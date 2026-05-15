<?php
require_once __DIR__ . '/includes/init.php';

$homeStats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM restaurants WHERE status = 'approved') AS restaurant_total,
        (SELECT COUNT(*) FROM orders) AS order_total,
        (SELECT COUNT(*) FROM menu_items) AS menu_total"
)->fetch();
$restaurantStats = (int) $homeStats['restaurant_total'];
$orderStats = (int) $homeStats['order_total'];
$menuStats = (int) $homeStats['menu_total'];
$cuisines = $pdo->query("SELECT DISTINCT cuisine FROM restaurants WHERE status = 'approved' ORDER BY cuisine")->fetchAll();

$stmt = $pdo->query(
    "SELECT r.*,
            ROUND(AVG(rv.rating), 1) AS rating,
            COUNT(DISTINCT mi.id) AS menu_count
     FROM restaurants r
     LEFT JOIN reviews rv ON rv.restaurant_id = r.id
     LEFT JOIN menu_items mi ON mi.restaurant_id = r.id
     WHERE r.status = 'approved'
     GROUP BY r.id
     ORDER BY rating DESC, r.created_at DESC
     LIMIT 6"
);
$restaurants = $stmt->fetchAll();

$categories = $pdo->query(
    "SELECT mi.category,
            COUNT(*) AS item_count,
            MIN(mi.price) AS start_price
     FROM menu_items mi
     JOIN restaurants r ON r.id = mi.restaurant_id
     WHERE r.status = 'approved' AND mi.is_available = 1
     GROUP BY mi.category
     ORDER BY mi.category
     LIMIT 8"
)->fetchAll();

$featuredItems = $pdo->query(
    "SELECT mi.*, r.name AS restaurant_name, r.id AS restaurant_id, r.location
     FROM menu_items mi
     JOIN restaurants r ON r.id = mi.restaurant_id
     WHERE r.status = 'approved' AND mi.is_available = 1
     ORDER BY mi.created_at DESC, mi.price DESC
     LIMIT 6"
)->fetchAll();

$offers = $pdo->query(
    "SELECT d.*, r.name AS restaurant_name, r.id AS restaurant_id
     FROM discounts d
     LEFT JOIN restaurants r ON r.id = d.restaurant_id
     WHERE d.is_active = 1
       AND (d.start_date IS NULL OR d.start_date <= CURDATE())
       AND (d.end_date IS NULL OR d.end_date >= CURDATE())
     ORDER BY d.created_at DESC
     LIMIT 4"
)->fetchAll();

$page_title = 'Online Food Ordering System';
require_once __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <img class="hero-bg" src="<?= e(optimized_image('https://images.unsplash.com/photo-1543353071-10c8ba85a904?auto=format&fit=crop&w=1800&q=80', 1500, 68)) ?>" alt="" width="1500" height="900" decoding="async" fetchpriority="high" aria-hidden="true">
    <div class="container hero-content">
        <div class="hero-copy">
            <span class="eyebrow">Fresh food delivered</span>
            <h1>Order Delicious Food from Your Favorite Restaurants</h1>
            <p>Fast delivery, best deals, and nearby restaurants in one clean, student-friendly food ordering platform.</p>
            <form class="search-panel search-panel-advanced" action="<?= url('restaurants.php') ?>" method="get">
                <input name="q" placeholder="Search food or restaurant" aria-label="Search">
                <input name="location" placeholder="Your location" aria-label="Location">
                <select name="cuisine" aria-label="Cuisine">
                    <option value="">Cuisine</option>
                    <?php foreach ($cuisines as $item): ?>
                        <option value="<?= e($item['cuisine']) ?>"><?= e($item['cuisine']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="price" aria-label="Price">
                    <option value="">Price</option>
                    <option value="300">Budget</option>
                    <option value="550">Mid-range</option>
                    <option value="1000">Premium</option>
                </select>
                <select name="rating" aria-label="Rating">
                    <option value="">Rating</option>
                    <option value="4">4+ stars</option>
                    <option value="4.5">4.5+ stars</option>
                </select>
                <button class="btn btn-primary" type="submit">Search</button>
            </form>
            <div class="hero-actions" style="margin-top: 18px;">
                <a class="btn btn-primary" href="<?= url('restaurants.php') ?>">Order Now</a>
                <a class="btn btn-ghost" href="<?= url('restaurants.php') ?>">Explore Restaurants</a>
            </div>
            <div class="hero-metrics">
                <span><strong><?= (int) $restaurantStats ?>+</strong> restaurants</span>
                <span><strong><?= (int) $menuStats ?>+</strong> dishes</span>
                <span><strong><?= count($offers) ?>+</strong> live offers</span>
            </div>
        </div>
        <div class="hero-showcase" aria-hidden="true">
            <div class="showcase-card showcase-main">
                <img src="<?= e(optimized_image('https://images.unsplash.com/photo-1551504734-5ee1c4a1479b?auto=format&fit=crop&w=700&q=80', 620, 64)) ?>" alt="" width="620" height="360" decoding="async" fetchpriority="high">
                <span>Taco Fiesta</span>
                <strong>Loaded Beef Tacos</strong>
            </div>
            <div class="showcase-card showcase-float one">
                <img src="<?= e(optimized_image('https://images.unsplash.com/photo-1578985545062-69928b1d9587?auto=format&fit=crop&w=500&q=80', 260, 60)) ?>" alt="" width="260" height="160" decoding="async">
                <strong>Sweet15</strong>
            </div>
            <div class="showcase-card showcase-float two">
                <img src="<?= e(optimized_image('https://images.unsplash.com/photo-1617196034796-73dfa7b1fd56?auto=format&fit=crop&w=500&q=80', 260, 60)) ?>" alt="" width="260" height="160" decoding="async">
                <strong>Sushi Street</strong>
            </div>
        </div>
    </div>
</section>

<section class="section section-tight">
    <div class="container grid grid-3">
        <div class="card stat-card">
            <strong><?= (int) $restaurantStats ?>+</strong>
            <span>Approved restaurants</span>
        </div>
        <div class="card stat-card">
            <strong><?= (int) $menuStats ?>+</strong>
            <span>Menu items available</span>
        </div>
        <div class="card stat-card">
            <strong><?= (int) $orderStats ?></strong>
            <span>Orders processed</span>
        </div>
    </div>
</section>

<?php if ($offers): ?>
    <section class="section section-tight" id="offers">
        <div class="container">
            <div class="section-header">
                <div>
                    <span class="eyebrow">Offers</span>
                    <h2>Live discounts</h2>
                    <p>Use these codes at checkout when your order meets the minimum value.</p>
                </div>
            </div>
            <div class="offer-strip offer-strip-modern">
                <?php foreach ($offers as $offer): ?>
                    <?php
                    $offerValue = $offer['discount_type'] === 'percentage'
                        ? rtrim(rtrim(number_format((float) $offer['discount_value'], 2), '0'), '.') . '% off'
                        : format_money($offer['discount_value']) . ' off';
                    $offerTarget = !empty($offer['restaurant_id'])
                        ? 'menu.php?id=' . (int) $offer['restaurant_id']
                        : 'restaurants.php';
                    ?>
                    <article class="offer-card offer-card-modern">
                        <div class="offer-card-head">
                            <span class="offer-code"><?= e($offer['code']) ?></span>
                            <strong><?= e($offerValue) ?></strong>
                        </div>
                        <h3><?= e($offer['restaurant_name'] ?: 'All restaurants') ?></h3>
                        <p><?= e($offer['description']) ?></p>
                        <div class="offer-meta-grid">
                            <span><small>Minimum order</small><strong><?= format_money($offer['min_order']) ?></strong></span>
                            <span><small>Valid for</small><strong><?= e($offer['restaurant_name'] ? 'Selected menu' : 'All menus') ?></strong></span>
                        </div>
                        <div class="offer-card-actions">
                            <button class="btn btn-primary btn-small" type="button" data-copy-code="<?= e($offer['code']) ?>">Copy code</button>
                            <a class="btn btn-ghost btn-small" href="<?= url($offerTarget) ?>">Order now</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Categories</span>
                <h2>Browse by cravings</h2>
                <p>Jump straight into a food category and compare restaurant menus.</p>
            </div>
        </div>
        <div class="category-card-grid">
            <?php foreach ($categories as $category): ?>
                <a class="category-card-link" href="<?= url('restaurants.php?category=' . urlencode($category['category'])) ?>">
                    <span><?= e(substr($category['category'], 0, 1)) ?></span>
                    <strong><?= e($category['category']) ?></strong>
                    <small><?= (int) $category['item_count'] ?> items from <?= format_money($category['start_price']) ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Featured</span>
                <h2>Popular foods</h2>
                <p>Fresh picks with clear prices, rich photos, and quick access to ordering.</p>
            </div>
        </div>
        <div class="grid grid-3">
            <?php foreach ($featuredItems as $item): ?>
                <article class="card menu-card featured-dish">
                    <img class="card-image" src="<?= e(optimized_image($item['image_url'], 520, 62)) ?>" alt="<?= e($item['name']) ?>" width="520" height="325" loading="lazy" decoding="async">
                    <div class="card-body">
                        <div class="meta-row">
                            <span class="badge"><?= e($item['category']) ?></span>
                            <span class="badge badge-info"><?= e($item['restaurant_name']) ?></span>
                        </div>
                        <h3><?= e($item['name']) ?></h3>
                        <p><?= e($item['description']) ?></p>
                        <div class="summary-line">
                            <span class="price"><?= format_money($item['price']) ?></span>
                            <a class="btn btn-primary btn-small" href="<?= url('menu.php?id=' . $item['restaurant_id']) ?>">Order</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Popular</span>
                <h2>Featured restaurants</h2>
                <p>Top-rated spots with fast delivery, live offers, and menus worth exploring.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('restaurants.php') ?>">View all</a>
        </div>

        <div class="horizontal-scroll">
            <?php foreach ($restaurants as $restaurant): ?>
                <article class="card restaurant-card scroll-card commercial-card">
                    <div class="restaurant-image-wrap">
                        <img class="card-image" src="<?= e(optimized_image($restaurant['image_url'], 540, 62)) ?>" alt="<?= e($restaurant['name']) ?>" width="540" height="338" loading="lazy" decoding="async">
                        <span class="delivery-chip"><?= delivery_minutes($restaurant['id']) ?> min</span>
                    </div>
                    <div class="card-body">
                        <div class="meta-row">
                            <span class="badge"><?= e($restaurant['cuisine']) ?></span>
                            <span class="badge badge-success"><?= e(rating_stars($restaurant['rating'])) ?></span>
                        </div>
                        <h3><?= e($restaurant['name']) ?></h3>
                        <p><?= e($restaurant['description']) ?></p>
                        <div class="meta-row">
                            <span><?= e($restaurant['location']) ?></span>
                            <span><?= format_money($restaurant['delivery_fee']) ?> delivery</span>
                        </div>
                        <div class="actions" style="margin-top: 16px;">
                            <a class="btn btn-primary btn-small" href="<?= url('menu.php?id=' . $restaurant['id']) ?>">View menu</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section section-tight">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">People love Muncho</span>
                <h2>Built for everyday cravings</h2>
                <p>Simple browsing, clean checkout, and order tracking for meals that arrive right on time.</p>
            </div>
        </div>
        <div class="testimonial-grid">
            <article class="card card-body testimonial-card">
                <strong>"The checkout flow is fast and clear."</strong>
                <p>Saved addresses and Cash on Delivery make repeat orders feel effortless.</p>
                <span>Ammar, Customer</span>
            </article>
            <article class="card card-body testimonial-card">
                <strong>"Restaurant menus feel premium."</strong>
                <p>Rich food cards, notes, quantities, and wishlist actions make ordering natural.</p>
                <span>Sarah, Food Blogger</span>
            </article>
            <article class="card card-body testimonial-card">
                <strong>"The dashboards connect the full flow."</strong>
                <p>Customer orders, seller status updates, and support tools stay connected.</p>
                <span>Operations Lead</span>
            </article>
        </div>
    </div>
</section>

<section class="section section-tight">
    <div class="container">
        <div class="app-promo">
            <div>
                <span class="eyebrow">Muncho mobile</span>
                <h2>Order faster from your phone</h2>
                <p>Deals, favorites, and order updates stay close whenever a craving hits.</p>
                <div class="actions">
                    <a class="btn btn-primary" href="<?= url('restaurants.php') ?>">Start ordering</a>
                    <a class="btn btn-ghost" href="<?= url('support_chat.php') ?>">Need help?</a>
                </div>
            </div>
            <div class="phone-mockup" aria-hidden="true">
                <div>
                    <span>Muncho</span>
                    <strong>Live deals near you</strong>
                    <i></i>
                    <i></i>
                    <i></i>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section section-tight">
    <div class="container">
        <div class="experience-band" id="about">
            <div>
                <span class="eyebrow">Flow</span>
                <h2>Simple ordering from search to delivery</h2>
                <p>Search a craving, choose a restaurant, checkout securely, then follow every update until the rider reaches your door.</p>
            </div>
            <div class="flow-steps">
                <a href="<?= url('restaurants.php') ?>"><strong>01</strong><span>Browse restaurants</span><small>Filter by cuisine, rating, price, and delivery time.</small></a>
                <a href="<?= url('cart.php') ?>"><strong>02</strong><span>Add to cart</span><small>Save quantities, notes, and promo codes.</small></a>
                <a href="<?= url('checkout.php') ?>"><strong>03</strong><span>Checkout</span><small>Pick address, payment method, and delivery slot.</small></a>
                <a href="<?= url('orders.php') ?>"><strong>04</strong><span>Track delivery</span><small>Watch order status, rider details, and ETA.</small></a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
