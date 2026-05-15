<?php
require_once __DIR__ . '/../includes/init.php';

$rider = require_rider($pdo);
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = clean_phone($_POST['phone'] ?? '');
        $cnic = trim($_POST['cnic'] ?? '');
        $vehicleType = trim($_POST['vehicle_type'] ?? '');
        $vehicleNumber = strtoupper(trim($_POST['vehicle_number'] ?? ''));
        $city = trim($_POST['city'] ?? '');
        $availability = ($_POST['availability_status'] ?? 'Offline') === 'Online' ? 'Online' : 'Offline';
        $lat = trim($_POST['current_lat'] ?? '');
        $long = trim($_POST['current_long'] ?? '');

        if ($fullName === '' || $phone === '' || $cnic === '' || $vehicleType === '' || $vehicleNumber === '' || $city === '') {
            $errors[] = 'Please complete all profile fields.';
        } else {
            $stmt = $pdo->prepare(
                'UPDATE delivery_riders
                 SET full_name = ?, phone = ?, cnic = ?, vehicle_type = ?, vehicle_number = ?, city = ?, availability_status = ?, current_lat = ?, current_long = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $fullName,
                $phone,
                $cnic,
                $vehicleType,
                $vehicleNumber,
                $city,
                $availability,
                $lat !== '' ? (float) $lat : null,
                $long !== '' ? (float) $long : null,
                $rider['id'],
            ]);
            set_flash('success', 'Rider profile updated.');
            redirect('delivery/profile.php');
        }
    }

    if ($action === 'password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';

        if (!password_verify($currentPassword, $rider['password'])) {
            $errors[] = 'Current password is incorrect.';
        } else {
            $passwordErrors = validate_password_strength($newPassword);
            if ($passwordErrors) {
                $errors = array_merge($errors, $passwordErrors);
            } else {
                $stmt = $pdo->prepare('UPDATE delivery_riders SET password = ? WHERE id = ?');
                $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $rider['id']]);
                set_flash('success', 'Password updated.');
                redirect('delivery/profile.php');
            }
        }
    }
}

$rider = rider($pdo);
$page_title = 'Rider Profile';
require_once __DIR__ . '/../includes/header.php';
$active = 'profile.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Profile</span>
                <h1>Rider profile</h1>
                <p>Update delivery identity, vehicle information, availability, and simulated live coordinates.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="profile">
                <h2>Delivery details</h2>
                <div class="form-grid two">
                    <div class="field">
                        <label>Full name</label>
                        <input name="full_name" value="<?= e($rider['full_name']) ?>" required>
                    </div>
                    <div class="field">
                        <label>Email</label>
                        <input value="<?= e($rider['email']) ?>" disabled>
                    </div>
                    <div class="field">
                        <label>Phone</label>
                        <input name="phone" value="<?= e($rider['phone']) ?>" required>
                    </div>
                    <div class="field">
                        <label>CNIC</label>
                        <input name="cnic" value="<?= e($rider['cnic']) ?>" required>
                    </div>
                    <div class="field">
                        <label>Vehicle type</label>
                        <select name="vehicle_type" required>
                            <?php foreach (['Bike', 'Car', 'Rickshaw', 'Van'] as $option): ?>
                                <option value="<?= e($option) ?>" <?= $rider['vehicle_type'] === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Vehicle number</label>
                        <input name="vehicle_number" value="<?= e($rider['vehicle_number']) ?>" required>
                    </div>
                    <div class="field">
                        <label>City</label>
                        <input name="city" value="<?= e($rider['city']) ?>" required>
                    </div>
                    <div class="field">
                        <label>Availability</label>
                        <select name="availability_status">
                            <option value="Online" <?= $rider['availability_status'] === 'Online' ? 'selected' : '' ?>>Online</option>
                            <option value="Offline" <?= $rider['availability_status'] === 'Offline' ? 'selected' : '' ?>>Offline</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Current latitude</label>
                        <input name="current_lat" value="<?= e($rider['current_lat']) ?>" placeholder="31.5204">
                    </div>
                    <div class="field">
                        <label>Current longitude</label>
                        <input name="current_long" value="<?= e($rider['current_long']) ?>" placeholder="74.3587">
                    </div>
                </div>
                <div class="map-panel mini-map" data-map-picker>
                    <span class="map-pin rider-pin" style="left: 46%; top: 46%;">Rider</span>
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
                    <input type="password" name="new_password" minlength="8" required>
                </div>
                <button class="btn btn-secondary" type="submit">Update password</button>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
