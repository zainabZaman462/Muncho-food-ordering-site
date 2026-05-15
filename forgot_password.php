<?php
require_once __DIR__ . '/includes/init.php';

$accountTypes = [
    'customer' => [
        'label' => 'Customer',
        'table' => 'users',
        'status_sql' => "status = 'active'",
    ],
    'seller' => [
        'label' => 'Restaurant',
        'table' => 'restaurants',
        'status_sql' => "status IN ('approved', 'pending')",
    ],
    'admin' => [
        'label' => 'Admin',
        'table' => 'admins',
        'status_sql' => '1 = 1',
    ],
];

$selectedType = $_GET['type'] ?? 'customer';
if (!isset($accountTypes[$selectedType])) {
    $selectedType = 'customer';
}

$email = '';
$errors = [];
$success = '';
$demoResetUrl = '';

if (is_post()) {
    verify_csrf();

    $selectedType = $_POST['account_type'] ?? 'customer';
    if (!isset($accountTypes[$selectedType])) {
        $selectedType = 'customer';
    }

    $email = normalized_email($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (!$errors) {
        $config = $accountTypes[$selectedType];
        $stmt = $pdo->prepare("SELECT id, email FROM {$config['table']} WHERE email = ? AND {$config['status_sql']} LIMIT 1");
        $stmt->execute([$email]);
        $account = $stmt->fetch();

        if ($account) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $stmt = $pdo->prepare(
                'DELETE FROM password_resets
                 WHERE account_type = ? AND account_id = ? AND used_at IS NULL'
            );
            $stmt->execute([$selectedType, $account['id']]);

            $stmt = $pdo->prepare(
                'INSERT INTO password_resets (account_type, account_id, email, token_hash, expires_at)
                 VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
            );
            $stmt->execute([$selectedType, $account['id'], $account['email'], $tokenHash]);

            $demoResetUrl = url('reset_password.php?token=' . urlencode($token));
        }

        $success = 'If the account exists, a password reset link has been prepared. Reset links expire after 30 minutes.';
    }
}

$page_title = 'Forgot Password';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post" novalidate>
            <?= csrf_field() ?>
            <div class="section-header">
                <div>
                    <span class="eyebrow">Account Recovery</span>
                    <h1>Forgot password</h1>
                    <p>Choose your account type and enter your registered email address.</p>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert badge-success"><?= e($success) ?></div>
            <?php endif; ?>

            <?php if ($demoResetUrl): ?>
                <div class="reset-demo-link">
                    <strong>Reset link prepared</strong>
                    <p>Email delivery is not configured locally, so the secure reset link is shown here.</p>
                    <a class="btn btn-primary btn-small" href="<?= e($demoResetUrl) ?>">Open reset page</a>
                </div>
            <?php endif; ?>

            <div class="form-grid two">
                <div class="field">
                    <label for="account_type">Account type</label>
                    <select id="account_type" name="account_type" required>
                        <?php foreach ($accountTypes as $key => $config): ?>
                            <option value="<?= e($key) ?>" <?= $selectedType === $key ? 'selected' : '' ?>><?= e($config['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="<?= e($email) ?>" required>
                </div>
            </div>

            <div class="actions" style="margin-top: 20px;">
                <button class="btn btn-primary" type="submit">Prepare reset link</button>
                <a class="btn btn-ghost" href="<?= url(login_path_for_account_type($selectedType)) ?>">Back to login</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
