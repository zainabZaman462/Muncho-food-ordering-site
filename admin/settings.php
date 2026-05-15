<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

$defaults = [
    'site_logo' => 'Muncho',
    'business_city' => 'Lahore',
    'currency_label' => 'Rs.',
    'commission_percent' => '12',
    'tax_percent' => '5',
    'default_delivery_charge' => '120',
    'default_min_order' => '300',
    'rider_delivery_fee' => '150',
    'refund_window_hours' => '24',
    'daily_close_time' => '23:59',
    'support_phone' => '042-0000000',
    'support_whatsapp' => '03000000000',
    'support_email' => 'support@muncho.test',
    'cod_collection_policy' => 'Riders submit COD cash before daily close.',
    'refund_policy' => 'Refund requests are reviewed by admin after checking order, payment, and delivery status.',
    'terms_text' => 'Orders are confirmed by restaurants and paid through available Muncho payment methods.',
    'privacy_text' => 'Muncho stores customer, restaurant, order, rider, payment, and support information to operate the platform.',
];

$numericRules = [
    'commission_percent' => [0, 60],
    'tax_percent' => [0, 30],
    'default_delivery_charge' => [0, 5000],
    'default_min_order' => [0, 50000],
    'rider_delivery_fee' => [0, 5000],
    'refund_window_hours' => [0, 720],
];

