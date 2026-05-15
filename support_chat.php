<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$errors = [];

if (is_post()) {
    verify_csrf();
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        $errors[] = 'Please type a message.';
    } elseif (strlen($message) > 1000) {
        $errors[] = 'Message is too long.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO support_messages (user_id, sender_type, message) VALUES (?, ?, ?)');
        $stmt->execute([$user['id'], 'customer', $message]);

        $admins = $pdo->query('SELECT id FROM admins')->fetchAll();
        foreach ($admins as $adminRow) {
            create_notification($pdo, 'admin', $adminRow['id'], 'New support message', $user['name'] . ' sent a support chat message.', 'admin/support.php?user_id=' . $user['id']);
        }

        set_flash('success', 'Message sent to support.');
        redirect('support_chat.php');
    }
}

$stmt = $pdo->prepare(
    'SELECT sm.*, a.name AS admin_name
     FROM support_messages sm
     LEFT JOIN admins a ON a.id = sm.admin_id
     WHERE sm.user_id = ?
     ORDER BY sm.created_at ASC'
);
$stmt->execute([$user['id']]);
$messages = $stmt->fetchAll();

$page_title = 'Support Chat';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Support</span>
                <h1>Support chat</h1>
                <p>Send a message to the Muncho admin team.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="card card-body chat-box">
            <?php foreach ($messages as $message): ?>
                <div class="chat-bubble <?= $message['sender_type'] === 'customer' ? 'from-customer' : 'from-admin' ?>">
                    <strong><?= $message['sender_type'] === 'customer' ? 'You' : e($message['admin_name'] ?: 'Admin') ?></strong>
                    <p><?= e($message['message']) ?></p>
                    <span><?= e(date('d M, h:i A', strtotime($message['created_at']))) ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$messages): ?>
                <p class="help-text">No messages yet. Start the conversation below.</p>
            <?php endif; ?>
        </div>

        <form class="card card-body form-grid" method="post" style="margin-top: 18px;">
            <?= csrf_field() ?>
            <div class="field">
                <label>Message</label>
                <textarea name="message" required placeholder="How can we help?"></textarea>
            </div>
            <button class="btn btn-primary" type="submit">Send message</button>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
