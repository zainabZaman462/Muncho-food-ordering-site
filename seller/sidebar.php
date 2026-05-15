<?php
$sellerCurrent = basename(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? 'dashboard.php'));
$activeFile = $active ?? $sellerCurrent;
$sellerName = $restaurant['name'] ?? 'Restaurant';
$sellerInitial = strtoupper(substr($sellerName, 0, 1));
$sellerNoticeCount = isset($restaurant['id']) ? unread_notifications_count($pdo, 'seller', $restaurant['id']) : 0;

$sellerGroups = [
    'Overview' => [
        ['dashboard.php', 'Dashboard', 'DB'],
        ['earnings.php', 'Earnings', 'ER'],
        ['reports.php', 'Reports', 'RP'],
    ],
    'Operations' => [
        ['orders.php', 'Orders', 'OR'],
        ['menu.php', 'Menu Items', 'MN'],
        ['availability.php', 'Availability', 'AV'],
        ['refunds.php', 'Refunds', 'RF'],
        ['promotions.php', 'Promotions', 'PR'],
    ],
    'Restaurant' => [
        ['restaurant.php', 'Profile', 'PF'],
        ['reviews.php', 'Reviews', 'RV'],
        ['notifications.php', 'Notifications', 'NT'],
        ['support.php', 'Support', 'SP'],
    ],
];
?>
<aside class="side-nav admin-sidebar seller-sidebar" data-admin-sidebar>
    <a class="admin-brand seller-brand" href="<?= url('seller/dashboard.php') ?>">
        <span class="brand-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" role="img">
                <path d="M7 3h10a4 4 0 0 1 4 4v1H3V7a4 4 0 0 1 4-4Z"></path>
                <path d="M4 10h16l-1.2 8.2A3 3 0 0 1 15.8 21H8.2a3 3 0 0 1-3-2.8L4 10Z"></path>
                <path d="M9 14h6"></path>
            </svg>
        </span>
        <span>
            Muncho
            <small>Seller Portal</small>
        </span>
    </a>

    <nav aria-label="Seller navigation">
        <?php foreach ($sellerGroups as $groupLabel => $links): ?>
            <div class="admin-nav-group">
                <span><?= e($groupLabel) ?></span>
                <?php foreach ($links as [$file, $label, $icon]): ?>
                    <a class="<?= $activeFile === $file ? 'active' : '' ?>" href="<?= url('seller/' . $file) ?>">
                        <i aria-hidden="true"><?= e($icon) ?></i>
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="admin-sidebar-card seller-sidebar-card">
        <strong><?= e($sellerName) ?></strong>
        <span><?= e($restaurant['cuisine'] ?? 'Restaurant') ?> - <?= e($restaurant['location'] ?? 'Location') ?></span>
    </div>
</aside>

<div class="admin-topbar seller-topbar">
    <button class="admin-menu-button" type="button" aria-label="Toggle seller menu" data-admin-menu>
        <span></span><span></span><span></span>
    </button>

    <form class="admin-global-search" action="<?= url('seller/orders.php') ?>" method="get">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="m21 21-4.3-4.3"></path>
            <circle cx="11" cy="11" r="7"></circle>
        </svg>
        <input name="q" placeholder="Search orders, customers, menu items...">
    </form>

    <div class="admin-topbar-actions">
        <a class="admin-icon-button" href="<?= url('seller/notifications.php') ?>" aria-label="Seller notifications">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                <path d="M10 21h4"></path>
            </svg>
            <?php if ($sellerNoticeCount): ?>
                <span><?= (int) $sellerNoticeCount ?></span>
            <?php endif; ?>
        </a>

        <button class="theme-toggle admin-theme-toggle" type="button" aria-label="Toggle theme" data-theme-toggle>Light</button>

        <details class="admin-profile seller-profile">
            <summary>
                <span><?= e($sellerInitial) ?></span>
                <strong><?= e($sellerName) ?></strong>
            </summary>
            <div>
                <a href="<?= url('seller/restaurant.php') ?>">Restaurant profile</a>
                <a href="<?= url('seller/notifications.php') ?>">Notifications</a>
                <a href="<?= url('index.php') ?>">View storefront</a>
                <a href="<?= url('logout.php') ?>">Logout</a>
            </div>
        </details>
    </div>
</div>
