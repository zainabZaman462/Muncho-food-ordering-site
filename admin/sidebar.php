<?php
$adminCurrent = basename(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? 'dashboard.php'));
$activeFile = $active ?? $adminCurrent;
$adminName = $admin['name'] ?? 'Admin';
$adminInitial = strtoupper(substr($adminName, 0, 1));
$adminNoticeCount = isset($admin['id']) ? unread_notifications_count($pdo, 'admin', $admin['id']) : 0;

$adminGroups = [
    'Overview' => [
        ['dashboard.php', 'Dashboard', 'DB'],
        ['daybook.php', 'Daily Ops', 'DY'],
        ['daily_close.php', 'Daily Close', 'CL'],
        ['finance.php', 'Finance', 'FN'],
        ['reports.php', 'Reports', 'RP'],
    ],
    'Operations' => [
        ['orders.php', 'Orders', 'OR'],
        ['delivery_assign.php', 'Delivery Assign', 'DA'],
        ['payments.php', 'Payments', 'PY'],
        ['refunds.php', 'Refunds', 'RF'],
        ['restaurants.php', 'Restaurants', 'RS'],
        ['menu.php', 'Menu Items', 'MN'],
    ],
    'People' => [
        ['users.php', 'Customers', 'US'],
        ['riders.php', 'Riders', 'RD'],
        ['reviews.php', 'Reviews', 'RV'],
        ['support.php', 'Support', 'SP'],
        ['chat_monitor.php', 'Delivery Chat', 'CH'],
    ],
    'Growth' => [
        ['discounts.php', 'Discounts', 'DC'],
        ['notifications.php', 'Notifications', 'NT'],
        ['sms_logs.php', 'SMS Logs', 'SM'],
        ['email_logs.php', 'Email Logs', 'EM'],
        ['settings.php', 'Settings', 'ST'],
        ['activity.php', 'Security Logs', 'LG'],
    ],
];
?>
<aside class="side-nav admin-sidebar" data-admin-sidebar>
    <a class="admin-brand" href="<?= url('admin/dashboard.php') ?>">
        <span class="brand-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" role="img">
                <path d="M7 3h10a4 4 0 0 1 4 4v1H3V7a4 4 0 0 1 4-4Z"></path>
                <path d="M4 10h16l-1.2 8.2A3 3 0 0 1 15.8 21H8.2a3 3 0 0 1-3-2.8L4 10Z"></path>
                <path d="M9 14h6"></path>
            </svg>
        </span>
        <span>
            Muncho
            <small>Admin Portal</small>
        </span>
    </a>

    <nav aria-label="Admin navigation">
        <?php foreach ($adminGroups as $groupLabel => $links): ?>
            <div class="admin-nav-group">
                <span><?= e($groupLabel) ?></span>
                <?php foreach ($links as [$file, $label, $icon]): ?>
                    <a class="<?= $activeFile === $file ? 'active' : '' ?>" href="<?= url('admin/' . $file) ?>">
                        <i aria-hidden="true"><?= e($icon) ?></i>
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="admin-sidebar-card">
        <strong>Security</strong>
        <span>Protected by sessions, CSRF checks, and hashed passwords.</span>
    </div>
</aside>

<div class="admin-topbar">
    <button class="admin-menu-button" type="button" aria-label="Toggle admin menu" data-admin-menu>
        <span></span><span></span><span></span>
    </button>

    <form class="admin-global-search" action="<?= url('admin/orders.php') ?>" method="get">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="m21 21-4.3-4.3"></path>
            <circle cx="11" cy="11" r="7"></circle>
        </svg>
        <input name="q" placeholder="Search orders, customers, restaurants...">
    </form>

    <div class="admin-topbar-actions">
        <a class="admin-icon-button" href="<?= url('admin/notifications.php') ?>" aria-label="Admin notifications">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                <path d="M10 21h4"></path>
            </svg>
            <?php if ($adminNoticeCount): ?>
                <span><?= (int) $adminNoticeCount ?></span>
            <?php endif; ?>
        </a>

        <button class="theme-toggle admin-theme-toggle" type="button" aria-label="Toggle theme" data-theme-toggle>Light</button>

        <details class="admin-profile">
            <summary>
                <span><?= e($adminInitial) ?></span>
                <strong><?= e($adminName) ?></strong>
            </summary>
            <div>
                <a href="<?= url('admin/settings.php') ?>">Portal settings</a>
                <a href="<?= url('notifications.php') ?>">My notifications</a>
                <a href="<?= url('logout.php') ?>">Logout</a>
            </div>
        </details>
    </div>
</div>
