<?php
require_once __DIR__ . '/includes/init.php';

$q = trim($_GET['q'] ?? '');
$location = trim($_GET['location'] ?? '');
$city = trim($_GET['city'] ?? '');
$cuisine = trim($_GET['cuisine'] ?? '');
$category = trim($_GET['category'] ?? '');
$price = trim($_GET['price'] ?? '');
$deliveryFeeFilter = trim($_GET['delivery_fee'] ?? '');
$ratingFilter = trim($_GET['rating'] ?? '');
$deliveryFilter = trim($_GET['delivery_time'] ?? '');
$sort = trim($_GET['sort'] ?? 'rating');
$offerOnly = ($_GET['offers'] ?? '') === '1';
$validSorts = ['rating', 'delivery', 'price_low', 'price_high', 'newest'];
if (!in_array($sort, $validSorts, true)) {
    $sort = 'rating';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 8;

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'favorite') {
        $user = require_customer($pdo);
        $restaurantId = (int) ($_POST['restaurant_id'] ?? 0);
        $isFavorite = is_favorite_restaurant($pdo, $user['id'], $restaurantId);

        if ($isFavorite) {
            $stmt = $pdo->prepare('DELETE FROM favorite_restaurants WHERE user_id = ? AND restaurant_id = ?');
            $stmt->execute([$user['id'], $restaurantId]);
            set_flash('success', 'Restaurant removed from favorites.');
        } else {
            $stmt = $pdo->prepare('INSERT IGNORE INTO favorite_restaurants (user_id, restaurant_id) VALUES (?, ?)');
            $stmt->execute([$user['id'], $restaurantId]);
            set_flash('success', 'Restaurant saved to favorites.');
        }

        redirect($_SERVER['HTTP_REFERER'] ?? 'restaurants.php');
    }
}

$cuisines = $pdo->query("SELECT DISTINCT cuisine FROM restaurants WHERE status = 'approved' ORDER BY cuisine")->fetchAll();
$categories = $pdo->query(
    "SELECT DISTINCT mi.category
     FROM menu_items mi
     JOIN restaurants r ON r.id = mi.restaurant_id
     WHERE r.status = 'approved'
     ORDER BY mi.category"
)->fetchAll();

$where = ["r.status = 'approved'"];
$params = [];

if ($q !== '') {
    $where[] = '(r.name LIKE ? OR r.location LIKE ? OR r.cuisine LIKE ?
                 OR EXISTS (
                    SELECT 1
                    FROM menu_items sm
                    WHERE sm.restaurant_id = r.id
                      AND sm.is_available = 1
                      AND (sm.name LIKE ? OR sm.category LIKE ? OR sm.description LIKE ?)
                 ))';
    $term = '%' . $q . '%';
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($location !== '') {
    $where[] = 'r.location LIKE ?';
    $params[] = '%' . $location . '%';
}

if ($city !== '') {
    $where[] = '(r.city LIKE ? OR r.location LIKE ?)';
    $params[] = '%' . $city . '%';
    $params[] = '%' . $city . '%';
}

if ($cuisine !== '') {
    $where[] = 'r.cuisine = ?';
    $params[] = $cuisine;
}

if ($category !== '') {
    $where[] = 'EXISTS (SELECT 1 FROM menu_items cm WHERE cm.restaurant_id = r.id AND cm.is_available = 1 AND cm.category = ?)';
    $params[] = $category;
}

if ($price !== '') {
    $where[] = 'r.min_order <= ?';
    $params[] = (float) $price;
}

if ($deliveryFeeFilter !== '') {
    $where[] = 'r.delivery_fee <= ?';
    $params[] = (float) $deliveryFeeFilter;
}

if ($offerOnly) {
    $where[] = 'EXISTS (
        SELECT 1
        FROM discounts od
        WHERE od.is_active = 1
          AND (od.restaurant_id = r.id OR od.restaurant_id IS NULL)
          AND (od.start_date IS NULL OR od.start_date <= CURDATE())
          AND (od.end_date IS NULL OR od.end_date >= CURDATE())
    )';
}

$having = [];
if ($ratingFilter !== '') {
    $having[] = 'COALESCE(AVG(rv.rating), 0) >= ?';
    $params[] = (float) $ratingFilter;
}

$orderBy = match ($sort) {
    'price_low' => 'r.min_order ASC, COALESCE(AVG(rv.rating), 0) DESC',
    'price_high' => 'r.min_order DESC, COALESCE(AVG(rv.rating), 0) DESC',
    'newest' => 'r.created_at DESC',
    default => 'COALESCE(AVG(rv.rating), 0) DESC, r.created_at DESC',
};

