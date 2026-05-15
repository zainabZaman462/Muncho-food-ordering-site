<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$logs = $pdo->query('SELECT * FROM email_logs ORDER BY created_at DESC LIMIT 250')->fetchAll();

$page_title = 'Email Logs';
require_once __DIR__ . '/../includes/header.php';
$active = 'email_logs.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Email</span>
                <h1>Email logs</h1>
                <p>PHPMailer-ready notification logs with Gmail SMTP placeholders for your FYP demo.</p>
            </div>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Recipient</th><th>Subject</th><th>Status</th><th>Error / Note</th><th>Time</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e($log['recipient_email']) ?><br><span class="help-text"><?= e($log['recipient_type']) ?> #<?= (int) $log['recipient_id'] ?></span></td>
                        <td><?= e($log['subject']) ?></td>
                        <td><span class="badge badge-<?= status_class($log['status']) ?>"><?= e($log['status']) ?></span></td>
                        <td><?= e($log['error_message']) ?></td>
                        <td><?= e(date('d M Y, h:i A', strtotime($log['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$logs): ?>
                    <tr><td colspan="5">No email logs yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
