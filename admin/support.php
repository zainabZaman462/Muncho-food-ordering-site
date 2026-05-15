<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$selectedUserId = (int) ($_GET['user_id'] ?? 0);
$errors = [];

if (is_post()) {
    verify_csrf();
    $selectedUserId = (int) ($_POST['user_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');

    $stmt = $pdo->prepare('SELECT id, name FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$selectedUserId]);
    $customer = $stmt->fetch();

    if (!$customer) {
        $errors[] = 'Customer not found.';
    } elseif ($message === '') {
        $errors[] = 'Please type a reply.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO support_messages (user_id, admin_id, sender_type, message) VALUES (?, ?, ?, ?)');
        $stmt->execute([$selectedUserId, $admin['id'], 'admin', $message]);
        create_notification($pdo, 'customer', $selectedUserId, 'Support replied', 'Admin replied to your support chat.', 'support_chat.php');
        set_flash('success', 'Reply sent.');
        redirect('admin/support.php?user_id=' . $selectedUserId);
    }
}

$threads = $pdo->query(
    'SELECT u.id, u.name, u.email, MAX(sm.created_at) AS last_message_at, COUNT(sm.id) AS message_count
     FROM support_messages sm
     JOIN users u ON u.id = sm.user_id
     GROUP BY u.id
     ORDER BY last_message_at DESC'
)->fetchAll();

$messages = [];
$selectedCustomer = null;
if ($selectedUserId > 0) {
    $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$selectedUserId]);
    $selectedCustomer = $stmt->fetch();

    if ($selectedCustomer) {
        $stmt = $pdo->prepare(
            'SELECT sm.*, a.name AS admin_name
             FROM support_messages sm
             LEFT JOIN admins a ON a.id = sm.admin_id
             WHERE sm.user_id = ?
             ORDER BY sm.created_at ASC'
        );
        $stmt->execute([$selectedUserId]);
        $messages = $stmt->fetchAll();
    }
}

$page_title = 'Support Chat';
require_once __DIR__ . '/../includes/header.php';
$active = 'support.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Support</span>
                <h1>Support messages</h1>
                <p>Reply to customer support chats.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2">
            <div class="card card-body">
                <h2>Threads</h2>
                <?php foreach ($threads as $thread): ?>
                    <a class="support-thread <?= $selectedUserId === (int) $thread['id'] ? 'active' : '' ?>" href="<?= url('admin/support.php?user_id=' . $thread['id']) ?>">
                        <strong><?= e($thread['name']) ?></strong>
                        <span><?= (int) $thread['message_count'] ?> messages · <?= e(date('d M, h:i A', strtotime($thread['last_message_at']))) ?></span>
                    </a>
                <?php endforeach; ?>
                <?php if (!$threads): ?>
                    <p class="help-text">No support messages yet.</p>
                <?php endif; ?>
            </div>

            <div>
                <?php if (!$selectedCustomer): ?>
                    <div class="card empty-state">Select a support thread.</div>
                <?php else: ?>
                    <div class="card card-body chat-box">
                        <h2><?= e($selectedCustomer['name']) ?></h2>
                        <?php foreach ($messages as $message): ?>
                            <div class="chat-bubble <?= $message['sender_type'] === 'admin' ? 'from-admin' : 'from-customer' ?>">
                                <strong><?= $message['sender_type'] === 'admin' ? e($message['admin_name'] ?: 'Admin') : e($selectedCustomer['name']) ?></strong>
                                <p><?= e($message['message']) ?></p>
                                <span><?= e(date('d M, h:i A', strtotime($message['created_at']))) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <form class="card card-body form-grid" method="post" style="margin-top: 18px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= (int) $selectedCustomer['id'] ?>">
                        <div class="field">
                            <label>Reply</label>
                            <textarea name="message" required></textarea>
                        </div>
                        <button class="btn btn-primary" type="submit">Send reply</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
