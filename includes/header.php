<?php
$pageTitle = $page_title ?? APP_NAME;
$flash = get_flash();
$currentCustomer = customer($pdo);
$currentSeller = seller($pdo);
$currentAdmin = admin_user($pdo);
$currentRider = rider($pdo);
$cartCount = $currentCustomer ? cart_count($pdo, $currentCustomer['id']) : 0;
$notificationRole = $currentCustomer ? 'customer' : ($currentSeller ? 'seller' : ($currentAdmin ? 'admin' : ($currentRider ? 'rider' : null)));
$notificationId = $currentCustomer['id'] ?? $currentSeller['id'] ?? $currentAdmin['id'] ?? $currentRider['id'] ?? null;
$notificationCount = $notificationRole ? unread_notifications_count($pdo, $notificationRole, $notificationId) : 0;
$cssVersion = @filemtime(__DIR__ . '/../assets/css/style.css') ?: time();
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$isHome = str_ends_with($currentScript, '/index.php');
$isRestaurants = str_contains($currentScript, '/restaurants.php') || str_contains($currentScript, '/menu.php');
$isAbout = str_contains($currentScript, '/about.php');
$isContact = str_contains($currentScript, '/contact.php');
$isCustomerDash = str_contains($currentScript, '/dashboard.php') && !str_contains($currentScript, '/admin/') && !str_contains($currentScript, '/seller/');
$isOrders = str_contains($currentScript, '/orders.php') && !str_contains($currentScript, '/admin/') && !str_contains($currentScript, '/seller/');
$isAdminPath = str_contains($currentScript, '/admin/');
$isSellerPath = str_contains($currentScript, '/seller/');
$isDeliveryPath = str_contains($currentScript, '/delivery/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://images.unsplash.com">
    <link rel="dns-prefetch" href="//images.unsplash.com">
    <link rel="stylesheet" href="<?= url('assets/css/style.css?v=' . $cssVersion) ?>">
</head>
<?php if ($isAdminPath): ?>
<body class="<?= $currentAdmin ? 'admin-body' : 'admin-login-body' ?>" data-base-url="<?= e(url('')) ?>">
<?php if ($flash): ?>
    <div class="toast toast-<?= e($flash['type']) ?>" data-toast>
        <?= e($flash['message']) ?>
    </div>
<?php endif; ?>

<main class="<?= $currentAdmin ? 'admin-main' : 'admin-auth-main' ?>">
<?php return; ?>
<?php endif; ?>
<?php if ($isSellerPath): ?>
<body class="<?= $currentSeller ? 'seller-body' : 'seller-login-body' ?>" data-base-url="<?= e(url('')) ?>">
<?php if ($flash): ?>
    <div class="toast toast-<?= e($flash['type']) ?>" data-toast>
        <?= e($flash['message']) ?>
    </div>
<?php endif; ?>

<main class="<?= $currentSeller ? 'seller-main' : 'seller-auth-main' ?>">
<?php return; ?>
<?php endif; ?>
<?php if ($isDeliveryPath): ?>
<body class="<?= $currentRider ? 'delivery-body seller-body' : 'delivery-login-body seller-login-body' ?>" data-base-url="<?= e(url('')) ?>">
<?php if ($flash): ?>
    <div class="toast toast-<?= e($flash['type']) ?>" data-toast>
        <?= e($flash['message']) ?>
    </div>
<?php endif; ?>

<main class="<?= $currentRider ? 'seller-main' : 'seller-auth-main' ?>">
<?php return; ?>
<?php endif; ?>
<body data-base-url="<?= e(url('')) ?>">
<header class="site-header">
    <nav class="navbar container" aria-label="Main navigation">
        <div class="header-top">
            <a class="brand" href="<?= url('index.php') ?>">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" role="img">
                        <path d="M7 3h10a4 4 0 0 1 4 4v1H3V7a4 4 0 0 1 4-4Z"></path>
                        <path d="M4 10h16l-1.2 8.2A3 3 0 0 1 15.8 21H8.2a3 3 0 0 1-3-2.8L4 10Z"></path>
                        <path d="M9 14h6"></path>
                    </svg>
                </span>
                <span>Muncho</span>
            </a>

            <form class="nav-search" action="<?= url('restaurants.php') ?>" method="get">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m21 21-4.3-4.3"></path>
                    <circle cx="11" cy="11" r="7"></circle>
                </svg>
                <input name="q" placeholder="Search for restaurants, food, cuisines..." aria-label="Search for restaurants, food, cuisines">
                <button type="submit">Search</button>
            </form>

            <div class="header-actions">
                <?php if ($currentCustomer): ?>
                    <a class="cart-link" href="<?= url('cart.php') ?>" aria-label="Cart with <?= $cartCount ?> items">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6h15l-1.5 8.5H8L6 3H3"></path>
                            <circle cx="9" cy="20" r="1.7"></circle>
                            <circle cx="18" cy="20" r="1.7"></circle>
                        </svg>
                        <span class="cart-count" data-cart-count><?= $cartCount ?></span>
                    </a>
                    <details class="nav-dropdown">
                        <summary>Account</summary>
                        <div>
                            <a href="<?= url('notifications.php') ?>">Notifications<?= $notificationCount ? ' (' . (int) $notificationCount . ')' : '' ?></a>
                            <a class="<?= $isCustomerDash ? 'active' : '' ?>" href="<?= url('dashboard.php') ?>">Dashboard</a>
                            <a class="<?= $isOrders ? 'active' : '' ?>" href="<?= url('orders.php') ?>">Orders</a>
                            <a href="<?= url('wallet.php') ?>">Wallet</a>
                            <a href="<?= url('profile.php') ?>">Profile</a>
                            <a href="<?= url('logout.php') ?>">Logout</a>
                        </div>
                    </details>
                <?php elseif ($currentSeller): ?>
                    <details class="nav-dropdown">
                        <summary>Restaurant</summary>
                        <div>
                            <a href="<?= url('notifications.php') ?>">Notifications<?= $notificationCount ? ' (' . (int) $notificationCount . ')' : '' ?></a>
                            <a href="<?= url('seller/dashboard.php') ?>">Seller Dashboard</a>
                            <a href="<?= url('seller/orders.php') ?>">Orders</a>
                            <a href="<?= url('seller/menu.php') ?>">Menu</a>
                            <a href="<?= url('logout.php') ?>">Logout</a>
                        </div>
                    </details>
                <?php elseif ($currentAdmin): ?>
                    <details class="nav-dropdown">
                        <summary>Admin</summary>
                        <div>
                            <a href="<?= url('notifications.php') ?>">Notifications<?= $notificationCount ? ' (' . (int) $notificationCount . ')' : '' ?></a>
                            <a href="<?= url('admin/dashboard.php') ?>">Admin Dashboard</a>
                            <a href="<?= url('admin/orders.php') ?>">Orders</a>
                            <a href="<?= url('admin/restaurants.php') ?>">Approvals</a>
                            <a href="<?= url('logout.php') ?>">Logout</a>
                        </div>
                    </details>
                <?php elseif ($currentRider): ?>
                    <details class="nav-dropdown">
                        <summary>Rider</summary>
                        <div>
                            <a href="<?= url('delivery/dashboard.php') ?>">Rider Dashboard</a>
                            <a href="<?= url('delivery/orders.php') ?>">Assigned Orders</a>
                            <a href="<?= url('delivery/chat.php') ?>">Chats</a>
                            <a href="<?= url('delivery/earnings.php') ?>">Earnings</a>
                            <a href="<?= url('delivery/logout.php') ?>">Logout</a>
                        </div>
                    </details>
                <?php else: ?>
                    <a class="login-link" href="<?= url('login.php') ?>">Login</a>
                    <a class="nav-cta" href="<?= url('register.php') ?>">Signup</a>
                    <a class="cart-link" href="<?= url('login.php') ?>" aria-label="Login to view cart">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6h15l-1.5 8.5H8L6 3H3"></path>
                            <circle cx="9" cy="20" r="1.7"></circle>
                            <circle cx="18" cy="20" r="1.7"></circle>
                        </svg>
                        <span class="cart-count" data-cart-count>0</span>
                    </a>
                <?php endif; ?>
                <button class="theme-toggle" type="button" aria-label="Toggle theme" data-theme-toggle>Light</button>
            </div>

            <button class="nav-toggle" type="button" aria-label="Open menu" data-nav-toggle>
                <span></span><span></span><span></span>
            </button>
        </div>

        <div class="nav-links" data-nav-menu>
            <div class="nav-main-links">
                <a class="<?= $isHome ? 'active' : '' ?>" href="<?= url('index.php') ?>">Home</a>
                <a class="<?= $isRestaurants ? 'active' : '' ?>" href="<?= url('restaurants.php') ?>">Restaurants</a>
                <a href="<?= url('index.php#offers') ?>">Offers</a>
                <a class="<?= $isAbout ? 'active' : '' ?>" href="<?= url('about.php') ?>">About</a>
                <a class="<?= $isContact ? 'active' : '' ?>" href="<?= url('contact.php') ?>">Contact</a>
            </div>

            <div class="nav-actions">
                <details class="nav-dropdown portal-dropdown">
                    <summary>Portals</summary>
                    <div>
                        <?php if ($currentSeller && $currentSeller['status'] === 'approved'): ?>
                            <a href="<?= url('seller/dashboard.php') ?>">Seller Dashboard</a>
                        <?php else: ?>
                            <a href="<?= url('seller/login.php') ?>">Restaurant Portal Login</a>
                        <?php endif; ?>

                        <?php if ($currentAdmin): ?>
                            <a href="<?= url('admin/dashboard.php') ?>">Admin Dashboard</a>
                        <?php else: ?>
                            <a href="<?= url('admin/login.php') ?>">Admin Portal Login</a>
                        <?php endif; ?>
                        <?php if ($currentRider): ?>
                            <a href="<?= url('delivery/dashboard.php') ?>">Rider Dashboard</a>
                        <?php else: ?>
                            <a href="<?= url('delivery/login.php') ?>">Rider Portal Login</a>
                        <?php endif; ?>
                    </div>
                </details>
            </div>

            <div class="mobile-nav-panel" aria-label="Mobile account actions">
                <form class="mobile-nav-search" action="<?= url('restaurants.php') ?>" method="get">
                    <input name="q" placeholder="Search food or restaurants" aria-label="Search food or restaurants">
                    <button class="btn btn-primary btn-small" type="submit">Search</button>
                </form>

                <?php if ($currentCustomer): ?>
                    <div class="mobile-nav-section">
                        <span>Account</span>
                        <a href="<?= url('notifications.php') ?>">Notifications<?= $notificationCount ? ' (' . (int) $notificationCount . ')' : '' ?></a>
                        <a class="<?= $isCustomerDash ? 'active' : '' ?>" href="<?= url('dashboard.php') ?>">Dashboard</a>
                        <a class="<?= $isOrders ? 'active' : '' ?>" href="<?= url('orders.php') ?>">Orders</a>
                        <a href="<?= url('wallet.php') ?>">Wallet</a>
                        <a href="<?= url('profile.php') ?>">Profile</a>
                        <a href="<?= url('cart.php') ?>">Cart <small data-cart-count><?= (int) $cartCount ?></small></a>
                        <a href="<?= url('support_chat.php') ?>">Support Chat</a>
                        <a href="<?= url('logout.php') ?>">Logout</a>
                    </div>
                <?php elseif ($currentSeller): ?>
                    <div class="mobile-nav-section">
                        <span>Restaurant Account</span>
                        <a href="<?= url('notifications.php') ?>">Notifications<?= $notificationCount ? ' (' . (int) $notificationCount . ')' : '' ?></a>
                        <a href="<?= url('seller/dashboard.php') ?>">Seller Dashboard</a>
                        <a href="<?= url('seller/orders.php') ?>">Orders</a>
                        <a href="<?= url('seller/menu.php') ?>">Menu</a>
                        <a href="<?= url('seller/restaurant.php') ?>">Restaurant Profile</a>
                        <a href="<?= url('logout.php') ?>">Logout</a>
                    </div>
                <?php elseif ($currentAdmin): ?>
                    <div class="mobile-nav-section">
                        <span>Admin Account</span>
                        <a href="<?= url('notifications.php') ?>">Notifications<?= $notificationCount ? ' (' . (int) $notificationCount . ')' : '' ?></a>
                        <a href="<?= url('admin/dashboard.php') ?>">Admin Dashboard</a>
                        <a href="<?= url('admin/orders.php') ?>">Orders</a>
                        <a href="<?= url('admin/restaurants.php') ?>">Approvals</a>
                        <a href="<?= url('admin/finance.php') ?>">Finance</a>
                        <a href="<?= url('logout.php') ?>">Logout</a>
                    </div>
                <?php elseif ($currentRider): ?>
                    <div class="mobile-nav-section">
                        <span>Rider Account</span>
                        <a href="<?= url('delivery/dashboard.php') ?>">Rider Dashboard</a>
                        <a href="<?= url('delivery/orders.php') ?>">Assigned Orders</a>
                        <a href="<?= url('delivery/chat.php') ?>">Chats</a>
                        <a href="<?= url('delivery/earnings.php') ?>">Earnings</a>
                        <a href="<?= url('delivery/logout.php') ?>">Logout</a>
                    </div>
                <?php else: ?>
                    <div class="mobile-auth-actions">
                        <a class="btn btn-ghost" href="<?= url('login.php') ?>">Login</a>
                        <a class="btn btn-primary" href="<?= url('register.php') ?>">Signup</a>
                        <a class="btn btn-ghost mobile-portal-link" href="<?= url('delivery/login.php') ?>">Rider Portal Login</a>
                    </div>
                <?php endif; ?>

                <button class="theme-toggle mobile-theme-toggle" type="button" aria-label="Toggle theme" data-theme-toggle>Light</button>
            </div>
        </div>
    </nav>
</header>

<?php if ($flash): ?>
    <div class="toast toast-<?= e($flash['type']) ?>" data-toast>
        <?= e($flash['message']) ?>
    </div>
<?php endif; ?>

<main>
