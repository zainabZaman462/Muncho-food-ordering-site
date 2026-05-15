<?php
require_once __DIR__ . '/includes/init.php';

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
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            $errors[] = 'Invalid customer email or password.';
        } elseif ($user['status'] !== 'active') {
            $errors[] = 'This customer account is blocked. Please contact support.';
        } else {
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            login_customer($user['id']);
            set_flash('success', 'Logged in successfully.');
            redirect('restaurants.php');
        }
    }
}

$page_title = 'Customer Login';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post" novalidate>
            <?= csrf_field() ?>
            <div class="section-header">
                <div>
                    <span class="eyebrow">Customer</span>
                    <h1>Login</h1>
                    <p>Welcome back. Save favorites, track orders, and checkout faster.</p>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="<?= e($email) ?>" required>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" required>
                </div>
            </div>

            <div class="actions" style="margin-top: 20px;">
                <button class="btn btn-primary" type="submit">Login</button>
                <a class="btn btn-ghost" href="<?= url('register.php') ?>">Create account</a>
                <a class="auth-help-link" href="<?= url('forgot_password.php') ?>">Forgot password?</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
