<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$errors = [];

if (is_post()) {
    verify_csrf();
    $audience = $_POST['audience'] ?? 'customers';
    $title = trim($_POST['title'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $link = trim($_POST['link'] ?? '');

    if ($title === '' || $message === '') {
        $errors[] = 'Title and message are required.';
    }

    if (!$errors) {
        $recipients = [];
        if ($audience === 'customers') {
            $recipients = $pdo->query("SELECT id, 'customer' AS type FROM users WHERE status = 'active'")->fetchAll();
        } elseif ($audience === 'restaurants') {
            $recipients = $pdo->query("SELECT id, 'seller' AS type FROM restaurants WHERE status = 'approved'")->fetchAll();
        } elseif ($audience === 'admins') {
            $recipients = $pdo->query("SELECT id, 'admin' AS type FROM admins")->fetchAll();
        } else {
            $customers = $pdo->query("SELECT id, 'customer' AS type FROM users WHERE status = 'active'")->fetchAll();
            $restaurants = $pdo->query("SELECT id, 'seller' AS type FROM restaurants WHERE status = 'approved'")->fetchAll();
            $recipients = array_merge($customers, $restaurants);
        }

        foreach ($recipients as $recipient) {
            create_notification($pdo, $recipient['type'], $recipient['id'], $title, $message, $link ?: null);
        }

        set_flash('success', 'Notification sent to ' . count($recipients) . ' recipients.');
        redirect('admin/notifications.php');
    }
}

$recentNotifications = $pdo->query(
    'SELECT *
     FROM notifications
     ORDER BY created_at DESC
     LIMIT 20'
)->fetchAll();

$page_title = 'Notification Management';
require_once __DIR__ . '/../includes/header.php';
$active = 'notifications.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Broadcast Center</span>
                <h1>Notification management</h1>
                <p>Send platform announcements, offers, restaurant alerts, and user notifications.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2 admin-lower-grid">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <h2>Send announcement</h2>
                <div class="field">
                    <label>Audience</label>
                    <select name="audience">
                        <option value="customers">Active customers</option>
                        <option value="restaurants">Approved restaurants</option>
                        <option value="all">Customers and restaurants</option>
                        <option value="admins">Admins</option>
                    </select>
                </div>
                <div class="field">
                    <label>Title</label>
                    <input name="title" maxlength="160" placeholder="Weekend offer is live" required>
                </div>
                <div class="field">
                    <label>Message</label>
                    <textarea name="message" maxlength="500" placeholder="Tell users what changed or what offer is available..." required></textarea>
                </div>
                <div class="field">
                    <label>Link</label>
                    <input name="link" placeholder="index.php#offers">
                </div>
                <button class="btn btn-primary" type="submit">Send notification</button>
            </form>

            <div class="card card-body">
                <h2>Notification types</h2>
                <div class="admin-checklist">
                    <span class="badge badge-success">Order updates</span>
                    <span class="badge badge-info">Offer announcements</span>
                    <span class="badge badge-warning">Restaurant alerts</span>
                    <span class="badge badge-neutral">Admin reminders</span>
                </div>
                <p class="help-text">Order placed, accepted, delivered, and admin alert notifications are also created automatically by the platform workflows.</p>
            </div>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Recent notifications</h2>
                <p>Last messages sent by the platform.</p>
            </div>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Recipient</th><th>Title</th><th>Message</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($recentNotifications as $notification): ?>
                    <tr>
                        <td><?= e($notification['recipient_type']) ?> #<?= (int) $notification['recipient_id'] ?></td>
                        <td><?= e($notification['title']) ?></td>
                        <td><?= e($notification['message']) ?></td>
                        <td><span class="badge badge-<?= $notification['is_read'] ? 'neutral' : 'warning' ?>"><?= $notification['is_read'] ? 'Read' : 'Unread' ?></span></td>
                        <td><?= e(date('d M Y, h:i A', strtotime($notification['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recentNotifications): ?>
                    <tr><td colspan="5">No notifications yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
