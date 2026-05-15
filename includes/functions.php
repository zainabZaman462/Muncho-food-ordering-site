<?php

function e($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function url($path = '')
{
    $base = rtrim(BASE_URL, '/');
    $path = ltrim((string) $path, '/');
    return $path === '' ? $base . '/' : $base . '/' . $path;
}

function redirect($path)
{
    if (preg_match('/^https?:\/\//', $path)) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . url($path));
    }
    exit;
}

function is_post()
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf()
{
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        set_flash('error', 'Security check failed. Please try again.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
}

function set_flash($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash()
{
    if (empty($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function format_money($amount)
{
    return 'Rs. ' . number_format((float) $amount, 0);
}

function normalized_email($email)
{
    return strtolower(trim((string) $email));
}

function validate_password_strength($password)
{
    $errors = [];

    if (strlen((string) $password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if (!preg_match('/[A-Za-z]/', (string) $password)) {
        $errors[] = 'Password must include at least one letter.';
    }
    if (!preg_match('/[0-9]/', (string) $password)) {
        $errors[] = 'Password must include at least one number.';
    }

    return $errors;
}

function clean_phone($phone)
{
    return trim(preg_replace('/[^0-9+ -]/', '', (string) $phone));
}

function login_path_for_account_type($accountType)
{
    return match ($accountType) {
        'seller' => 'seller/login.php',
        'admin' => 'admin/login.php',
        default => 'login.php',
    };
}

function order_number()
{
    return 'MUN' . date('YmdHis') . random_int(100, 999);
}

function status_class($status)
{
    $key = strtolower(str_replace(' ', '-', (string) $status));
    $map = [
        'active' => 'success',
        'approved' => 'success',
        'delivered' => 'success',
        'paid' => 'success',
        'pending' => 'warning',
        'preparing' => 'info',
        'out-for-delivery' => 'info',
        'accepted' => 'info',
        'picked-up' => 'info',
        'on-the-way' => 'info',
        'blocked' => 'danger',
        'suspended' => 'danger',
        'rejected' => 'danger',
        'cancelled' => 'danger',
        'unpaid' => 'warning',
        'failed' => 'danger',
        'refund-pending' => 'warning',
        'refunded' => 'info',
        'completed' => 'success'
    ];
    return $map[$key] ?? 'neutral';
}

function cart_count($pdo, $userId)
{
    if (!$userId) {
        return 0;
    }

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) AS total FROM cart WHERE user_id = ?');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function cart_items($pdo, $userId)
{
    $stmt = $pdo->prepare(
        'SELECT c.id AS cart_id, c.quantity, c.item_note, mi.id AS menu_item_id, mi.name, mi.price, mi.image_url,
                mi.is_available, r.id AS restaurant_id, r.name AS restaurant_name, r.delivery_fee, r.min_order
         FROM cart c
         JOIN menu_items mi ON mi.id = c.menu_item_id
         JOIN restaurants r ON r.id = mi.restaurant_id
         WHERE c.user_id = ?
         ORDER BY c.created_at DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function cart_summary($items)
{
    $subtotal = 0;
    $restaurantId = null;
    $restaurantName = '';
    $deliveryFee = 0;
    $minOrder = 0;

    foreach ($items as $item) {
        $subtotal += (float) $item['price'] * (int) $item['quantity'];
        $restaurantId = $item['restaurant_id'];
        $restaurantName = $item['restaurant_name'];
        $deliveryFee = (float) $item['delivery_fee'];
        $minOrder = (float) $item['min_order'];
    }

    return [
        'subtotal' => $subtotal,
        'restaurant_id' => $restaurantId,
        'restaurant_name' => $restaurantName,
        'delivery_fee' => $deliveryFee,
        'min_order' => $minOrder
    ];
}

function find_valid_discount($pdo, $code, $restaurantId, $subtotal)
{
    if (trim($code) === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT *
         FROM discounts
         WHERE UPPER(code) = UPPER(?)
           AND is_active = 1
           AND min_order <= ?
           AND (restaurant_id IS NULL OR restaurant_id = ?)
           AND (start_date IS NULL OR start_date <= CURDATE())
           AND (end_date IS NULL OR end_date >= CURDATE())
         ORDER BY restaurant_id DESC
         LIMIT 1'
    );
    $stmt->execute([$code, $subtotal, $restaurantId]);
    return $stmt->fetch() ?: null;
}

function discount_amount($discount, $subtotal)
{
    if (!$discount) {
        return 0;
    }

    if ($discount['discount_type'] === 'percentage') {
        return min($subtotal, ($subtotal * (float) $discount['discount_value']) / 100);
    }

    return min($subtotal, (float) $discount['discount_value']);
}

function avg_rating($pdo, $restaurantId)
{
    $stmt = $pdo->prepare('SELECT ROUND(AVG(rating), 1) FROM reviews WHERE restaurant_id = ?');
    $stmt->execute([$restaurantId]);
    return $stmt->fetchColumn() ?: 'New';
}

function rating_stars($rating)
{
    if (!$rating || $rating === 'New') {
        return 'New';
    }

    return number_format((float) $rating, 1) . ' / 5';
}

function delivery_minutes($restaurantId)
{
    return 20 + (((int) $restaurantId * 7) % 25);
}

function price_level($minOrder)
{
    if ($minOrder <= 300) {
        return 'Budget';
    }
    if ($minOrder <= 550) {
        return 'Mid-range';
    }
    return 'Premium';
}

function is_favorite_restaurant($pdo, $userId, $restaurantId)
{
    if (!$userId) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT id FROM favorite_restaurants WHERE user_id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$userId, $restaurantId]);
    return (bool) $stmt->fetchColumn();
}

function is_favorite_menu_item($pdo, $userId, $menuItemId)
{
    if (!$userId) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT id FROM favorite_menu_items WHERE user_id = ? AND menu_item_id = ? LIMIT 1');
    $stmt->execute([$userId, $menuItemId]);
    return (bool) $stmt->fetchColumn();
}

function delivery_eta_text($order)
{
    $status = $order['order_status'] ?? 'Pending';
    if ($status === 'Delivered') {
        return 'Delivered';
    }
    if ($status === 'Rejected') {
        return 'Order cancelled';
    }

    $created = strtotime($order['created_at'] ?? 'now') ?: time();
    $target = $created + (45 * 60);
    $minutes = max(5, (int) ceil(($target - time()) / 60));

    return $minutes . ' min ETA';
}

function safe_image($imageUrl)
{
    $imageUrl = trim((string) $imageUrl);
    if ($imageUrl === '') {
        return 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?auto=format&fit=crop&w=900&q=80';
    }
    if (preg_match('/^https?:\/\//i', $imageUrl)) {
        return $imageUrl;
    }
    return url($imageUrl);
}

function optimized_image($imageUrl, $width = 640, $quality = 68)
{
    $url = safe_image($imageUrl);

    if (strpos($url, 'images.unsplash.com') === false) {
        return $url;
    }

    $width = max(180, (int) $width);
    $quality = min(85, max(45, (int) $quality));
    $parts = parse_url($url);

    if (!$parts || empty($parts['scheme']) || empty($parts['host']) || empty($parts['path'])) {
        return $url;
    }

    $query = [];
    if (!empty($parts['query'])) {
        parse_str(str_replace('&amp;', '&', $parts['query']), $query);
    }

    $query['auto'] = 'format';
    $query['fit'] = $query['fit'] ?? 'crop';
    $query['w'] = $width;
    $query['q'] = $quality;

    return $parts['scheme'] . '://' . $parts['host'] . $parts['path'] . '?' . http_build_query($query);
}

function handle_uploaded_image($fieldName, $folder = 'general')
{
    if (empty($_FILES[$fieldName]) || ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$fieldName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed. Please choose another file.');
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('Image must be 2MB or smaller.');
    }

    $info = @getimagesize($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    if (!$info || empty($allowed[$info['mime']])) {
        throw new RuntimeException('Only JPG, PNG, WEBP, or GIF images are allowed.');
    }

    $folder = preg_replace('/[^a-zA-Z0-9_-]/', '', $folder) ?: 'general';
    $uploadDir = __DIR__ . '/../storage/uploads/' . $folder;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = bin2hex(random_bytes(12)) . '.' . $allowed[$info['mime']];
    $target = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not save uploaded image.');
    }

    return 'storage/uploads/' . $folder . '/' . $fileName;
}

function can_transition_order_status($currentStatus, $nextStatus)
{
    if ($currentStatus === $nextStatus) {
        return true;
    }

    $transitions = [
        'Pending' => ['Preparing', 'Rejected'],
        'Preparing' => ['Out for delivery', 'Delivered'],
        'Out for delivery' => ['Delivered'],
        'Delivered' => [],
        'Rejected' => [],
    ];

    return in_array($nextStatus, $transitions[$currentStatus] ?? [], true);
}

function create_notification($pdo, $recipientType, $recipientId, $title, $message, $link = null)
{
    if (!$recipientId || !in_array($recipientType, ['customer', 'seller', 'admin', 'rider'], true)) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notifications (recipient_type, recipient_id, title, message, link)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $recipientType,
        (int) $recipientId,
        substr((string) $title, 0, 160),
        substr((string) $message, 0, 500),
        $link ? substr((string) $link, 0, 255) : null,
    ]);
}

function unread_notifications_count($pdo, $recipientType, $recipientId)
{
    if (!$recipientId || !in_array($recipientType, ['customer', 'seller', 'admin', 'rider'], true)) {
        return 0;
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM notifications
         WHERE recipient_type = ? AND recipient_id = ? AND is_read = 0'
    );
    $stmt->execute([$recipientType, (int) $recipientId]);
    return (int) $stmt->fetchColumn();
}
