<?php
require_once __DIR__ . '/../includes/init.php';

if (rider($pdo)) {
    redirect('delivery/dashboard.php');
}

$errors = [];

if (is_post()) {
    verify_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $email = normalized_email($_POST['email'] ?? '');
    $phone = clean_phone($_POST['phone'] ?? '');
    $cnic = trim($_POST['cnic'] ?? '');
    $vehicleType = trim($_POST['vehicle_type'] ?? '');
    $vehicleNumber = strtoupper(trim($_POST['vehicle_number'] ?? ''));
    $city = trim($_POST['city'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($fullName === '' || $email === '' || $phone === '' || $cnic === '' || $vehicleType === '' || $vehicleNumber === '' || $city === '') {
        $errors[] = 'Please complete all rider registration fields.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($phone) < 8) {
        $errors[] = 'Please enter a valid phone number.';
    }
    $errors = array_merge($errors, validate_password_strength($password));

    $stmt = $pdo->prepare('SELECT id FROM delivery_riders WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        $errors[] = 'A rider account already exists with this email.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO delivery_riders (full_name, email, phone, cnic, vehicle_type, vehicle_number, city, password, availability_status, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $fullName,
            $email,
            $phone,
            $cnic,
            $vehicleType,
            $vehicleNumber,
            $city,
            password_hash($password, PASSWORD_DEFAULT),
            'Offline',
            'approved',
        ]);
        $riderId = (int) $pdo->lastInsertId();
        send_muncho_email($pdo, $email, 'rider', $riderId, 'Welcome to Muncho Delivery', 'Your Muncho rider account is ready. Login to start accepting assigned orders.');
        set_flash('success', 'Rider account created. Please login.');
        redirect('delivery/login.php');
    }
}

$page_title = 'Rider Registration';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-shell">
    <div class="auth-card">
        <span class="eyebrow">Delivery Partner</span>
        <h1>Create rider account</h1>
        <p>Register as a Muncho rider and manage assigned deliveries from your own portal.</p>

        <?php if ($errors): ?>
            <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form class="form-grid" method="post">
            <?= csrf_field() ?>
            <div class="form-grid two">
                <div class="field">
                    <label>Full name</label>
                    <input name="full_name" value="<?= e($_POST['full_name'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input name="phone" value="<?= e($_POST['phone'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label>CNIC</label>
                    <input name="cnic" value="<?= e($_POST['cnic'] ?? '') ?>" placeholder="35202-0000000-0" required>
                </div>
                <div class="field">
                    <label>Vehicle type</label>
                    <select name="vehicle_type" required>
                        <?php foreach (['Bike', 'Car', 'Rickshaw', 'Van'] as $option): ?>
                            <option value="<?= e($option) ?>" <?= ($_POST['vehicle_type'] ?? '') === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Vehicle number</label>
                    <input name="vehicle_number" value="<?= e($_POST['vehicle_number'] ?? '') ?>" required>
                </div>
                <div class="field">
                    <label>City</label>
                    <input name="city" value="<?= e($_POST['city'] ?? '') ?>" placeholder="Lahore" required>
                </div>
                <div class="field">
                    <label>Password</label>
                    <input type="password" name="password" minlength="8" required>
                </div>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Create rider account</button>
        </form>
        <div class="auth-card-links">
            <p class="auth-switch">Already registered? <a href="<?= url('delivery/login.php') ?>">Login as rider</a></p>
            <a class="auth-home-link" href="<?= url('index.php') ?>">Back to Muncho website</a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
