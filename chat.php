<?php
require_once __DIR__ . '/includes/init.php';

$actor = current_actor();
if (!$actor) {
    set_flash('error', 'Please login to open chat.');
    redirect('login.php');
}

$orderId = (int) ($_GET['order_id'] ?? 0);
$defaultWith = match ($actor['type']) {
    'seller', 'rider' => 'customer',
    default => 'restaurant',
};
$with = strtolower(trim($_GET['with'] ?? $defaultWith));
$with = $with === 'restaurant' ? 'seller' : $with;
$fallbackPath = match ($actor['type']) {
    'seller' => 'seller/orders.php',
    'rider' => 'delivery/orders.php',
    'admin' => 'admin/chat_monitor.php',
    default => 'orders.php',
};

if ($actor['type'] === 'rider' && $orderId > 0) {
    redirect('delivery/chat.php?order_id=' . $orderId . '&with=' . urlencode($with));
}

$stmt = $pdo->prepare(
    'SELECT o.*, u.name AS customer_name, r.name AS restaurant_name,
            da.rider_id, dr.full_name AS rider_name
     FROM orders o
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     LEFT JOIN delivery_assignments da ON da.order_id = o.id
     LEFT JOIN delivery_riders dr ON dr.id = da.rider_id
     WHERE o.id = ?
     LIMIT 1'
);
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect($fallbackPath);
}

$canAccess = match ($actor['type']) {
    'customer' => (int) $order['user_id'] === $actor['id'],
    'seller' => (int) $order['restaurant_id'] === $actor['id'],
    'rider' => (int) ($order['rider_id'] ?? 0) === $actor['id'],
    'admin' => true,
    default => false,
};

if (!$canAccess) {
    set_flash('error', 'You cannot access this chat.');
    redirect('index.php');
}

$receiver = null;
if ($with === 'rider') {
    if (empty($order['rider_id'])) {
        set_flash('error', 'A rider has not been assigned to this order yet.');
        redirect($fallbackPath);
    }
    $receiver = ['type' => 'rider', 'id' => (int) $order['rider_id'], 'name' => $order['rider_name'] ?: 'Delivery rider'];
} elseif ($with === 'customer') {
    $receiver = ['type' => 'customer', 'id' => (int) $order['user_id'], 'name' => $order['customer_name']];
} else {
    $with = 'seller';
    $receiver = ['type' => 'seller', 'id' => (int) $order['restaurant_id'], 'name' => $order['restaurant_name']];
}

if ($receiver['type'] === $actor['type'] && $receiver['id'] === $actor['id']) {
    $receiver = $actor['type'] === 'customer'
        ? ['type' => 'seller', 'id' => (int) $order['restaurant_id'], 'name' => $order['restaurant_name']]
        : ['type' => 'customer', 'id' => (int) $order['user_id'], 'name' => $order['customer_name']];
}

$stmt = $pdo->prepare(
    'UPDATE chat_messages
     SET is_read = 1
     WHERE order_id = ?
       AND sender_type = ?
       AND sender_id = ?
       AND receiver_type = ?
       AND receiver_id = ?'
);
$stmt->execute([$orderId, $receiver['type'], $receiver['id'], $actor['type'], $actor['id']]);

if ($actor['type'] === 'admin') {
    $stmt = $pdo->prepare('SELECT * FROM chat_messages WHERE order_id = ? ORDER BY created_at ASC');
    $stmt->execute([$orderId]);
} else {
    $stmt = $pdo->prepare(
        'SELECT *
         FROM chat_messages
         WHERE order_id = ?
           AND (
                (sender_type = ? AND sender_id = ? AND receiver_type = ? AND receiver_id = ?)
                OR
                (sender_type = ? AND sender_id = ? AND receiver_type = ? AND receiver_id = ?)
           )
         ORDER BY created_at ASC'
    );
    $stmt->execute([
        $orderId,
        $actor['type'],
        $actor['id'],
        $receiver['type'],
        $receiver['id'],
        $receiver['type'],
        $receiver['id'],
        $actor['type'],
        $actor['id'],
    ]);
}
$messages = $stmt->fetchAll();

$backLink = $fallbackPath;

$page_title = 'Order Chat';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Order Chat</span>
                <h1><?= e($order['order_number']) ?></h1>
                <p>Chat with <?= e($receiver['name']) ?> about this order.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url($backLink) ?>">Back</a>
        </div>

        <div class="grid grid-2">
            <article class="card card-body">
                <h2>Conversation</h2>
                <div class="chat-box delivery-chat-box">
                    <?php foreach ($messages as $message): ?>
                        <?php $mine = $message['sender_type'] === $actor['type'] && (int) $message['sender_id'] === $actor['id']; ?>
                        <div class="chat-bubble <?= $mine ? 'from-customer' : 'from-admin' ?>">
                            <strong><?= $mine ? 'You' : e(ucfirst($message['sender_type'])) ?></strong>
                            <p><?= e($message['message']) ?></p>
                            <span><?= e(date('d M Y, h:i A', strtotime($message['created_at']))) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$messages): ?>
                        <p class="help-text">No messages yet. Send the first update for this order.</p>
                    <?php endif; ?>
                </div>
            </article>

            <form class="card card-body form-grid" method="post" action="<?= url('chat_messages.php') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="order_id" value="<?= (int) $orderId ?>">
                <input type="hidden" name="receiver_type" value="<?= e($receiver['type']) ?>">
                <input type="hidden" name="receiver_id" value="<?= (int) $receiver['id'] ?>">
                <input type="hidden" name="with" value="<?= e($with) ?>">
                <h2>Send message</h2>
                <div class="field">
                    <label>Message</label>
                    <textarea name="message" placeholder="Write a clear order-specific message" required></textarea>
                </div>
                <button class="btn btn-primary" type="submit">Send message</button>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
