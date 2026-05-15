<?php
require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json');

$customer = customer($pdo);
$seller = seller($pdo);
$admin = admin_user($pdo);

if (!$customer && !$seller && !$admin) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

$orderId = (int) ($_GET['order_id'] ?? 0);
$orderNumber = trim($_GET['order_number'] ?? '');

$where = [];
$params = [];

if ($orderId > 0) {
    $where[] = 'o.id = ?';
    $params[] = $orderId;
} elseif ($orderNumber !== '') {
    $where[] = 'o.order_number = ?';
    $params[] = $orderNumber;
} else {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Provide order_id or order_number.']);
    exit;
}

if ($customer) {
    $where[] = 'o.user_id = ?';
    $params[] = $customer['id'];
}
if ($seller) {
    $where[] = 'o.restaurant_id = ?';
    $params[] = $seller['id'];
}

$stmt = $pdo->prepare(
    'SELECT o.id, o.order_number, o.order_status, o.payment_status, o.total, o.updated_at,
            r.name AS restaurant_name
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE ' . implode(' AND ', $where) . '
     LIMIT 1'
);
$stmt->execute($params);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Order not found.']);
    exit;
}

$steps = ['Pending', 'Preparing', 'Out for delivery', 'Delivered'];
$currentIndex = array_search($order['order_status'], $steps, true);
$progress = $order['order_status'] === 'Rejected' ? 0 : (($currentIndex === false ? 0 : $currentIndex + 1) / count($steps)) * 100;

echo json_encode([
    'success' => true,
    'order' => [
        'id' => (int) $order['id'],
        'order_number' => $order['order_number'],
        'restaurant_name' => $order['restaurant_name'],
        'order_status' => $order['order_status'],
        'payment_status' => $order['payment_status'],
        'total' => (float) $order['total'],
        'updated_at' => $order['updated_at'],
    ],
    'tracking' => [
        'steps' => $steps,
        'progress_percent' => round($progress, 2),
        'is_terminal' => in_array($order['order_status'], ['Delivered', 'Rejected'], true),
    ],
]);
