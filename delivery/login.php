<?php
require_once __DIR__ . '/../includes/init.php';

if (rider($pdo)) {
    redirect('delivery/dashboard.php');
}

$errors = [];

if (is_post()) {
    verify_csrf();
    $email = normalized_email($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM delivery_riders WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $riderAccount = $stmt->fetch();

    if (!$riderAccount || !password_verify($password, $riderAccount['password'])) {
        $errors[] = 'Invalid rider email or password.';
    } elseif ($riderAccount['status'] !== 'approved') {
        $errors[] = 'Your rider account is not approved yet.';
    } else {
        login_rider($riderAccount['id']);
        set_flash('success', 'Welcome back, ' . $riderAccount['full_name'] . '.');
        redirect('delivery/dashboard.php');
    }
}

$page_title = 'Rider Login';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-shell">
    <div class="auth-card">
        <span class="eyebrow">Delivery Portal</span>
        <h1>Rider login</h1>
        <p>View assignments, update delivery progress, upload proof, and track earnings.</p>

        <?php if ($errors): ?>
            <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form class="form-grid" method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label>Email</label>
                <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required>
            </div>
            <div class="field">
                <label>Password</label>
                <input type="password" name="password" required>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Login</button>
        </form>
        <div class="auth-card-links">
            <p class="auth-switch">New rider? <a href="<?= url('delivery/register.php') ?>">Create account</a></p>
            <a class="auth-home-link" href="<?= url('index.php') ?>">Back to Muncho website</a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
