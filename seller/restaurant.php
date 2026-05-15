<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$errors = [];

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
    $fields = [
        'owner_name' => trim($_POST['owner_name'] ?? ''),
        'name' => trim($_POST['name'] ?? ''),
        'phone' => clean_phone($_POST['phone'] ?? ''),
        'location' => trim($_POST['location'] ?? ''),
        'city' => trim($_POST['city'] ?? ''),
        'latitude' => trim($_POST['latitude'] ?? ''),
        'longitude' => trim($_POST['longitude'] ?? ''),
        'cuisine' => trim($_POST['cuisine'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'image_url' => trim($_POST['image_url'] ?? ''),
        'opening_hours' => trim($_POST['opening_hours'] ?? ''),
        'delivery_fee' => (float) ($_POST['delivery_fee'] ?? 0),
        'min_order' => (float) ($_POST['min_order'] ?? 0),
        'logo_url' => trim($_POST['logo_url'] ?? ''),
        'banner_url' => trim($_POST['banner_url'] ?? ''),
        'delivery_areas' => trim($_POST['delivery_areas'] ?? ''),
        'address_details' => trim($_POST['address_details'] ?? '')
    ];

    if ($fields['owner_name'] === '' || $fields['name'] === '' || $fields['phone'] === '' || $fields['location'] === '' || $fields['cuisine'] === '') {
        $errors[] = 'Owner name, restaurant name, phone, location, and cuisine are required.';
    }
    if (strlen($fields['phone']) < 8) {
        $errors[] = 'Please enter a valid phone number.';
    }
    try {
        $uploadedImage = handle_uploaded_image('image_file', 'restaurants');
        if ($uploadedImage) {
            $fields['image_url'] = $uploadedImage;
        }
        $uploadedLogo = handle_uploaded_image('logo_file', 'restaurants');
        if ($uploadedLogo) {
            $fields['logo_url'] = $uploadedLogo;
        }
        $uploadedBanner = handle_uploaded_image('banner_file', 'restaurants');
        if ($uploadedBanner) {
            $fields['banner_url'] = $uploadedBanner;
        }
    } catch (RuntimeException $exception) {
        $errors[] = $exception->getMessage();
    }
    if ($fields['image_url'] !== '' && !preg_match('/^https?:\/\//i', $fields['image_url']) && !str_starts_with($fields['image_url'], 'storage/uploads/')) {
        $errors[] = 'Use a valid image URL or upload an image file.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'UPDATE restaurants
             SET owner_name = ?, name = ?, phone = ?, location = ?, city = ?, latitude = ?, longitude = ?, cuisine = ?, description = ?, image_url = ?,
                 opening_hours = ?, delivery_fee = ?, min_order = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $fields['owner_name'],
            $fields['name'],
            $fields['phone'],
            $fields['location'],
            $fields['city'],
            $fields['latitude'] !== '' ? (float) $fields['latitude'] : null,
            $fields['longitude'] !== '' ? (float) $fields['longitude'] : null,
            $fields['cuisine'],
            $fields['description'],
            $fields['image_url'],
            $fields['opening_hours'],
            $fields['delivery_fee'],
            $fields['min_order'],
            $restaurant['id']
        ]);
        $stmt = $pdo->prepare(
            'INSERT INTO restaurant_operations (restaurant_id, logo_url, banner_url, delivery_areas, address_details)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE logo_url = VALUES(logo_url), banner_url = VALUES(banner_url),
                delivery_areas = VALUES(delivery_areas), address_details = VALUES(address_details)'
        );
        $stmt->execute([$restaurant['id'], $fields['logo_url'], $fields['banner_url'], $fields['delivery_areas'], $fields['address_details']]);
        set_flash('success', 'Restaurant details updated.');
        redirect('seller/restaurant.php');
    }
}

