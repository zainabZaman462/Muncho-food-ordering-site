<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$discountCode = trim($_GET['discount_code'] ?? '');

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $menuItemId = (int) ($_POST['menu_item_id'] ?? 0);
        $quantity = max(1, min(20, (int) ($_POST['quantity'] ?? 1)));
        $itemNote = substr(trim($_POST['item_note'] ?? ''), 0, 255);

        $stmt = $pdo->prepare(
            "SELECT mi.*, r.id AS restaurant_id, r.name AS restaurant_name
             FROM menu_items mi
             JOIN restaurants r ON r.id = mi.restaurant_id
             WHERE mi.id = ? AND mi.is_available = 1 AND r.status = 'approved'"
        );
        $stmt->execute([$menuItemId]);
        $item = $stmt->fetch();

        if (!$item) {
            set_flash('error', 'This menu item is not available.');
            redirect('restaurants.php');
        }

        $existing = cart_items($pdo, $user['id']);
        if ($existing && (int) $existing[0]['restaurant_id'] !== (int) $item['restaurant_id']) {
            set_flash('error', 'Your cart can contain items from one restaurant at a time.');
            redirect('menu.php?id=' . $item['restaurant_id']);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO cart (user_id, menu_item_id, quantity, item_note)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                quantity = LEAST(quantity + VALUES(quantity), 20),
                item_note = CASE WHEN VALUES(item_note) <> "" THEN VALUES(item_note) ELSE item_note END'
        );
        $stmt->execute([$user['id'], $menuItemId, $quantity, $itemNote]);

        set_flash('success', 'Item added to cart.');
        redirect('cart.php');
    }

    if ($action === 'update') {
        $removeCartId = (int) ($_POST['remove_cart_id'] ?? 0);
        if ($removeCartId > 0) {
            $stmt = $pdo->prepare('DELETE FROM cart WHERE id = ? AND user_id = ?');
            $stmt->execute([$removeCartId, $user['id']]);
            set_flash('success', 'Item removed from cart.');
            redirect('cart.php');
        }

        foreach ($_POST['quantities'] ?? [] as $cartId => $quantity) {
            $cartId = (int) $cartId;
            $quantity = (int) $quantity;
            $itemNote = substr(trim($_POST['notes'][$cartId] ?? ''), 0, 255);

            if ($quantity <= 0) {
                $stmt = $pdo->prepare('DELETE FROM cart WHERE id = ? AND user_id = ?');
                $stmt->execute([$cartId, $user['id']]);
            } else {
                $stmt = $pdo->prepare('UPDATE cart SET quantity = ?, item_note = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([min(20, $quantity), $itemNote, $cartId, $user['id']]);
            }
        }

        set_flash('success', 'Cart updated.');
        redirect('cart.php');
    }

    if ($action === 'remove') {
        $cartId = (int) ($_POST['cart_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM cart WHERE id = ? AND user_id = ?');
        $stmt->execute([$cartId, $user['id']]);
        set_flash('success', 'Item removed from cart.');
        redirect('cart.php');
    }
}

$items = cart_items($pdo, $user['id']);
$summary = cart_summary($items);
$canCheckout = $items && $summary['subtotal'] >= $summary['min_order'];
$previewDiscount = $items ? find_valid_discount($pdo, $discountCode, $summary['restaurant_id'], $summary['subtotal']) : null;
$previewDiscountValue = discount_amount($previewDiscount, $summary['subtotal'] ?? 0);
$checkoutUrl = 'checkout.php' . ($discountCode !== '' ? '?discount_code=' . urlencode($discountCode) : '');

$page_title = 'Cart';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Cart</span>
                <h1>Your food cart</h1>
                <p>Update item quantities before checkout.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('restaurants.php') ?>">Add more food</a>
        </div>

        <?php if (!$items): ?>
            <div class="card empty-state">
                Your cart is empty. Browse restaurants to add your first meal.
            </div>
        <?php else: ?>
            <div class="grid grid-2">
                <form class="card card-body" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update">
                    <h2><?= e($summary['restaurant_name']) ?></h2>
                    <?php foreach ($items as $item): ?>
                        <div class="cart-row">
                            <img src="<?= e(optimized_image($item['image_url'], 180, 62)) ?>" alt="<?= e($item['name']) ?>" width="180" height="120" loading="lazy" decoding="async">
                            <div>
                                <h3><?= e($item['name']) ?></h3>
                                <p><?= format_money($item['price']) ?> each</p>
                                <?php if (!$item['is_available']): ?>
                                    <span class="badge badge-danger">Currently unavailable</span>
                                <?php endif; ?>
                                <label class="cart-note-field">
                                    <span>Customization note</span>
                                    <input name="notes[<?= (int) $item['cart_id'] ?>]" value="<?= e($item['item_note']) ?>" placeholder="No onions, extra sauce, less spicy">
                                </label>
                            </div>
                            <div class="actions cart-row-actions">
                                <div class="quantity-control" data-quantity>
                                    <button type="button" data-qty-minus>-</button>
                                    <input type="number" name="quantities[<?= (int) $item['cart_id'] ?>]" min="0" max="20" value="<?= (int) $item['quantity'] ?>">
                                    <button type="button" data-qty-plus>+</button>
                                </div>
                                <button class="btn btn-ghost btn-small" type="submit" name="remove_cart_id" value="<?= (int) $item['cart_id'] ?>" data-confirm="Remove this item from cart?">Remove</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="actions" style="margin-top: 16px;">
                        <button class="btn btn-primary" type="submit">Update cart</button>
                    </div>
                </form>

                <div class="summary card card-body">
                    <h2>Order summary</h2>
                    <div class="summary-line">
                        <span>Subtotal</span>
                        <strong><?= format_money($summary['subtotal']) ?></strong>
                    </div>
                    <div class="summary-line">
                        <span>Delivery fee</span>
                        <strong><?= format_money($summary['delivery_fee']) ?></strong>
                    </div>
                    <form class="coupon-mini-form" method="get">
                        <label for="discount_code">Coupon code</label>
                        <div>
                            <input id="discount_code" name="discount_code" value="<?= e($discountCode) ?>" placeholder="WELCOME200">
                            <button class="btn btn-ghost btn-small" type="submit">Apply</button>
                        </div>
                        <?php if ($discountCode !== '' && !$previewDiscount): ?>
                            <span class="help-text">This coupon is not valid for the current cart.</span>
                        <?php elseif ($previewDiscountValue > 0): ?>
                            <span class="help-text">Coupon applied: -<?= format_money($previewDiscountValue) ?></span>
                        <?php endif; ?>
                    </form>
                    <div class="summary-line">
                        <span>Minimum order</span>
                        <strong><?= format_money($summary['min_order']) ?></strong>
                    </div>
                    <?php if ($previewDiscountValue > 0): ?>
                        <div class="summary-line">
                            <span>Discount</span>
                            <strong>-<?= format_money($previewDiscountValue) ?></strong>
                        </div>
                    <?php endif; ?>
                    <div class="summary-line summary-total">
                        <span>Total</span>
                        <span><?= format_money($summary['subtotal'] + $summary['delivery_fee'] - $previewDiscountValue) ?></span>
                    </div>

                    <?php if (!$canCheckout): ?>
                        <div class="alert badge-warning">
                            Add <?= format_money($summary['min_order'] - $summary['subtotal']) ?> more to reach the minimum order.
                        </div>
                    <?php endif; ?>

                    <?php if ($canCheckout): ?>
                        <a class="btn btn-primary btn-block" href="<?= url($checkoutUrl) ?>">Checkout</a>
                    <?php else: ?>
                        <button class="btn btn-primary btn-block" type="button" disabled>Checkout</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
