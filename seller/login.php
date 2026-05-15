<?php
require_once __DIR__ . '/../includes/init.php';

$errors = [];
$email = '';

if (is_post()) {
    verify_csrf();
    $email = normalized_email($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'Please enter a valid email and password.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT * FROM restaurants WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $restaurant = $stmt->fetch();

        if (!$restaurant || !password_verify($password, $restaurant['password'])) {
            $errors[] = 'Invalid restaurant email or password.';
        } elseif ($restaurant['status'] === 'pending') {
            $errors[] = 'Your restaurant is waiting for admin approval.';
        } elseif ($restaurant['status'] === 'rejected') {
            $errors[] = 'Your restaurant registration was rejected. Contact admin for help.';
        } elseif ($restaurant['status'] !== 'approved') {
            $errors[] = 'Your restaurant account is not active. Please contact admin.';
        } else {
            if (password_needs_rehash($restaurant['password'], PASSWORD_DEFAULT)) {
                $stmt = $pdo->prepare('UPDATE restaurants SET password = ? WHERE id = ?');
                $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $restaurant['id']]);
            }
            login_seller($restaurant['id']);
            set_flash('success', 'Restaurant login successful.');
            redirect('seller/dashboard.php');
        }
    }
}

$page_title = 'Restaurant Login';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post" novalidate>
            <?= csrf_field() ?>
            <div class="section-header">
                <div>
                    <span class="eyebrow">Restaurant</span>
                    <h1>Seller login</h1>
                    <p>Sign in to manage orders, menus, availability, promotions, and customer reviews.</p>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="field">
                    <label>Email</label>
                    <input type="email" name="email" value="<?= e($email) ?>" required>
                </div>
                <div class="field">
                    <label>Password</label>
                    <input type="password" name="password" required>
                </div>
            </div>
            <div class="actions" style="margin-top: 20px;">
                <button class="btn btn-primary" type="submit">Login</button>
                <a class="btn btn-ghost" href="<?= url('seller/register.php') ?>">Register restaurant</a>
                <a class="auth-help-link" href="<?= url('forgot_password.php?type=seller') ?>">Forgot password?</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