$restaurant = seller($pdo);
$stmt = $pdo->prepare('SELECT * FROM restaurant_operations WHERE restaurant_id = ? LIMIT 1');
$stmt->execute([$restaurant['id']]);
$operations = $stmt->fetch() ?: [
    'logo_url' => '',
    'banner_url' => '',
    'delivery_areas' => '',
    'address_details' => '',
    'is_paused' => 0,
    'holiday_note' => '',
];
$page_title = 'Restaurant Details';
require_once __DIR__ . '/../includes/header.php';
$active = 'restaurant.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Restaurant</span>
                <h1>Restaurant details</h1>
                <p>Keep public restaurant information updated.</p>
            </div>
            <span class="badge badge-<?= status_class($restaurant['status']) ?>"><?= e($restaurant['status']) ?></span>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form class="card card-body form-grid" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="form-grid two">
                <div class="field">
                    <label>Owner name</label>
                    <input name="owner_name" value="<?= e($restaurant['owner_name']) ?>" required>
                </div>
                <div class="field">
                    <label>Restaurant name</label>
                    <input name="name" value="<?= e($restaurant['name']) ?>" required>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input value="<?= e($restaurant['email']) ?>" disabled>
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input name="phone" value="<?= e($restaurant['phone']) ?>" required>
                </div>
                <div class="field">
                    <label>Location</label>
                    <input name="location" value="<?= e($restaurant['location']) ?>" required>
                </div>
                <div class="field">
                    <label>City</label>
                    <input name="city" value="<?= e($restaurant['city'] ?? '') ?>" placeholder="Lahore">
                </div>
                <div class="field">
                    <label>Latitude</label>
                    <input name="latitude" value="<?= e($restaurant['latitude'] ?? '') ?>" placeholder="31.5204">
                </div>
                <div class="field">
                    <label>Longitude</label>
                    <input name="longitude" value="<?= e($restaurant['longitude'] ?? '') ?>" placeholder="74.3587">
                </div>
                <div class="field">
                    <label>Cuisine</label>
                    <input name="cuisine" value="<?= e($restaurant['cuisine']) ?>" required>
                </div>
                <div class="field">
                    <label>Image URL</label>
                    <input name="image_url" value="<?= e($restaurant['image_url']) ?>">
                    <span class="help-text">Paste a URL or upload a restaurant banner below.</span>
                </div>
                <div class="field">
                    <label>Upload image</label>
                    <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif">
                </div>
                <div class="field">
                    <label>Logo URL</label>
                    <input name="logo_url" value="<?= e($operations['logo_url']) ?>">
                </div>
                <div class="field">
                    <label>Upload logo</label>
                    <input type="file" name="logo_file" accept="image/jpeg,image/png,image/webp,image/gif">
                </div>
                <div class="field">
                    <label>Banner URL</label>
                    <input name="banner_url" value="<?= e($operations['banner_url']) ?>">
                </div>
                <div class="field">
                    <label>Upload banner</label>
                    <input type="file" name="banner_file" accept="image/jpeg,image/png,image/webp,image/gif">
                </div>
                <div class="field">
                    <label>Opening hours</label>
                    <input name="opening_hours" value="<?= e($restaurant['opening_hours']) ?>">
                </div>
                <div class="field">
                    <label>Delivery fee</label>
                    <input type="number" step="1" min="0" name="delivery_fee" value="<?= e($restaurant['delivery_fee']) ?>">
                </div>
                <div class="field">
                    <label>Minimum order</label>
                    <input type="number" step="1" min="0" name="min_order" value="<?= e($restaurant['min_order']) ?>">
                </div>
            </div>
            <div class="field">
                <label>Description</label>
                <textarea name="description"><?= e($restaurant['description']) ?></textarea>
            </div>
            <div class="map-panel mini-map" data-map-picker>
                <span class="map-pin restaurant-pin" style="left: 44%; top: 42%;">Restaurant</span>
            </div>
            <div class="field">
                <label>Delivery areas</label>
                <textarea name="delivery_areas" placeholder="Gulberg, DHA, Johar Town"><?= e($operations['delivery_areas']) ?></textarea>
            </div>
            <div class="field">
                <label>Address details</label>
                <input name="address_details" value="<?= e($operations['address_details']) ?>" placeholder="Complete merchant address">
            </div>
            <button class="btn btn-primary" type="submit">Save details</button>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
