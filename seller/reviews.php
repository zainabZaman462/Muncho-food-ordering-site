<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS review_replies (
        id INT AUTO_INCREMENT PRIMARY KEY,
        review_id INT NOT NULL UNIQUE,
        restaurant_id INT NOT NULL,
        reply TEXT NOT NULL,
        is_reported TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_review_replies_review FOREIGN KEY (review_id) REFERENCES reviews(id) ON DELETE CASCADE,
        CONSTRAINT fk_review_replies_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
    ) ENGINE=InnoDB"
);

if (is_post()) {
    verify_csrf();
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    $stmt = $pdo->prepare('SELECT id FROM reviews WHERE id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$reviewId, $restaurant['id']]);
    if ($stmt->fetch()) {
        if ($action === 'reply') {
            $reply = trim($_POST['reply'] ?? '');
            if ($reply !== '') {
                $stmt = $pdo->prepare(
                    'INSERT INTO review_replies (review_id, restaurant_id, reply)
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE reply = VALUES(reply), updated_at = CURRENT_TIMESTAMP'
                );
                $stmt->execute([$reviewId, $restaurant['id'], $reply]);
                set_flash('success', 'Review reply saved.');
            }
        }
        if ($action === 'report') {
            $stmt = $pdo->prepare(
                'INSERT INTO review_replies (review_id, restaurant_id, reply, is_reported)
                 VALUES (?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE is_reported = 1'
            );
            $stmt->execute([$reviewId, $restaurant['id'], 'Reported to admin for review.']);
            create_notification($pdo, 'admin', 1, 'Review reported', $restaurant['name'] . ' reported a review as suspicious.', 'admin/reviews.php');
            set_flash('success', 'Review reported to admin.');
        }
    }
    redirect('seller/reviews.php');
}

$stmt = $pdo->prepare(
    'SELECT rv.*, u.name AS customer_name, o.order_number, rr.reply, rr.is_reported
     FROM reviews rv
     JOIN users u ON u.id = rv.user_id
     JOIN orders o ON o.id = rv.order_id
     LEFT JOIN review_replies rr ON rr.review_id = rv.id
     WHERE rv.restaurant_id = ?
     ORDER BY rv.created_at DESC'
);
$stmt->execute([$restaurant['id']]);
$reviews = $stmt->fetchAll();

$page_title = 'Restaurant Reviews';
require_once __DIR__ . '/../includes/header.php';
$active = 'reviews.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="section-header">
            <div>
                <span class="eyebrow">Reviews</span>
                <h1>Customer reviews</h1>
                <p>Read customer feedback for delivered orders.</p>
            </div>
            <span class="badge badge-success"><?= e(avg_rating($pdo, $restaurant['id'])) ?> average</span>
        </div>

        <?php if (!$reviews): ?>
            <div class="card empty-state">No reviews yet.</div>
        <?php else: ?>
            <div class="grid grid-2">
                <?php foreach ($reviews as $review): ?>
                    <article class="card card-body">
                        <div class="meta-row">
                            <span class="badge badge-success"><?= (int) $review['rating'] ?> / 5</span>
                            <span><?= e($review['order_number']) ?></span>
                        </div>
                        <h3><?= e($review['customer_name']) ?></h3>
                        <p><?= e($review['comment']) ?></p>
                        <?php if ($review['reply']): ?>
                            <div class="alert badge-success"><strong>Your reply:</strong> <?= e($review['reply']) ?></div>
                        <?php endif; ?>
                        <?php if ($review['is_reported']): ?>
                            <span class="badge badge-warning">Reported to admin</span>
                        <?php endif; ?>
                        <form class="form-grid" method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reply">
                            <input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>">
                            <textarea name="reply" placeholder="Reply professionally to this customer..."><?= e($review['reply'] ?? '') ?></textarea>
                            <div class="actions">
                                <button class="btn btn-primary btn-small" type="submit">Save reply</button>
                            </div>
                        </form>
                        <form method="post" style="margin-top: 8px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="report">
                            <input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>">
                            <button class="btn btn-ghost btn-small" type="submit">Report fake review</button>
                        </form>
                        <p class="help-text"><?= e(date('d M Y', strtotime($review['created_at']))) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
