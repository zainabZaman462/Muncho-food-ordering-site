<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS admin_login_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NULL,
        email VARCHAR(150) NOT NULL,
        ip_address VARCHAR(64) NULL,
        user_agent VARCHAR(255) NULL,
        success TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_admin_login_logs_created (created_at),
        INDEX idx_admin_login_logs_email (email)
    ) ENGINE=InnoDB"
);

$logs = $pdo->query(
    'SELECT l.*, a.name AS admin_name
     FROM admin_login_logs l
     LEFT JOIN admins a ON a.id = l.admin_id
     ORDER BY l.created_at DESC
     LIMIT 100'
)->fetchAll();

$page_title = 'Security Activity';
require_once __DIR__ . '/../includes/header.php';
$active = 'activity.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Security</span>
                <h1>Login activity logs</h1>
                <p>Monitor admin login attempts for security and audit visibility.</p>
            </div>
        </div>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Admin</th><th>Email</th><th>IP address</th><th>Status</th><th>User agent</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e($log['admin_name'] ?: 'Unknown') ?></td>
                        <td><?= e($log['email']) ?></td>
                        <td><?= e($log['ip_address'] ?: 'Local') ?></td>
                        <td><span class="badge badge-<?= $log['success'] ? 'success' : 'danger' ?>"><?= $log['success'] ? 'Successful' : 'Failed' ?></span></td>
                        <td><span class="help-text"><?= e($log['user_agent']) ?></span></td>
                        <td><?= e(date('d M Y, h:i A', strtotime($log['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$logs): ?>
                    <tr><td colspan="6">No login activity yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
