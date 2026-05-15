<?php
require_once __DIR__ . '/../includes/init.php';

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS admin_login_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NULL,
        email VARCHAR(150) NOT NULL,
        ip_address VARCHAR(64) NULL,
        user_agent VARCHAR(255) NULL,
        success TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_admin_login_logs_created (created_at),
        INDEX idx_admin_login_logs_email (email)
    ) ENGINE=InnoDB"
);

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
        $stmt = $pdo->prepare('SELECT * FROM admins WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($password, $admin['password'])) {
            $stmt = $pdo->prepare('INSERT INTO admin_login_logs (admin_id, email, ip_address, user_agent, success) VALUES (?, ?, ?, ?, 0)');
            $stmt->execute([$admin['id'] ?? null, $email, $_SERVER['REMOTE_ADDR'] ?? null, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
            $errors[] = 'Invalid admin email or password.';
        } else {
            if (password_needs_rehash($admin['password'], PASSWORD_DEFAULT)) {
                $stmt = $pdo->prepare('UPDATE admins SET password = ? WHERE id = ?');
                $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
            }
            $stmt = $pdo->prepare('INSERT INTO admin_login_logs (admin_id, email, ip_address, user_agent, success) VALUES (?, ?, ?, ?, 1)');
            $stmt->execute([$admin['id'], $email, $_SERVER['REMOTE_ADDR'] ?? null, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
            login_admin($admin['id']);
            set_flash('success', 'Admin login successful.');
            redirect('admin/dashboard.php');
        }
    }
}

$page_title = 'Admin Login';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post">
            <?= csrf_field() ?>
            <div class="section-header">
                <div>
                    <span class="eyebrow">Admin</span>
                    <h1>Admin login</h1>
                    <p>Sign in to monitor orders, restaurants, users, payments, and platform health.</p>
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
                <a class="auth-help-link" href="<?= url('forgot_password.php?type=admin') ?>">Forgot password?</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