$settings = $defaults;
$rows = $pdo->query('SELECT setting_key, setting_value FROM platform_settings')->fetchAll();
foreach ($rows as $row) {
    if (array_key_exists($row['setting_key'], $settings)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $newSettings = [];

    foreach ($defaults as $key => $fallback) {
        $value = trim($_POST[$key] ?? $fallback);
        if (array_key_exists($key, $numericRules)) {
            [$min, $max] = $numericRules[$key];
            $number = (float) $value;
            if ($value === '' || $number < $min || $number > $max) {
                $errors[] = ucwords(str_replace('_', ' ', $key)) . ' must be between ' . $min . ' and ' . $max . '.';
            }
            $value = (string) $number;
        }
        $newSettings[$key] = $value;
    }

    if (!filter_var($newSettings['support_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Support email must be valid.';
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $newSettings['daily_close_time'])) {
        $errors[] = 'Daily close time must be in HH:MM format.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO platform_settings (setting_key, setting_value)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($newSettings as $key => $value) {
            $stmt->execute([$key, $value]);
        }
        set_flash('success', 'Business settings saved.');
        redirect('admin/settings.php');
    }

    $settings = array_merge($settings, $newSettings);
}

$page_title = 'Business Settings';
require_once __DIR__ . '/../includes/header.php';
$active = 'settings.php';
?>

<section class="container dashboard-shell admin-dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Business Settings</span>
                <h1>Business settings</h1>
                <p>Control Muncho's commission, tax, delivery fees, refund rules, daily close time, and support policies.</p>
            </div>
            <div class="admin-header-actions">
                <a class="btn btn-ghost" href="<?= url('admin/finance.php') ?>">Finance</a>
                <a class="btn btn-primary" href="<?= url('admin/daily_close.php') ?>">Daily close</a>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="admin-stat-grid compact settings-preview-grid">
            <div class="card stat-card admin-stat-card"><span>Commission</span><strong><?= e($settings['commission_percent']) ?>%</strong><small>Used in finance and seller payable estimates</small></div>
            <div class="card stat-card admin-stat-card"><span>Tax estimate</span><strong><?= e($settings['tax_percent']) ?>%</strong><small>Used in finance and daily close</small></div>
            <div class="card stat-card admin-stat-card"><span>Rider fee</span><strong><?= format_money($settings['rider_delivery_fee']) ?></strong><small>Used when admin assigns riders</small></div>
            <div class="card stat-card admin-stat-card"><span>Refund window</span><strong><?= (int) $settings['refund_window_hours'] ?>h</strong><small>Policy shown for admin review</small></div>
        </div>

        <form class="settings-form" method="post">
            <?= csrf_field() ?>

            <article class="card card-body settings-section-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Money rules</h2>
                        <p>These values drive finance, seller payable, rider payout, and daily close calculations.</p>
                    </div>
                </div>
                <div class="form-grid three">
                    <div class="field">
                        <label>Commission percentage</label>
                        <input type="number" step="0.1" min="0" max="60" name="commission_percent" value="<?= e($settings['commission_percent']) ?>">
                    </div>
                    <div class="field">
                        <label>Tax percentage</label>
                        <input type="number" step="0.1" min="0" max="30" name="tax_percent" value="<?= e($settings['tax_percent']) ?>">
                    </div>
                    <div class="field">
                        <label>Rider delivery fee</label>
                        <input type="number" step="1" min="0" max="5000" name="rider_delivery_fee" value="<?= e($settings['rider_delivery_fee']) ?>">
                    </div>
                    <div class="field">
                        <label>Default restaurant delivery charge</label>
                        <input type="number" step="1" min="0" max="5000" name="default_delivery_charge" value="<?= e($settings['default_delivery_charge']) ?>">
                    </div>
                    <div class="field">
                        <label>Default minimum order</label>
                        <input type="number" step="1" min="0" max="50000" name="default_min_order" value="<?= e($settings['default_min_order']) ?>">
                    </div>
                    <div class="field">
                        <label>Currency label</label>
                        <input name="currency_label" maxlength="10" value="<?= e($settings['currency_label']) ?>">
                    </div>
                </div>
            </article>

            <article class="card card-body settings-section-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Operations rules</h2>
                        <p>Set the daily operating policy used by admin close, refunds, and COD review.</p>
                    </div>
                </div>
                <div class="form-grid two">
                    <div class="field">
                        <label>Daily close time</label>
                        <input type="time" name="daily_close_time" value="<?= e($settings['daily_close_time']) ?>">
                    </div>
                    <div class="field">
                        <label>Refund window hours</label>
                        <input type="number" step="1" min="0" max="720" name="refund_window_hours" value="<?= e($settings['refund_window_hours']) ?>">
                    </div>
                    <div class="field">
                        <label>Business city</label>
                        <input name="business_city" value="<?= e($settings['business_city']) ?>">
                    </div>
                    <div class="field">
                        <label>Brand text</label>
                        <input name="site_logo" value="<?= e($settings['site_logo']) ?>">
                    </div>
                </div>
                <div class="field">
                    <label>COD collection policy</label>
                    <textarea name="cod_collection_policy"><?= e($settings['cod_collection_policy']) ?></textarea>
                </div>
                <div class="field">
                    <label>Refund policy</label>
                    <textarea name="refund_policy"><?= e($settings['refund_policy']) ?></textarea>
                </div>
            </article>

            <article class="card card-body settings-section-card">
                <div class="admin-card-title">
                    <div>
                        <h2>Support and legal text</h2>
                        <p>Customer-facing contact and policy values for a real operating portal.</p>
                    </div>
                </div>
                <div class="form-grid three">
                    <div class="field">
                        <label>Support phone</label>
                        <input name="support_phone" value="<?= e($settings['support_phone']) ?>">
                    </div>
                    <div class="field">
                        <label>Support WhatsApp</label>
                        <input name="support_whatsapp" value="<?= e($settings['support_whatsapp']) ?>">
                    </div>
                    <div class="field">
                        <label>Support email</label>
                        <input type="email" name="support_email" value="<?= e($settings['support_email']) ?>">
                    </div>
                </div>
                <div class="field">
                    <label>Terms and conditions</label>
                    <textarea name="terms_text"><?= e($settings['terms_text']) ?></textarea>
                </div>
                <div class="field">
                    <label>Privacy policy</label>
                    <textarea name="privacy_text"><?= e($settings['privacy_text']) ?></textarea>
                </div>
            </article>

            <div class="settings-save-bar">
                <button class="btn btn-primary" type="submit">Save business settings</button>
                <a class="btn btn-ghost" href="<?= url('admin/settings.php') ?>">Reset changes</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
