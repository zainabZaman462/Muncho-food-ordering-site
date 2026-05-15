<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$orderId = (int) ($_GET['order_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT o.*, r.name AS restaurant_name, r.location AS restaurant_location
     FROM orders o
     JOIN restaurants r ON r.id = o.restaurant_id
     WHERE o.id = ? AND o.user_id = ?
     LIMIT 1'
);
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    set_flash('error', 'Invoice not found.');
    redirect('orders.php');
}

$stmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
$stmt->execute([$order['id']]);
$items = $stmt->fetchAll();
$payment = latest_payment_for_order($pdo, $order['id']);

$page_title = 'Invoice ' . $order['order_number'];
require_once __DIR__ . '/includes/header.php';
?>

<section class="section invoice-section">
    <div class="container">
        <div class="section-header no-print">
            <div>
                <span class="eyebrow">Invoice</span>
                <h1><?= e($order['order_number']) ?></h1>
                <p>Use the print button to save this invoice as PDF from the browser.</p>
            </div>
            <div class="actions">
                <button class="btn btn-primary" type="button" onclick="window.print()">Download / Print</button>
                <a class="btn btn-ghost" href="<?= url('orders.php') ?>">Back to orders</a>
            </div>
        </div>

        <article class="card card-body invoice-card">
            <div class="invoice-head">
                <div>
                    <span class="brand invoice-brand">
                        <span class="brand-mark" aria-hidden="true">
                            <svg viewBox="0 0 24 24" role="img">
                                <path d="M7 3h10a4 4 0 0 1 4 4v1H3V7a4 4 0 0 1 4-4Z"></path>
                                <path d="M4 10h16l-1.2 8.2A3 3 0 0 1 15.8 21H8.2a3 3 0 0 1-3-2.8L4 10Z"></path>
                                <path d="M9 14h6"></path>
                            </svg>
                        </span>
                        <span>Muncho</span>
                    </span>
                    <p>Online Food Ordering System</p>
                </div>
                <div>
                    <strong>Invoice</strong>
                    <span><?= e($order['order_number']) ?></span>
                    <span><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></span>
                </div>
            </div>

            <div class="invoice-meta">
                <div>
                    <h3>Customer</h3>
                    <p><?= e($user['name']) ?></p>
                    <p><?= e($user['email']) ?></p>
                    <p><?= e($order['delivery_address']) ?></p>
                </div>
                <div>
                    <h3>Restaurant</h3>
                    <p><?= e($order['restaurant_name']) ?></p>
                    <p><?= e($order['restaurant_location']) ?></p>
                    <p>Status: <?= e($order['order_status']) ?></p>
                </div>
                <div>
                    <h3>Payment</h3>
                    <p><?= e($order['payment_method']) ?></p>
                    <p><?= e($order['payment_status']) ?></p>
                    <?php if ($payment): ?>
                        <p><?= e($payment['transaction_id']) ?></p>
                    <?php elseif (!empty($order['payment_transaction_id'])): ?>
                        <p><?= e($order['payment_transaction_id']) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($order['delivery_time_slot'])): ?>
                        <p><?= e($order['delivery_time_slot']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-wrap invoice-table">
                <table>
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Price</th>
                            <th>Qty</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <strong><?= e($item['item_name']) ?></strong>
                                    <?php if (!empty($item['item_note'])): ?>
                                        <span class="help-text">Note: <?= e($item['item_note']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= format_money($item['price']) ?></td>
                                <td><?= (int) $item['quantity'] ?></td>
                                <td><?= format_money($item['item_total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="invoice-totals">
                <div class="summary-line"><span>Subtotal</span><strong><?= format_money($order['subtotal']) ?></strong></div>
                <div class="summary-line"><span>Delivery fee</span><strong><?= format_money($order['delivery_fee']) ?></strong></div>
                <div class="summary-line"><span>Discount</span><strong>-<?= format_money($order['discount_amount']) ?></strong></div>
                <div class="summary-line summary-total"><span>Total</span><span><?= format_money($order['total']) ?></span></div>
            </div>
        </article>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
