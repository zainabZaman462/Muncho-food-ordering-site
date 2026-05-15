<?php
require_once __DIR__ . '/../includes/init.php';

$rider = require_rider($pdo);
$orderId = (int) ($_GET['order_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$with = strtolower(trim($_GET['with'] ?? 'customer'));
$with = $with === 'restaurant' ? 'seller' : $with;
if (!in_array($with, ['customer', 'seller'], true)) {
    $with = 'customer';
}

$selectedAssignment = null;
$receiver = null;
$messages = [];

if ($orderId > 0) {
    $stmt = $pdo->prepare(
        'SELECT da.*, o.order_number, o.user_id, o.total, o.payment_method, o.payment_status,
                o.customer_note, o.delivery_address, o.delivery_time_slot,
                u.name AS customer_name, u.phone AS customer_phone,
                r.id AS restaurant_id, r.name AS restaurant_name, r.location AS restaurant_location, r.phone AS restaurant_phone
         FROM delivery_assignments da
         JOIN orders o ON o.id = da.order_id
         JOIN users u ON u.id = o.user_id
         JOIN restaurants r ON r.id = o.restaurant_id
         WHERE da.rider_id = ? AND o.id = ?
         LIMIT 1'
    );
    $stmt->execute([$rider['id'], $orderId]);
    $selectedAssignment = $stmt->fetch();

    if (!$selectedAssignment) {
        set_flash('error', 'You can only open chats for orders assigned to you.');
        redirect('delivery/chat.php');
    }

    $receiver = $with === 'seller'
        ? ['type' => 'seller', 'id' => (int) $selectedAssignment['restaurant_id'], 'name' => $selectedAssignment['restaurant_name'], 'label' => 'Restaurant']
        : ['type' => 'customer', 'id' => (int) $selectedAssignment['user_id'], 'name' => $selectedAssignment['customer_name'], 'label' => 'Customer'];

    $stmt = $pdo->prepare(
        'UPDATE chat_messages
         SET is_read = 1
         WHERE order_id = ?
           AND sender_type = ?
           AND sender_id = ?
           AND receiver_type = "rider"
           AND receiver_id = ?'
    );
    $stmt->execute([$orderId, $receiver['type'], $receiver['id'], $rider['id']]);

    $stmt = $pdo->prepare(
        'SELECT *
         FROM chat_messages
         WHERE order_id = ?
           AND (
                (sender_type = "rider" AND sender_id = ? AND receiver_type = ? AND receiver_id = ?)
                OR
                (sender_type = ? AND sender_id = ? AND receiver_type = "rider" AND receiver_id = ?)
           )
         ORDER BY created_at ASC'
    );
    $stmt->execute([
        $orderId,
        $rider['id'],
        $receiver['type'],
        $receiver['id'],
        $receiver['type'],
        $receiver['id'],
        $rider['id'],
    ]);
    $messages = $stmt->fetchAll();
}

$where = ['da.rider_id = ?'];
$params = [$rider['id']];
if ($q !== '') {
    $where[] = '(o.order_number LIKE ? OR u.name LIKE ? OR r.name LIKE ? OR o.delivery_address LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term, $term);
}

$stmt = $pdo->prepare(
    'SELECT da.*, o.order_number, o.total, o.delivery_address, o.payment_method, o.payment_status,
            u.name AS customer_name,
            r.name AS restaurant_name, r.location AS restaurant_location
     FROM delivery_assignments da
     JOIN orders o ON o.id = da.order_id
     JOIN users u ON u.id = o.user_id
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY da.assigned_at DESC
     LIMIT 50'
);
$stmt->execute($params);
$assignments = $stmt->fetchAll();

$unreadStmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM chat_messages
     WHERE order_id = ?
       AND receiver_type = "rider"
       AND receiver_id = ?
       AND is_read = 0'
);
$lastStmt = $pdo->prepare(
    'SELECT sender_type, receiver_type, message, created_at
     FROM chat_messages
     WHERE order_id = ?
       AND (
            (sender_type = "rider" AND sender_id = ?)
            OR
            (receiver_type = "rider" AND receiver_id = ?)
       )
     ORDER BY created_at DESC
     LIMIT 1'
);

foreach ($assignments as &$assignment) {
    $unreadStmt->execute([$assignment['order_id'], $rider['id']]);
    $assignment['unread_count'] = (int) $unreadStmt->fetchColumn();

    $lastStmt->execute([$assignment['order_id'], $rider['id'], $rider['id']]);
    $assignment['last_message'] = $lastStmt->fetch() ?: null;
}
unset($assignment);

$page_title = 'Rider Chats';
require_once __DIR__ . '/../includes/header.php';
$active = 'chat.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <?php if ($selectedAssignment): ?>
            <div class="admin-page-header">
                <div>
                    <span class="eyebrow">Delivery Chat</span>
                    <h1><?= e($selectedAssignment['order_number']) ?></h1>
                    <p>Message <?= e(strtolower($receiver['label'])) ?> about pickup, address, payment, or delivery updates.</p>
                </div>
                <div class="admin-header-actions">
                    <a class="btn btn-ghost" href="<?= url('delivery/chat.php') ?>">All chats</a>
                    <a class="btn btn-ghost" href="<?= url('delivery/order_details.php?id=' . $selectedAssignment['id']) ?>">Order details</a>
                </div>
            </div>

            <div class="actions chat-targets">
                <a class="btn <?= $with === 'customer' ? 'btn-primary' : 'btn-ghost' ?> btn-small" href="<?= url('delivery/chat.php?order_id=' . $orderId . '&with=customer') ?>">Customer</a>
                <a class="btn <?= $with === 'seller' ? 'btn-primary' : 'btn-ghost' ?> btn-small" href="<?= url('delivery/chat.php?order_id=' . $orderId . '&with=seller') ?>">Restaurant</a>
            </div>

            <div class="grid grid-2 admin-lower-grid delivery-chat-layout">
                <article class="card card-body">
                    <div class="admin-card-title">
                        <div>
                            <h2><?= e($receiver['name']) ?></h2>
                            <p><?= e($receiver['label']) ?> conversation for this order.</p>
                        </div>
                        <span class="badge badge-<?= status_class($selectedAssignment['status']) ?>"><?= e($selectedAssignment['status']) ?></span>
                    </div>

                    <div class="chat-box delivery-chat-box">
                        <?php foreach ($messages as $message): ?>
                            <?php $mine = $message['sender_type'] === 'rider' && (int) $message['sender_id'] === (int) $rider['id']; ?>
                            <div class="chat-bubble <?= $mine ? 'from-customer' : 'from-admin' ?>">
                                <strong><?= $mine ? 'You' : e($receiver['label']) ?></strong>
                                <p><?= e($message['message']) ?></p>
                                <span><?= e(date('d M Y, h:i A', strtotime($message['created_at']))) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$messages): ?>
                            <p class="help-text">No messages with this <?= e(strtolower($receiver['label'])) ?> yet.</p>
                        <?php endif; ?>
                    </div>
                </article>

                <aside class="card card-body">
                    <h2>Send message</h2>
                    <form class="form-grid" method="post" action="<?= url('chat_messages.php') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="order_id" value="<?= (int) $orderId ?>">
                        <input type="hidden" name="receiver_type" value="<?= e($receiver['type']) ?>">
                        <input type="hidden" name="receiver_id" value="<?= (int) $receiver['id'] ?>">
                        <input type="hidden" name="with" value="<?= e($with) ?>">
                        <input type="hidden" name="return_to" value="<?= e('delivery/chat.php?order_id=' . $orderId . '&with=' . $with) ?>">
                        <div class="field">
                            <label>Message</label>
                            <textarea name="message" placeholder="Write a short delivery update" required></textarea>
                        </div>
                        <button class="btn btn-primary" type="submit">Send message</button>
                    </form>

                    <div class="delivery-chat-summary">
                        <span><strong>Customer</strong><?= e($selectedAssignment['customer_name']) ?><?= $selectedAssignment['customer_phone'] ? ' - ' . e($selectedAssignment['customer_phone']) : '' ?></span>
                        <span><strong>Restaurant</strong><?= e($selectedAssignment['restaurant_name']) ?><?= $selectedAssignment['restaurant_phone'] ? ' - ' . e($selectedAssignment['restaurant_phone']) : '' ?></span>
                        <span><strong>Drop-off</strong><?= e($selectedAssignment['delivery_address']) ?></span>
                        <span><strong>Payment</strong><?= e($selectedAssignment['payment_method']) ?> - <?= e($selectedAssignment['payment_status']) ?></span>
                    </div>
                </aside>
            </div>
        <?php else: ?>
            <div class="admin-page-header">
                <div>
                    <span class="eyebrow">Delivery Chat</span>
                    <h1>Rider chat inbox</h1>
                    <p>Open customer or restaurant conversations for your assigned orders.</p>
                </div>
                <a class="btn btn-ghost" href="<?= url('delivery/orders.php') ?>">Assigned orders</a>
            </div>

            <form class="filter-bar compact-filter" method="get">
                <input name="q" value="<?= e($q) ?>" placeholder="Search order, customer, restaurant, address">
                <button class="btn btn-primary" type="submit">Search</button>
                <a class="btn btn-ghost" href="<?= url('delivery/chat.php') ?>">Reset</a>
            </form>

            <?php if (!$assignments): ?>
                <div class="card empty-state">No assigned order chats yet.</div>
            <?php else: ?>
                <div class="grid delivery-chat-list">
                    <?php foreach ($assignments as $assignment): ?>
                        <?php $last = $assignment['last_message']; ?>
                        <article class="card card-body chat-thread-card">
                            <div class="section-header">
                                <div>
                                    <h2><?= e($assignment['order_number']) ?></h2>
                                    <p><?= e($assignment['restaurant_name']) ?> to <?= e($assignment['customer_name']) ?></p>
                                </div>
                                <div class="chat-thread-badges">
                                    <?php if ($assignment['unread_count']): ?>
                                        <span class="badge badge-danger"><?= (int) $assignment['unread_count'] ?> unread</span>
                                    <?php endif; ?>
                                    <span class="badge badge-<?= status_class($assignment['status']) ?>"><?= e($assignment['status']) ?></span>
                                </div>
                            </div>

                            <p class="chat-preview">
                                <?php if ($last): ?>
                                    <strong><?= e(ucfirst($last['sender_type'])) ?>:</strong>
                                    <?= e($last['message']) ?>
                                    <span><?= e(date('d M, h:i A', strtotime($last['created_at']))) ?></span>
                                <?php else: ?>
                                    No messages yet. Start with a pickup or delivery update.
                                <?php endif; ?>
                            </p>

                            <div class="delivery-route-grid">
                                <span><strong>Pickup</strong><?= e($assignment['restaurant_location']) ?></span>
                                <span><strong>Drop-off</strong><?= e($assignment['delivery_address']) ?></span>
                                <span><strong>Amount</strong><?= format_money($assignment['total']) ?></span>
                                <span><strong>Payment</strong><?= e($assignment['payment_method']) ?> - <?= e($assignment['payment_status']) ?></span>
                            </div>

                            <div class="actions">
                                <a class="btn btn-primary btn-small" href="<?= url('delivery/chat.php?order_id=' . $assignment['order_id'] . '&with=customer') ?>">Chat customer</a>
                                <a class="btn btn-ghost btn-small" href="<?= url('delivery/chat.php?order_id=' . $assignment['order_id'] . '&with=seller') ?>">Chat restaurant</a>
                                <a class="btn btn-ghost btn-small" href="<?= url('delivery/order_details.php?id=' . $assignment['id']) ?>">Details</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