$sql = "SELECT r.*,
               ROUND(AVG(rv.rating), 1) AS rating,
               COUNT(DISTINCT mi.id) AS menu_count,
               COUNT(DISTINCT d.id) AS offer_count
        FROM restaurants r
        LEFT JOIN reviews rv ON rv.restaurant_id = r.id
        LEFT JOIN menu_items mi ON mi.restaurant_id = r.id
        LEFT JOIN discounts d ON (d.restaurant_id = r.id OR d.restaurant_id IS NULL)
            AND d.is_active = 1
            AND (d.start_date IS NULL OR d.start_date <= CURDATE())
            AND (d.end_date IS NULL OR d.end_date >= CURDATE())
        WHERE " . implode(' AND ', $where) . "
        GROUP BY r.id" . ($having ? ' HAVING ' . implode(' AND ', $having) : '') . "
        ORDER BY $orderBy";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$restaurants = $stmt->fetchAll();

if ($deliveryFilter !== '') {
    $restaurants = array_values(array_filter($restaurants, function ($restaurant) use ($deliveryFilter) {
        return delivery_minutes($restaurant['id']) <= (int) $deliveryFilter;
    }));
}

if ($sort === 'delivery') {
    usort($restaurants, function ($a, $b) {
        return delivery_minutes($a['id']) <=> delivery_minutes($b['id']);
    });
}

