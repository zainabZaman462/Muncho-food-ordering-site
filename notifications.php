<?php
require_once __DIR__ . '/includes/init.php';

$currentCustomer = customer($pdo);
$currentSeller = seller($pdo);
$currentAdmin = admin_user($pdo);
$currentRider = rider($pdo);

$recipientType = null;
$recipientId = null;

if ($currentCustomer) {
    $recipientType = 'customer';
    $recipientId = (int) $currentCustomer['id'];
} elseif ($currentSeller) {
    $recipientType = 'seller';
    $recipientId = (int) $currentSeller['id'];
} elseif ($currentAdmin) {
    $recipientType = 'admin';
    $recipientId = (int) $currentAdmin['id'];
} elseif ($currentRider) {
    $recipientType = 'rider';
    $recipientId = (int) $currentRider['id'];
} else {
    set_flash('error', 'Please login to view notifications.');
    redirect('login.php');
}

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'read_all') {
        $stmt = $pdo->prepare(
            'UPDATE notifications
             SET is_read = 1
             WHERE recipient_type = ? AND recipient_id = ?'
        );
        $stmt->execute([$recipientType, $recipientId]);
        set_flash('success', 'All notifications marked as read.');
    }

    if ($action === 'read_one') {
        $notificationId = (int) ($_POST['notification_id'] ?? 0);
        $stmt = $pdo->prepare(
            'UPDATE notifications
             SET is_read = 1
             WHERE id = ? AND recipient_type = ? AND recipient_id = ?'
        );
        $stmt->execute([$notificationId, $recipientType, $recipientId]);
        set_flash('success', 'Notification marked as read.');
    }

    redirect('notifications.php');
}

$stmt = $pdo->prepare(
    'SELECT *
     FROM notifications
     WHERE recipient_type = ? AND recipient_id = ?
     ORDER BY is_read ASC, created_at DESC
     LIMIT 50'
);
$stmt->execute([$recipientType, $recipientId]);
$notifications = $stmt->fetchAll();

$page_title = 'Notifications';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Notifications</span>
                <h1>Activity center</h1>
                <p>Order updates, approval alerts, and platform messages appear here.</p>
            </div>
            <?php if ($notifications): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="read_all">
                    <button class="btn btn-ghost" type="submit">Mark all read</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (!$notifications): ?>
            <div class="card empty-state">No notifications yet.</div>
        <?php else: ?>
            <div class="grid">
                <?php foreach ($notifications as $notification): ?>
                    <article class="card card-body notification-card <?= $notification['is_read'] ? 'is-read' : '' ?>">
                        <div>
                            <span class="badge <?= $notification['is_read'] ? '' : 'badge-info' ?>"><?= $notification['is_read'] ? 'Read' : 'New' ?></span>
                            <h2><?= e($notification['title']) ?></h2>
                            <p><?= e($notification['message']) ?></p>
                            <p class="help-text"><?= e(date('d M Y, h:i A', strtotime($notification['created_at']))) ?></p>
                        </div>
                        <div class="actions">
                            <?php if ($notification['link']): ?>
                                <a class="btn btn-primary btn-small" href="<?= url($notification['link']) ?>">Open</a>
                            <?php endif; ?>
                            <?php if (!$notification['is_read']): ?>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="read_one">
                                    <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                                    <button class="btn btn-ghost btn-small" type="submit">Mark read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
