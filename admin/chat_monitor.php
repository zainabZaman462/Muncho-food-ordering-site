<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

$stmt = $pdo->query(
    "SELECT cm.*, o.order_number
     FROM chat_messages cm
     JOIN orders o ON o.id = cm.order_id
     ORDER BY cm.created_at DESC
     LIMIT 200"
);
$messages = $stmt->fetchAll();

$page_title = 'Chat Monitoring';
require_once __DIR__ . '/../includes/header.php';
$active = 'chat_monitor.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Chats</span>
                <h1>Order chat monitoring</h1>
                <p>Read recent customer, restaurant, and rider conversations for support oversight.</p>
            </div>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Sender</th><th>Receiver</th><th>Message</th><th>Time</th><th>Open</th></tr></thead>
                <tbody>
                <?php foreach ($messages as $message): ?>
                    <tr>
                        <td><?= e($message['order_number']) ?></td>
                        <td><?= e($message['sender_type'] . ' #' . $message['sender_id']) ?></td>
                        <td><?= e($message['receiver_type'] . ' #' . $message['receiver_id']) ?></td>
                        <td><?= e($message['message']) ?></td>
                        <td><?= e(date('d M Y, h:i A', strtotime($message['created_at']))) ?></td>
                        <td><a class="btn btn-ghost btn-small" href="<?= url('chat.php?order_id=' . $message['order_id'] . '&with=' . $message['sender_type']) ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$messages): ?>
                    <tr><td colspan="6">No chat messages yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
