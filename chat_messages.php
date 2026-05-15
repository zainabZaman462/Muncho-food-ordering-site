<?php
require_once __DIR__ . '/includes/init.php';

if (!is_post()) {
    redirect('index.php');
}

verify_csrf();
$actor = current_actor();
if (!$actor) {
    set_flash('error', 'Please login to send chat messages.');
    redirect('login.php');
}

$orderId = (int) ($_POST['order_id'] ?? 0);
$receiverType = $_POST['receiver_type'] ?? '';
$receiverId = (int) ($_POST['receiver_id'] ?? 0);
$message = trim($_POST['message'] ?? '');
$with = trim($_POST['with'] ?? $receiverType);
$returnTo = trim($_POST['return_to'] ?? '');
$redirectPath = 'chat.php?order_id=' . $orderId . '&with=' . urlencode($with);
if ($returnTo !== '' && !preg_match('/^https?:\/\//i', $returnTo) && str_starts_with($returnTo, 'delivery/chat.php')) {
    $redirectPath = $returnTo;
}

$stmt = $pdo->prepare(
    'SELECT o.*, da.rider_id
     FROM orders o
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     WHERE o.id = ?
     LIMIT 1'
);
$stmt->execute([$orderId]);
$order = $stmt->fetch();

$canAccess = $order && match ($actor['type']) {
    'customer' => (int) $order['user_id'] === $actor['id'],
    'seller' => (int) $order['restaurant_id'] === $actor['id'],
    'rider' => (int) ($order['rider_id'] ?? 0) === $actor['id'],
    'admin' => true,
    default => false,
};

$validReceiver = in_array($receiverType, ['customer', 'seller', 'rider', 'admin'], true) && $receiverId > 0;
$receiverBelongsToOrder = $order && match ($receiverType) {
    'customer' => (int) $order['user_id'] === $receiverId,
    'seller' => (int) $order['restaurant_id'] === $receiverId,
    'rider' => (int) ($order['rider_id'] ?? 0) === $receiverId,
    'admin' => $actor['type'] === 'admin',
    default => false,
};

if (!$canAccess || !$validReceiver || !$receiverBelongsToOrder || $message === '') {
    set_flash('error', 'Message could not be sent.');
    redirect($redirectPath);
}

$stmt = $pdo->prepare(
    'INSERT INTO chat_messages (order_id, sender_type, sender_id, receiver_type, receiver_id, message)
     VALUES (?, ?, ?, ?, ?, ?)'
);
$stmt->execute([
    $orderId,
    $actor['type'],
    $actor['id'],
    $receiverType,
    $receiverId,
    substr($message, 0, 2000),
]);

create_notification($pdo, $receiverType, $receiverId, 'New order chat message', 'You have a new message for order #' . $orderId . '.', 'chat.php?order_id=' . $orderId . '&with=' . urlencode($actor['type']));
set_flash('success', 'Message sent.');
redirect($redirectPath);
