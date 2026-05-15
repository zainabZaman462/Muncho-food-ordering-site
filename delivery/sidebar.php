<?php
$deliveryCurrent = basename(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? 'dashboard.php'));
$activeFile = $active ?? $deliveryCurrent;
$riderName = $rider['full_name'] ?? 'Rider';
$riderInitial = strtoupper(substr($riderName, 0, 1));
$riderNoticeCount = isset($rider['id']) ? unread_notifications_count($pdo, 'rider', $rider['id']) : 0;

$deliveryGroups = [
    'Delivery' => [
        ['dashboard.php', 'Dashboard', 'DB'],
        ['orders.php', 'Assigned Orders', 'OR'],
        ['chat.php', 'Chats', 'CH'],
        ['earnings.php', 'Earnings', 'ER'],
    ],
    'Account' => [
        ['profile.php', 'Profile', 'PF'],
    ],
];
?>
<aside class="side-nav admin-sidebar seller-sidebar delivery-sidebar" data-admin-sidebar>
    <a class="admin-brand seller-brand" href="<?= url('delivery/dashboard.php') ?>">
        <span class="brand-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" role="img">
                <path d="M7 3h10a4 4 0 0 1 4 4v1H3V7a4 4 0 0 1 4-4Z"></path>
                <path d="M4 10h16l-1.2 8.2A3 3 0 0 1 15.8 21H8.2a3 3 0 0 1-3-2.8L4 10Z"></path>
                <path d="M9 14h6"></path>
            </svg>
        </span>
        <span>
            Muncho
            <small>Delivery Portal</small>
        </span>
    </a>

    <nav aria-label="Delivery navigation">
        <?php foreach ($deliveryGroups as $groupLabel => $links): ?>
            <div class="admin-nav-group">
                <span><?= e($groupLabel) ?></span>
                <?php foreach ($links as [$file, $label, $icon]): ?>
                    <a class="<?= $activeFile === $file ? 'active' : '' ?>" href="<?= url('delivery/' . $file) ?>">
                        <i aria-hidden="true"><?= e($icon) ?></i>
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="admin-sidebar-card seller-sidebar-card">
        <strong><?= e($riderName) ?></strong>
        <span><?= e($rider['vehicle_type'] ?? 'Vehicle') ?> - <?= e($rider['city'] ?? 'City') ?></span>
    </div>
</aside>

<div class="admin-topbar seller-topbar delivery-topbar">
    <button class="admin-menu-button" type="button" aria-label="Toggle delivery menu" data-admin-menu>
        <span></span><span></span><span></span>
    </button>

    <form class="admin-global-search" action="<?= url('delivery/orders.php') ?>" method="get">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="m21 21-4.3-4.3"></path>
            <circle cx="11" cy="11" r="7"></circle>
        </svg>
        <input name="q" placeholder="Search orders, addresses, restaurants...">
    </form>

    <div class="admin-topbar-actions">
        <span class="badge badge-<?= ($rider['availability_status'] ?? 'Offline') === 'Online' ? 'success' : 'neutral' ?>">
            <?= e($rider['availability_status'] ?? 'Offline') ?>
        </span>

        <a class="admin-icon-button" href="<?= url('notifications.php') ?>" aria-label="Rider notifications">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                <path d="M10 21h4"></path>
            </svg>
            <?php if ($riderNoticeCount): ?>
                <span><?= (int) $riderNoticeCount ?></span>
            <?php endif; ?>
        </a>

        <button class="theme-toggle admin-theme-toggle" type="button" aria-label="Toggle theme" data-theme-toggle>Light</button>

        <details class="admin-profile seller-profile">
            <summary>
                <span><?= e($riderInitial) ?></span>
                <strong><?= e($riderName) ?></strong>
            </summary>
            <div>
                <a href="<?= url('delivery/profile.php') ?>">Profile</a>
                <a href="<?= url('delivery/chat.php') ?>">Chats</a>
                <a href="<?= url('delivery/earnings.php') ?>">Earnings</a>
                <a href="<?= url('delivery/logout.php') ?>">Logout</a>
            </div>
        </details>
    </div>
</div>
