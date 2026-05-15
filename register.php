<?php
require_once __DIR__ . '/includes/init.php';

$errors = [];
$name = $email = $phone = $addressLine = $city = $area = '';

if (is_post()) {
    verify_csrf();

    $name = trim($_POST['name'] ?? '');
    $email = normalized_email($_POST['email'] ?? '');
    $phone = clean_phone($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $addressLine = trim($_POST['address_line'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $area = trim($_POST['area'] ?? '');

    if ($name === '' || $email === '' || $phone === '' || $password === '') {
        $errors[] = 'Name, email, phone, and password are required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }
    foreach (validate_password_strength($password) as $passwordError) {
        $errors[] = $passwordError;
    }
    if (strlen($phone) < 8) {
        $errors[] = 'Please enter a valid phone number.';
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $errors[] = 'An account with this email already exists.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO users (name, email, phone, password) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();

            if ($addressLine !== '' && $city !== '' && $area !== '') {
                $stmt = $pdo->prepare(
                    'INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, is_default)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
                );
                $stmt->execute([$userId, 'Home', $name, $phone, $addressLine, $city, $area]);
            }

            $pdo->commit();
            send_muncho_email($pdo, $email, 'customer', $userId, 'Welcome to Muncho', 'Your Muncho customer account has been created successfully.');
            login_customer($userId);
            set_flash('success', 'Welcome to Muncho. Your account is ready.');
            redirect('index.php');
        } catch (Exception $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Registration failed. Please try again.';
        }
    }
}

$page_title = 'Customer Registration';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post" novalidate>
            <?= csrf_field() ?>
            <div class="section-header">
                <div>
                    <span class="eyebrow">Customer</span>
                    <h1>Create account</h1>
                    <p>Order from multiple restaurants, save addresses, and track your meals.</p>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="alert badge-danger">
                    <?= e(implode(' ', $errors)) ?>
                </div>
            <?php endif; ?>

            <div class="form-grid two">
                <div class="field">
                    <label for="name">Full name</label>
                    <input id="name" name="name" value="<?= e($name) ?>" required>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="<?= e($email) ?>" required>
                </div>
                <div class="field">
                    <label for="phone">Phone</label>
                    <input id="phone" name="phone" value="<?= e($phone) ?>" required>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" minlength="8" required>
                    <span class="help-text">Use at least 8 characters with letters and numbers.</span>
                </div>
                <div class="field">
                    <label for="confirm_password">Confirm password</label>
                    <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>
                </div>
                <div class="field">
                    <label for="address_line">Delivery address</label>
                    <input id="address_line" name="address_line" value="<?= e($addressLine) ?>" placeholder="House, street, block">
                </div>
                <div class="field">
                    <label for="city">City</label>
                    <input id="city" name="city" value="<?= e($city) ?>" placeholder="Lahore">
                </div>
                <div class="field">
                    <label for="area">Area</label>
                    <input id="area" name="area" value="<?= e($area) ?>" placeholder="Gulberg">
                </div>
            </div>

            <div class="actions" style="margin-top: 20px;">
                <button class="btn btn-primary" type="submit">Create account</button>
                <a class="btn btn-ghost" href="<?= url('login.php') ?>">Already have an account</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
