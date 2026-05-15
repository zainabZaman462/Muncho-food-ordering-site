<?php
require_once __DIR__ . '/includes/init.php';

$token = $_POST['token'] ?? $_GET['token'] ?? '';
$token = trim((string) $token);
$errors = [];
$reset = null;

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare(
        'SELECT *
         FROM password_resets
         WHERE token_hash = ?
           AND used_at IS NULL
           AND expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    $reset = $stmt->fetch() ?: null;
}

if (!$reset && $token !== '') {
    $errors[] = 'This reset link is invalid or expired.';
}

if (is_post()) {
    verify_csrf();

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!$reset) {
        $errors[] = 'Please request a new password reset link.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }
    foreach (validate_password_strength($password) as $passwordError) {
        $errors[] = $passwordError;
    }

    if (!$errors) {
        $table = match ($reset['account_type']) {
            'seller' => 'restaurants',
            'admin' => 'admins',
            default => 'users',
        };

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("UPDATE {$table} SET password = ? WHERE id = ?");
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $reset['account_id']]);

            $stmt = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?');
            $stmt->execute([$reset['id']]);

            $stmt = $pdo->prepare(
                'DELETE FROM password_resets
                 WHERE account_type = ? AND account_id = ? AND id <> ?'
            );
            $stmt->execute([$reset['account_type'], $reset['account_id'], $reset['id']]);

            $pdo->commit();

            set_flash('success', 'Password updated successfully. Please login with your new password.');
            redirect(login_path_for_account_type($reset['account_type']));
        } catch (Exception $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Password reset failed. Please try again.';
        }
    }
}

$page_title = 'Reset Password';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">

            <div class="section-header">
                <div>
                    <span class="eyebrow">Account Recovery</span>
                    <h1>Reset password</h1>
                    <p>Create a new secure password for your Muncho account.</p>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="alert badge-danger"><?= e(implode(' ', array_unique($errors))) ?></div>
            <?php endif; ?>

            <?php if ($reset): ?>
                <div class="form-grid two">
                    <div class="field">
                        <label for="password">New password</label>
                        <input id="password" type="password" name="password" minlength="8" required>
                        <span class="help-text">Use at least 8 characters with letters and numbers.</span>
                    </div>
                    <div class="field">
                        <label for="confirm_password">Confirm password</label>
                        <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>
                    </div>
                </div>

                <div class="actions" style="margin-top: 20px;">
                    <button class="btn btn-primary" type="submit">Update password</button>
                    <a class="btn btn-ghost" href="<?= url(login_path_for_account_type($reset['account_type'])) ?>">Back to login</a>
                </div>
            <?php else: ?>
                <div class="empty-state card">
                    <p>Please request a new password reset link.</p>
                    <a class="btn btn-primary" href="<?= url('forgot_password.php') ?>">Request reset link</a>
                </div>
            <?php endif; ?>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
