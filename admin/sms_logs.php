<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);
$logs = $pdo->query('SELECT * FROM sms_logs ORDER BY created_at DESC LIMIT 250')->fetchAll();

$page_title = 'SMS Logs';
require_once __DIR__ . '/../includes/header.php';
$active = 'sms_logs.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">SMS Simulation</span>
                <h1>SMS logs</h1>
                <p>Simulated SMS messages for order placed, rider assigned, and order delivered events.</p>
            </div>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Recipient</th><th>Type</th><th>Message</th><th>Status</th><th>Time</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e($log['recipient_phone']) ?></td>
                        <td><?= e($log['recipient_type']) ?> #<?= (int) $log['recipient_id'] ?></td>
                        <td><?= e($log['message']) ?></td>
                        <td><span class="badge badge-<?= status_class($log['status']) ?>"><?= e($log['status']) ?></span></td>
                        <td><?= e(date('d M Y, h:i A', strtotime($log['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$logs): ?>
                    <tr><td colspan="5">No SMS logs yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
