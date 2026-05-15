<?php
require_once __DIR__ . '/../includes/init.php';

$errors = [];
$data = [
    'owner_name' => '',
    'name' => '',
    'email' => '',
    'phone' => '',
    'location' => '',
    'cuisine' => '',
    'description' => '',
    'image_url' => '',
    'opening_hours' => '10:00 AM - 11:00 PM',
    'delivery_fee' => (string) platform_setting_value($pdo, 'default_delivery_charge', 120),
    'min_order' => (string) platform_setting_value($pdo, 'default_min_order', 300)
];

if (is_post()) {
    verify_csrf();
    foreach ($data as $key => $value) {
        $data[$key] = trim($_POST[$key] ?? '');
    }
    $data['email'] = normalized_email($data['email']);
    $data['phone'] = clean_phone($data['phone']);
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($data['owner_name'] === '' || $data['name'] === '' || $data['email'] === '' || $data['phone'] === '' || $data['location'] === '' || $data['cuisine'] === '' || $password === '') {
        $errors[] = 'Owner name, restaurant name, email, phone, location, cuisine, and password are required.';
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }
    foreach (validate_password_strength($password) as $passwordError) {
        $errors[] = $passwordError;
    }
    if (strlen($data['phone']) < 8) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if ($data['image_url'] !== '' && !filter_var($data['image_url'], FILTER_VALIDATE_URL)) {
        $errors[] = 'Please enter a valid image URL or leave it empty.';
    }

    $stmt = $pdo->prepare('SELECT id FROM restaurants WHERE email = ? LIMIT 1');
    $stmt->execute([$data['email']]);
    if ($stmt->fetch()) {
        $errors[] = 'A restaurant account already exists with this email.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO restaurants
             (owner_name, name, email, phone, password, location, cuisine, description, image_url, opening_hours, delivery_fee, min_order, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['owner_name'],
            $data['name'],
            $data['email'],
            $data['phone'],
            password_hash($password, PASSWORD_DEFAULT),
            $data['location'],
            $data['cuisine'],
            $data['description'],
            $data['image_url'],
            $data['opening_hours'],
            (float) $data['delivery_fee'],
            (float) $data['min_order'],
            'pending'
        ]);
        set_flash('success', 'Restaurant registered. Admin approval is required before login.');
        redirect('seller/login.php');
    }
}

$page_title = 'Restaurant Registration';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post" novalidate>
            <?= csrf_field() ?>
            <div class="section-header">
                <div>
                    <span class="eyebrow">Restaurant</span>
                    <h1>Register restaurant</h1>
                    <p>Submit your restaurant details for admin approval.</p>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <div class="form-grid two">
                <div class="field">
                    <label>Owner name</label>
                    <input name="owner_name" value="<?= e($data['owner_name']) ?>" required>
                </div>
                <div class="field">
                    <label>Restaurant name</label>
                    <input name="name" value="<?= e($data['name']) ?>" required>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input type="email" name="email" value="<?= e($data['email']) ?>" required>
                </div>
                <div class="field">
                    <label>Password</label>
                    <input type="password" name="password" minlength="8" required>
                    <span class="help-text">Use at least 8 characters with letters and numbers.</span>
                </div>
                <div class="field">
                    <label>Confirm password</label>
                    <input type="password" name="confirm_password" minlength="8" required>
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input name="phone" value="<?= e($data['phone']) ?>" required>
                </div>
                <div class="field">
                    <label>Location</label>
                    <input name="location" value="<?= e($data['location']) ?>" placeholder="Gulberg, Lahore" required>
                </div>
                <div class="field">
                    <label>Cuisine</label>
                    <input name="cuisine" value="<?= e($data['cuisine']) ?>" placeholder="Pakistani, Fast Food" required>
                </div>
                <div class="field">
                    <label>Image URL</label>
                    <input name="image_url" value="<?= e($data['image_url']) ?>" placeholder="https://...">
                </div>
                <div class="field">
                    <label>Opening hours</label>
                    <input name="opening_hours" value="<?= e($data['opening_hours']) ?>">
                </div>
                <div class="field">
                    <label>Delivery fee</label>
                    <input type="number" step="1" min="0" name="delivery_fee" value="<?= e($data['delivery_fee']) ?>">
                </div>
                <div class="field">
                    <label>Minimum order</label>
                    <input type="number" step="1" min="0" name="min_order" value="<?= e($data['min_order']) ?>">
                </div>
            </div>
            <div class="field" style="margin-top: 16px;">
                <label>Description</label>
                <textarea name="description"><?= e($data['description']) ?></textarea>
            </div>

            <div class="actions" style="margin-top: 20px;">
                <button class="btn btn-primary" type="submit">Submit for approval</button>
                <a class="btn btn-ghost" href="<?= url('seller/login.php') ?>">Restaurant login</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