$totalRestaurants = count($restaurants);
$totalPages = max(1, (int) ceil($totalRestaurants / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$restaurants = array_slice($restaurants, ($page - 1) * $perPage, $perPage);
$paginationParams = [
    'q' => $q,
    'location' => $location,
    'city' => $city,
    'cuisine' => $cuisine,
    'category' => $category,
    'price' => $price,
    'delivery_fee' => $deliveryFeeFilter,
    'rating' => $ratingFilter,
    'delivery_time' => $deliveryFilter,
    'sort' => $sort,
];
if ($offerOnly) {
    $paginationParams['offers'] = '1';
}
$paginationParams = array_filter($paginationParams, static fn($value) => $value !== '' && $value !== null);

$page_title = 'Restaurants';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-hero">
    <div class="container">
        <span class="eyebrow">Restaurants</span>
        <h1>Explore nearby restaurants</h1>
        <p>Filter by cuisine, rating, price, and delivery time to find the perfect meal.</p>
    </div>
</section>

<div class="container">
    <form class="filter-bar listing-filter-top" method="get">
        <input name="q" value="<?= e($q) ?>" placeholder="Search restaurants">
        <input name="location" value="<?= e($location) ?>" placeholder="Location">
        <input name="city" value="<?= e($city) ?>" placeholder="City">
        <select name="cuisine">
            <option value="">All cuisines</option>
            <?php foreach ($cuisines as $item): ?>
                <option value="<?= e($item['cuisine']) ?>" <?= $cuisine === $item['cuisine'] ? 'selected' : '' ?>>
                    <?= e($item['cuisine']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary" type="submit">Search</button>
        <select name="category" aria-label="Category">
            <option value="">All categories</option>
            <?php foreach ($categories as $item): ?>
                <option value="<?= e($item['category']) ?>" <?= $category === $item['category'] ? 'selected' : '' ?>>
                    <?= e($item['category']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="sort" aria-label="Sort restaurants">
            <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Top rated</option>
            <option value="delivery" <?= $sort === 'delivery' ? 'selected' : '' ?>>Fastest delivery</option>
            <option value="price_low" <?= $sort === 'price_low' ? 'selected' : '' ?>>Lowest minimum</option>
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
        </select>
    </form>
</div>

<section class="section">
    <div class="container listing-layout">
        <aside class="filter-sidebar card card-body">
            <h2>Filters</h2>
            <form method="get" class="form-grid">
                <input type="hidden" name="q" value="<?= e($q) ?>">
                <input type="hidden" name="location" value="<?= e($location) ?>">
                <input type="hidden" name="city" value="<?= e($city) ?>">
                <div class="field">
                    <label>Cuisine</label>
                    <select name="cuisine">
                        <option value="">All cuisines</option>
                        <?php foreach ($cuisines as $item): ?>
                            <option value="<?= e($item['cuisine']) ?>" <?= $cuisine === $item['cuisine'] ? 'selected' : '' ?>><?= e($item['cuisine']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Maximum minimum order</label>
                    <select name="price">
                        <option value="">Any price</option>
                        <option value="300" <?= $price === '300' ? 'selected' : '' ?>>Budget - Rs. 300</option>
                        <option value="550" <?= $price === '550' ? 'selected' : '' ?>>Mid-range - Rs. 550</option>
                        <option value="1000" <?= $price === '1000' ? 'selected' : '' ?>>Premium - Rs. 1000</option>
                    </select>
                </div>
                <div class="field">
                    <label>Maximum delivery fee</label>
                    <select name="delivery_fee">
                        <option value="">Any delivery fee</option>
                        <option value="100" <?= $deliveryFeeFilter === '100' ? 'selected' : '' ?>>Up to Rs. 100</option>
                        <option value="150" <?= $deliveryFeeFilter === '150' ? 'selected' : '' ?>>Up to Rs. 150</option>
                        <option value="250" <?= $deliveryFeeFilter === '250' ? 'selected' : '' ?>>Up to Rs. 250</option>
                    </select>
                </div>
                <div class="field">
                    <label>Minimum rating</label>
                    <select name="rating">
                        <option value="">Any rating</option>
                        <option value="4" <?= $ratingFilter === '4' ? 'selected' : '' ?>>4 stars and above</option>
                        <option value="4.5" <?= $ratingFilter === '4.5' ? 'selected' : '' ?>>4.5 stars and above</option>
                    </select>
                </div>
                <div class="field">
                    <label>Delivery time</label>
                    <select name="delivery_time">
                        <option value="">Any time</option>
                        <option value="30" <?= $deliveryFilter === '30' ? 'selected' : '' ?>>Under 30 min</option>
                        <option value="40" <?= $deliveryFilter === '40' ? 'selected' : '' ?>>Under 40 min</option>
                    </select>
                </div>
                <div class="field">
                    <label>Category</label>
                    <select name="category">
                        <option value="">All categories</option>
                        <?php foreach ($categories as $item): ?>
                            <option value="<?= e($item['category']) ?>" <?= $category === $item['category'] ? 'selected' : '' ?>><?= e($item['category']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="address-option">
                    <input type="checkbox" name="offers" value="1" <?= $offerOnly ? 'checked' : '' ?>>
                    <span>
                        <strong>Restaurants with offers</strong>
                        <span class="help-text">Show places with active promo codes or platform deals.</span>
                    </span>
                </label>
                <div class="field">
                    <label>Sort by</label>
                    <select name="sort">
                        <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Top rated</option>
                        <option value="delivery" <?= $sort === 'delivery' ? 'selected' : '' ?>>Fastest delivery</option>
                        <option value="price_low" <?= $sort === 'price_low' ? 'selected' : '' ?>>Lowest minimum order</option>
                        <option value="price_high" <?= $sort === 'price_high' ? 'selected' : '' ?>>Highest minimum order</option>
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest restaurants</option>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit">Apply filters</button>
                <a class="btn btn-ghost" href="<?= url('restaurants.php') ?>">Reset</a>
            </form>
        </aside>

        <div>
            <div class="section-header">
                <div>
                    <h2><?= (int) $totalRestaurants ?> restaurants found</h2>
                    <p>Approved restaurants with ratings, delivery time, cuisine, and menu access.</p>
                </div>
            </div>

            <?php if (!$restaurants): ?>
                <div class="card empty-state">No restaurants match your filters.</div>
            <?php else: ?>
                <div class="restaurant-grid">
                    <?php foreach ($restaurants as $restaurant): ?>
                        <?php
                        $delivery = delivery_minutes($restaurant['id']);
                        $favorite = $currentCustomer ? is_favorite_restaurant($pdo, $currentCustomer['id'], $restaurant['id']) : false;
                        ?>
                        <article class="card restaurant-card commercial-card">
                            <div class="restaurant-image-wrap">
                                <img class="card-image" src="<?= e(optimized_image($restaurant['image_url'], 620, 64)) ?>" alt="<?= e($restaurant['name']) ?>" width="620" height="388" loading="lazy" decoding="async">
                                <span class="delivery-chip"><?= $delivery ?> min</span>
                                <?php if ((int) $restaurant['offer_count'] > 0): ?>
                                    <span class="offer-badge">Offer</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <div class="meta-row">
                                    <span class="badge"><?= e($restaurant['cuisine']) ?></span>
                                    <span class="badge badge-info"><?= price_level($restaurant['min_order']) ?></span>
                                </div>
                                <h3><?= e($restaurant['name']) ?></h3>
                                <p><?= e($restaurant['description']) ?></p>
                                <div class="restaurant-meta-grid">
                                    <span><?= e(rating_stars($restaurant['rating'])) ?></span>
                                    <span><?= (int) $restaurant['menu_count'] ?> items</span>
                                    <span><?= format_money($restaurant['min_order']) ?> min</span>
                                </div>
                                <div class="actions">
                                    <a class="btn btn-primary btn-small" href="<?= url('menu.php?id=' . $restaurant['id']) ?>">View Menu</a>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="favorite">
                                        <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant['id'] ?>">
                                        <button class="btn btn-ghost btn-small" type="submit"><?= $favorite ? 'Saved' : 'Save' ?></button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php $paginationParams['page'] = $i; ?>
                            <a class="<?= $page === $i ? 'active' : '' ?>" href="<?= url('restaurants.php?' . http_build_query($paginationParams)) ?>"><?= $i ?></a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
