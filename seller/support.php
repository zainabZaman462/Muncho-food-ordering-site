<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$errors = [];

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS seller_support_tickets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        restaurant_id INT NOT NULL,
        admin_id INT NULL,
        sender_type ENUM('seller', 'admin') NOT NULL,
        subject VARCHAR(160) NOT NULL DEFAULT 'Restaurant support',
        message TEXT NOT NULL,
        status ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_seller_support_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE,
        CONSTRAINT fk_seller_support_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL,
        INDEX idx_seller_support_restaurant_created (restaurant_id, created_at)
    ) ENGINE=InnoDB"
);

if (is_post()) {
    verify_csrf();
    $subject = trim($_POST['subject'] ?? 'Restaurant support');
    $message = trim($_POST['message'] ?? '');
    if ($message === '') {
        $errors[] = 'Please type your support message.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO seller_support_tickets (restaurant_id, sender_type, subject, message) VALUES (?, ?, ?, ?)');
        $stmt->execute([$restaurant['id'], 'seller', $subject ?: 'Restaurant support', $message]);
        create_notification($pdo, 'admin', 1, 'Seller support request', $restaurant['name'] . ' sent a support message.', 'admin/support.php');
        set_flash('success', 'Support message sent to admin.');
        redirect('seller/support.php');
    }
}

$stmt = $pdo->prepare(
    'SELECT sst.*, a.name AS admin_name
     FROM seller_support_tickets sst
     LEFT JOIN admins a ON a.id = sst.admin_id
     WHERE sst.restaurant_id = ?
     ORDER BY sst.created_at DESC'
);
$stmt->execute([$restaurant['id']]);
$messages = $stmt->fetchAll();

$page_title = 'Seller Support';
require_once __DIR__ . '/../includes/header.php';
$active = 'support.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Support</span>
                <h1>Contact admin</h1>
                <p>Ask admin for help, report customer issues, or open support tickets for restaurant operations.</p>
            </div>
        </div>

        <?php if ($errors): ?><div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>

        <div class="grid grid-2 admin-lower-grid">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <h2>New support ticket</h2>
                <div class="field"><label>Subject</label><input name="subject" placeholder="Order issue, payment question, menu approval..."></div>
                <div class="field"><label>Message</label><textarea name="message" required></textarea></div>
                <button class="btn btn-primary" type="submit">Send to admin</button>
            </form>

            <div class="card card-body">
                <h2>Ticket history</h2>
                <div class="admin-mini-list">
                    <?php foreach ($messages as $message): ?>
                        <div class="seller-support-message <?= $message['sender_type'] === 'seller' ? 'from-seller' : '' ?>">
                            <strong><?= e($message['subject']) ?> - <?= e(ucfirst($message['sender_type'])) ?></strong>
                            <span><?= e($message['message']) ?></span>
                            <small class="help-text"><?= e(date('d M Y, h:i A', strtotime($message['created_at']))) ?></small>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$messages): ?><p class="help-text">No support tickets yet.</p><?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
