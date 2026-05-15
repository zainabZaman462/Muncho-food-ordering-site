<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($name === '' || $phone === '') {
            $errors[] = 'Name and phone are required.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?');
            $stmt->execute([$name, $phone, $user['id']]);
            set_flash('success', 'Profile updated.');
            redirect('profile.php');
        }
    }

    if ($action === 'password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';

        if (!password_verify($currentPassword, $user['password'])) {
            $errors[] = 'Current password is incorrect.';
        } elseif (strlen($newPassword) < 6) {
            $errors[] = 'New password must be at least 6 characters.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $user['id']]);
            set_flash('success', 'Password updated.');
            redirect('profile.php');
        }
    }

    if ($action === 'address_add') {
        $label = trim($_POST['label'] ?? 'Home') ?: 'Home';
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['address_phone'] ?? '');
        $addressLine = trim($_POST['address_line'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $area = trim($_POST['area'] ?? '');
        $latitude = trim($_POST['latitude'] ?? '');
        $longitude = trim($_POST['longitude'] ?? '');

        if ($fullName === '' || $phone === '' || $addressLine === '' || $city === '' || $area === '') {
            $errors[] = 'All address fields are required.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM addresses WHERE user_id = ?');
            $stmt->execute([$user['id']]);
            $isDefault = (int) $stmt->fetchColumn() === 0 ? 1 : 0;

            $stmt = $pdo->prepare(
                'INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, latitude, longitude, is_default)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $user['id'],
                $label,
                $fullName,
                $phone,
                $addressLine,
                $city,
                $area,
                $latitude !== '' ? (float) $latitude : null,
                $longitude !== '' ? (float) $longitude : null,
                $isDefault,
            ]);
            set_flash('success', 'Address saved.');
            redirect('profile.php');
        }
    }

    if ($action === 'address_default') {
        $addressId = (int) ($_POST['address_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id FROM addresses WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$addressId, $user['id']]);
        if (!$stmt->fetch()) {
            set_flash('error', 'Address not found.');
            redirect('profile.php');
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE addresses SET is_default = 0 WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        $stmt = $pdo->prepare('UPDATE addresses SET is_default = 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([$addressId, $user['id']]);
        $pdo->commit();
        set_flash('success', 'Default address updated.');
        redirect('profile.php');
    }

    if ($action === 'address_delete') {
        $addressId = (int) ($_POST['address_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT is_default FROM addresses WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$addressId, $user['id']]);
        $deletedAddress = $stmt->fetch();

        $stmt = $pdo->prepare('DELETE FROM addresses WHERE id = ? AND user_id = ?');
        $stmt->execute([$addressId, $user['id']]);

        if ($deletedAddress && $deletedAddress['is_default']) {
            $stmt = $pdo->prepare(
                'UPDATE addresses
                 SET is_default = 1
                 WHERE user_id = ?
                 ORDER BY created_at DESC
                 LIMIT 1'
            );
            $stmt->execute([$user['id']]);
        }

        set_flash('success', 'Address deleted.');
        redirect('profile.php');
    }
}

$stmt = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC');
$stmt->execute([$user['id']]);
$addresses = $stmt->fetchAll();

$page_title = 'Profile';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Profile</span>
                <h1>Manage your account</h1>
                <p>Update personal details, password, and saved delivery addresses.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="profile">
                <h2>Personal details</h2>
                <div class="field">
                    <label>Name</label>
                    <input name="name" value="<?= e($user['name']) ?>" required>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input value="<?= e($user['email']) ?>" disabled>
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input name="phone" value="<?= e($user['phone']) ?>" required>
                </div>
                <button class="btn btn-primary" type="submit">Save profile</button>
            </form>

            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <h2>Change password</h2>
                <div class="field">
                    <label>Current password</label>
                    <input type="password" name="current_password" required>
                </div>
                <div class="field">
                    <label>New password</label>
                    <input type="password" name="new_password" minlength="6" required>
                </div>
                <button class="btn btn-secondary" type="submit">Update password</button>
            </form>
        </div>

        <div class="grid grid-2" style="margin-top: 22px;">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="address_add">
                <h2>Add delivery address</h2>
                <div class="form-grid two">
                    <div class="field">
                        <label>Label</label>
                        <input name="label" placeholder="Home">
                    </div>
                    <div class="field">
                        <label>Full name</label>
                        <input name="full_name" value="<?= e($user['name']) ?>" required>
                    </div>
                    <div class="field">
                        <label>Phone</label>
                        <input name="address_phone" value="<?= e($user['phone']) ?>" required>
                    </div>
                    <div class="field">
                        <label>City</label>
                        <input name="city" placeholder="Lahore" required>
                    </div>
                    <div class="field">
                        <label>Area</label>
                        <input name="area" placeholder="Gulberg" required>
                    </div>
                    <div class="field">
                        <label>Address line</label>
                        <input name="address_line" required>
                    </div>
                    <div class="field">
                        <label>Latitude</label>
                        <input name="latitude" placeholder="31.5204">
                    </div>
                    <div class="field">
                        <label>Longitude</label>
                        <input name="longitude" placeholder="74.3587">
                    </div>
                </div>
                <div class="map-panel mini-map" data-map-picker>
                    <span class="map-pin customer-pin" style="left: 54%; top: 50%;">Pin</span>
                </div>
                <button class="btn btn-primary" type="submit">Save address</button>
            </form>

            <div class="card card-body">
                <h2>Saved addresses</h2>
                <?php if (!$addresses): ?>
                    <p class="help-text">No addresses saved yet.</p>
                <?php endif; ?>
                <?php foreach ($addresses as $address): ?>
                    <div class="order-row">
                        <div>
                            <span class="badge <?= $address['is_default'] ? 'badge-success' : '' ?>"><?= e($address['label']) ?></span>
                        </div>
                        <div>
                            <strong><?= e($address['full_name']) ?></strong>
                            <p><?= e($address['address_line'] . ', ' . $address['area'] . ', ' . $address['city']) ?></p>
                            <?php if (!empty($address['latitude']) && !empty($address['longitude'])): ?>
                                <p class="help-text">Location pin: <?= e($address['latitude']) ?>, <?= e($address['longitude']) ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="actions">
                            <?php if (!$address['is_default']): ?>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="address_default">
                                    <input type="hidden" name="address_id" value="<?= (int) $address['id'] ?>">
                                    <button class="btn btn-ghost btn-small" type="submit">Set default</button>
                                </form>
                            <?php endif; ?>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="address_delete">
                                <input type="hidden" name="address_id" value="<?= (int) $address['id'] ?>">
                                <button class="btn btn-danger btn-small" type="submit" data-confirm="Delete this address?">Delete</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
