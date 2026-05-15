<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$orderId = (int) ($_GET['order_id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT o.*, r.name AS restaurant_name
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.id = ? AND o.user_id = ? AND o.order_status = 'Delivered'
     LIMIT 1"
);
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('error', 'Only delivered orders can be reviewed.');
    redirect('orders.php');
}

$stmt = $pdo->prepare('SELECT * FROM reviews WHERE order_id = ? LIMIT 1');
$stmt->execute([$orderId]);
$review = $stmt->fetch();
$rating = (int) ($review['rating'] ?? 5);
$comment = $review['comment'] ?? '';
$errors = [];

if (is_post()) {
    verify_csrf();
    $rating = (int) ($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');

    if ($rating < 1 || $rating > 5) {
        $errors[] = 'Please select a rating from 1 to 5.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO reviews (user_id, restaurant_id, order_id, rating, comment)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)'
        );
        $stmt->execute([$user['id'], $order['restaurant_id'], $order['id'], $rating, $comment]);
        set_flash('success', 'Thank you. Your review has been saved.');
        redirect('orders.php');
    }
}

$page_title = 'Review Order';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-shell">
    <div class="container">
        <form class="auth-card" method="post">
            <?= csrf_field() ?>
            <span class="eyebrow">Review</span>
            <h1><?= e($order['restaurant_name']) ?></h1>
            <p>Order <?= e($order['order_number']) ?></p>

            <?php if ($errors): ?>
                <div class="alert badge-danger"><?= e(implode(' ', $errors)) ?></div>
            <?php endif; ?>

            <div class="field">
                <label>Rating</label>
                <div class="rating">
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <input id="rating<?= $i ?>" type="radio" name="rating" value="<?= $i ?>" <?= $rating === $i ? 'checked' : '' ?>>
                        <label for="rating<?= $i ?>"><?= $i ?></label>
                    <?php endfor; ?>
                </div>
            </div>

            <div class="field">
                <label for="comment">Comment</label>
                <textarea id="comment" name="comment" placeholder="Share your experience"><?= e($comment) ?></textarea>
            </div>

            <div class="actions" style="margin-top: 18px;">
                <button class="btn btn-primary" type="submit">Save review</button>
                <a class="btn btn-ghost" href="<?= url('orders.php') ?>">Back to orders</a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
