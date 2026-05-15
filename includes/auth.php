<?php

function refresh_session_security()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $now = time();

    if (!empty($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > SESSION_TIMEOUT_SECONDS) {
        logout_all(['error', 'Your session expired. Please login again.']);
        return;
    }

    if (empty($_SESSION['created_at'])) {
        $_SESSION['created_at'] = $now;
    }

    if (empty($_SESSION['last_regenerated'])) {
        $_SESSION['last_regenerated'] = $now;
    }

    if (($now - (int) $_SESSION['last_regenerated']) > SESSION_REGENERATE_SECONDS) {
        session_regenerate_id(true);
        $_SESSION['last_regenerated'] = $now;
    }

    $_SESSION['last_activity'] = $now;
}

function customer($pdo)
{
    if (empty($_SESSION['customer_id']) || ($_SESSION['auth_role'] ?? '') !== 'customer') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['customer_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['customer_id'], $_SESSION['auth_role'], $_SESSION['auth_id']);
        return null;
    }
    return $user;
}

function seller($pdo)
{
    if (empty($_SESSION['seller_id']) || ($_SESSION['auth_role'] ?? '') !== 'seller') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM restaurants WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['seller_id']]);
    $restaurant = $stmt->fetch();
    if (!$restaurant) {
        unset($_SESSION['seller_id'], $_SESSION['auth_role'], $_SESSION['auth_id']);
        return null;
    }
    return $restaurant;
}

function admin_user($pdo)
{
    if (empty($_SESSION['admin_id']) || ($_SESSION['auth_role'] ?? '') !== 'admin') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['admin_id']]);
    $admin = $stmt->fetch();
    if (!$admin) {
        unset($_SESSION['admin_id'], $_SESSION['auth_role'], $_SESSION['auth_id']);
        return null;
    }
    return $admin;
}

function rider($pdo)
{
    if (empty($_SESSION['rider_id']) || ($_SESSION['auth_role'] ?? '') !== 'rider') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM delivery_riders WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['rider_id']]);
    $rider = $stmt->fetch();
    if (!$rider) {
        unset($_SESSION['rider_id'], $_SESSION['auth_role'], $_SESSION['auth_id']);
        return null;
    }
    return $rider;
}

function require_customer($pdo)
{
    $user = customer($pdo);
    if (!$user || $user['status'] !== 'active') {
        set_flash('error', 'Please login as a customer to continue.');
        redirect('login.php');
    }
    return $user;
}

function require_seller($pdo)
{
    $restaurant = seller($pdo);
    if (!$restaurant || $restaurant['status'] !== 'approved') {
        set_flash('error', 'Please login with an approved restaurant account.');
        redirect('seller/login.php');
    }
    return $restaurant;
}

function require_admin($pdo)
{
    $admin = admin_user($pdo);
    if (!$admin) {
        set_flash('error', 'Please login as admin.');
        redirect('admin/login.php');
    }
    return $admin;
}

function require_rider($pdo)
{
    $rider = rider($pdo);
    if (!$rider || $rider['status'] !== 'approved') {
        set_flash('error', 'Please login with an approved rider account.');
        redirect('delivery/login.php');
    }
    return $rider;
}

function login_customer($userId)
{
    session_regenerate_id(true);
    $_SESSION['auth_role'] = 'customer';
    $_SESSION['auth_id'] = (int) $userId;
    $_SESSION['customer_id'] = $userId;
    $_SESSION['last_activity'] = time();
    $_SESSION['last_regenerated'] = time();
    unset($_SESSION['seller_id'], $_SESSION['admin_id'], $_SESSION['rider_id']);
}

function login_seller($restaurantId)
{
    session_regenerate_id(true);
    $_SESSION['auth_role'] = 'seller';
    $_SESSION['auth_id'] = (int) $restaurantId;
    $_SESSION['seller_id'] = $restaurantId;
    $_SESSION['last_activity'] = time();
    $_SESSION['last_regenerated'] = time();
    unset($_SESSION['customer_id'], $_SESSION['admin_id'], $_SESSION['rider_id']);
}

function login_admin($adminId)
{
    session_regenerate_id(true);
    $_SESSION['auth_role'] = 'admin';
    $_SESSION['auth_id'] = (int) $adminId;
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['last_activity'] = time();
    $_SESSION['last_regenerated'] = time();
    unset($_SESSION['customer_id'], $_SESSION['seller_id'], $_SESSION['rider_id']);
}

function login_rider($riderId)
{
    session_regenerate_id(true);
    $_SESSION['auth_role'] = 'rider';
    $_SESSION['auth_id'] = (int) $riderId;
    $_SESSION['rider_id'] = $riderId;
    $_SESSION['last_activity'] = time();
    $_SESSION['last_regenerated'] = time();
    unset($_SESSION['customer_id'], $_SESSION['seller_id'], $_SESSION['admin_id']);
}

function logout_all($flash = null)
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();

    if ($flash !== null) {
        session_start();
        session_regenerate_id(true);
        $_SESSION['flash'] = ['type' => $flash[0], 'message' => $flash[1]];
        $_SESSION['last_activity'] = time();
        $_SESSION['last_regenerated'] = time();
    }
}
