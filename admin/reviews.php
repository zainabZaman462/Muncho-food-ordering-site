<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

if (is_post()) {
    verify_csrf();
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    $stmt = $pdo->prepare('DELETE FROM reviews WHERE id = ?');
    $stmt->execute([$reviewId]);
    set_flash('success', 'Review removed.');
    redirect('admin/reviews.php');
}

$q = trim($_GET['q'] ?? '');
$ratingFilter = (int) ($_GET['rating'] ?? 0);
$whereParts = [];
$params = [];
if ($q !== '') {
    $whereParts[] = '(u.name LIKE ? OR r.name LIKE ? OR rv.comment LIKE ?)';
    $term = '%' . $q . '%';
    array_push($params, $term, $term, $term);
}
if ($ratingFilter >= 1 && $ratingFilter <= 5) {
    $whereParts[] = 'rv.rating = ?';
    $params[] = $ratingFilter;
}
$where = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$stmt = $pdo->prepare(
    "SELECT rv.*, u.name AS customer_name, u.email AS customer_email, r.name AS restaurant_name
     FROM reviews rv
     JOIN users u ON u.id = rv.user_id
     JOIN restaurants r ON r.id = rv.restaurant_id
     $where
     ORDER BY rv.created_at DESC"
);
$stmt->execute($params);
$reviews = $stmt->fetchAll();

$complaints = $pdo->query(
    "SELECT sm.*, u.name AS customer_name, u.email AS customer_email
     FROM support_messages sm
     JOIN users u ON u.id = sm.user_id
     WHERE sm.sender_type = 'customer'
     ORDER BY sm.created_at DESC
     LIMIT 8"
)->fetchAll();

$page_title = 'Reviews and Complaints';
require_once __DIR__ . '/../includes/header.php';
$active = 'reviews.php';
?>

<section class="container dashboard-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-page-header">
            <div>
                <span class="eyebrow">Moderation</span>
                <h1>Reviews and complaints</h1>
                <p>Moderate customer reviews, fake feedback, and support complaints.</p>
            </div>
        </div>

        <form class="filter-bar" method="get" style="margin-bottom: 22px;">
            <input name="q" value="<?= e($q) ?>" placeholder="Search customer, restaurant, comment">
            <select name="rating">
                <option value="0">All ratings</option>
                <?php for ($rating = 5; $rating >= 1; $rating--): ?>
                    <option value="<?= $rating ?>" <?= $ratingFilter === $rating ? 'selected' : '' ?>><?= $rating ?> stars</option>
                <?php endfor; ?>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="<?= url('admin/reviews.php') ?>">Reset</a>
        </form>

        <div class="table-wrap admin-table-wrap">
            <table>
                <thead><tr><th>Customer</th><th>Restaurant</th><th>Rating</th><th>Review</th><th>Date</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($reviews as $review): ?>
                    <tr>
                        <td><?= e($review['customer_name']) ?><br><span class="help-text"><?= e($review['customer_email']) ?></span></td>
                        <td><?= e($review['restaurant_name']) ?></td>
                        <td><span class="badge badge-warning"><?= (int) $review['rating'] ?>/5</span></td>
                        <td><?= e($review['comment']) ?></td>
                        <td><?= e(date('d M Y', strtotime($review['created_at']))) ?></td>
                        <td>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="review_id" value="<?= (int) $review['id'] ?>">
                                <button class="btn btn-danger btn-small" type="submit" data-confirm="Remove this review?">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$reviews): ?>
                    <tr><td colspan="6">No reviews found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="section-header admin-section-header">
            <div>
                <h2>Recent complaints</h2>
                <p>Latest customer support messages that may need admin action.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('admin/support.php') ?>">Open support</a>
        </div>

        <div class="admin-mini-list card card-body">
            <?php foreach ($complaints as $message): ?>
                <a href="<?= url('admin/support.php?user_id=' . $message['user_id']) ?>">
                    <strong><?= e($message['customer_name']) ?> - <?= e(date('d M, h:i A', strtotime($message['created_at']))) ?></strong>
                    <span><?= e($message['message']) ?></span>
                </a>
            <?php endforeach; ?>
            <?php if (!$complaints): ?>
                <p class="help-text">No complaints yet.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
