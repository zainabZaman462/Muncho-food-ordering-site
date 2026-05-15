<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);

if (is_post()) {
    verify_csrf();
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE recipient_type = 'seller' AND recipient_id = ?");
    $stmt->execute([$restaurant['id']]);
    set_flash('success', 'Notifications marked as read.');
    redirect('seller/notifications.php');
}

$stmt = $pdo->prepare(
    "SELECT * FROM notifications
     WHERE recipient_type = 'seller' AND recipient_id = ?
     ORDER BY created_at DESC
     LIMIT 80"
);
$stmt->execute([$restaurant['id']]);
$notifications = $stmt->fetchAll();

$page_title = 'Seller Notifications';
require_once __DIR__ . '/../includes/header.php';
$active = 'notifications.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Notification Center</span>
                <h1>Restaurant notifications</h1>
                <p>New order alerts, order cancellations, review alerts, low-stock notes, and admin announcements.</p>
            </div>
            <form method="post"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Mark all read</button></form>
        </div>

        <div class="grid">
            <?php foreach ($notifications as $notification): ?>
                <article class="card card-body notification-card <?= $notification['is_read'] ? 'is-read' : '' ?>">
                    <div>
                        <span class="badge badge-<?= $notification['is_read'] ? 'neutral' : 'warning' ?>"><?= $notification['is_read'] ? 'Read' : 'Unread' ?></span>
                        <h2><?= e($notification['title']) ?></h2>
                        <p><?= e($notification['message']) ?></p>
                        <span class="help-text"><?= e(date('d M Y, h:i A', strtotime($notification['created_at']))) ?></span>
                    </div>
                    <?php if ($notification['link']): ?>
                        <a class="btn btn-ghost btn-small" href="<?= url($notification['link']) ?>">Open</a>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php if (!$notifications): ?>
                <div class="card empty-state">No notifications yet.</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
