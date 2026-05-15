<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$items = cart_items($pdo, $user['id']);
$summary = cart_summary($items);
$errors = [];
$discount = null;
$discountValue = 0;
$discountCode = trim($_POST['discount_code'] ?? ($_GET['discount_code'] ?? ''));
$paymentMethods = ['Cash on Delivery', 'Credit Card', 'Debit Card', 'JazzCash', 'Easypaisa', 'Wallet Balance'];

if (empty($_SESSION['checkout_token'])) {
    $_SESSION['checkout_token'] = bin2hex(random_bytes(24));
}
$checkoutToken = $_SESSION['checkout_token'];

if (!$items) {
    set_flash('error', 'Your cart is empty.');
    redirect('restaurants.php');
}

foreach ($items as $item) {
    if (!$item['is_available']) {
        set_flash('error', 'One or more cart items are currently unavailable. Please update your cart.');
        redirect('cart.php');
    }
}

$stmt = $pdo->prepare("SELECT status FROM restaurants WHERE id = ? LIMIT 1");
$stmt->execute([$summary['restaurant_id']]);
if ($stmt->fetchColumn() !== 'approved') {
    set_flash('error', 'This restaurant is not accepting orders right now.');
    redirect('cart.php');
}

if ($summary['subtotal'] < $summary['min_order']) {
    set_flash('error', 'Please reach the restaurant minimum order before checkout.');
    redirect('cart.php');
}

$stmt = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, created_at DESC');
$stmt->execute([$user['id']]);
$addresses = $stmt->fetchAll();

if (is_post()) {
    verify_csrf();

    $submittedCheckoutToken = $_POST['checkout_token'] ?? '';
    if (!$submittedCheckoutToken || !hash_equals($_SESSION['checkout_token'] ?? '', $submittedCheckoutToken)) {
        set_flash('warning', 'This checkout was already processed or expired.');
        redirect('orders.php');
    }

    $addressId = (int) ($_POST['address_id'] ?? 0);
    $note = trim($_POST['customer_note'] ?? '');
    $deliveryTimeSlot = trim($_POST['delivery_time_slot'] ?? 'ASAP - 30 to 45 minutes');
    $paymentMethod = $_POST['payment_method'] ?? 'Cash on Delivery';
    $simulateFailure = !empty($_POST['simulate_failure']) && $paymentMethod !== 'Cash on Delivery';
    $address = null;

    $validDeliverySlots = [
        'ASAP - 30 to 45 minutes',
        'Today - 45 to 60 minutes',
        'Today - 60 to 90 minutes',
        'Schedule for evening'
    ];
    if (!in_array($deliveryTimeSlot, $validDeliverySlots, true)) {
        $deliveryTimeSlot = 'ASAP - 30 to 45 minutes';
    }

    if (!in_array($paymentMethod, $paymentMethods, true)) {
        $errors[] = 'Please select a valid payment method.';
    }

    if ($addressId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM addresses WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$addressId, $user['id']]);
        $address = $stmt->fetch();
    }

    if (!$address && trim($_POST['new_address_line'] ?? '') !== '') {
        $label = trim($_POST['new_label'] ?? 'Home') ?: 'Home';
        $fullName = trim($_POST['new_full_name'] ?? $user['name']);
        $phone = clean_phone($_POST['new_phone'] ?? $user['phone']);
        $addressLine = trim($_POST['new_address_line'] ?? '');
        $city = trim($_POST['new_city'] ?? '');
        $area = trim($_POST['new_area'] ?? '');
        $latitude = trim($_POST['new_latitude'] ?? '');
        $longitude = trim($_POST['new_longitude'] ?? '');
        $makeDefault = !empty($_POST['new_is_default']);

        if ($fullName === '' || $phone === '' || $addressLine === '' || $city === '' || $area === '') {
            $errors[] = 'Complete all new address fields or select an existing address.';
        } elseif (strlen($phone) < 8) {
            $errors[] = 'Please enter a valid phone number for the new address.';
        } else {
            if ($makeDefault || empty($addresses)) {
                $stmt = $pdo->prepare('UPDATE addresses SET is_default = 0 WHERE user_id = ?');
                $stmt->execute([$user['id']]);
            }
            $stmt = $pdo->prepare(
                'INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, latitude, longitude, is_default)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $user['id'],
                $label,
                $fullName,
                $phone,
                $addressLine,
                $city,
                $area,
                $latitude !== '' ? (float) $latitude : null,
                $longitude !== '' ? (float) $longitude : null,
                ($makeDefault || empty($addresses)) ? 1 : 0,
            ]);
            $addressId = (int) $pdo->lastInsertId();
            $stmt = $pdo->prepare('SELECT * FROM addresses WHERE id = ? LIMIT 1');
            $stmt->execute([$addressId]);
            $address = $stmt->fetch();
        }
    }

    if (!$address) {
        $errors[] = 'Please select or add a delivery address.';
    }

    $discount = find_valid_discount($pdo, $discountCode, $summary['restaurant_id'], $summary['subtotal']);
    if ($discountCode !== '' && !$discount) {
        $errors[] = 'Discount code is not valid for this order.';
    }
    $discountValue = discount_amount($discount, $summary['subtotal']);
    $total = $summary['subtotal'] + $summary['delivery_fee'] - $discountValue;

    if ($paymentMethod === 'Wallet Balance' && !$simulateFailure && wallet_balance($pdo, $user['id']) < $total) {
        $errors[] = 'Your wallet balance is not enough for this order.';
    }

    if (!$errors) {
        $deliveryAddress = $address['label'] . ': ' . $address['full_name'] . ', ' . $address['phone'] . ', ' .
            $address['address_line'] . ', ' . $address['area'] . ', ' . $address['city'];

        try {
            $pdo->beginTransaction();
            $orderNumber = order_number();
            $stmt = $pdo->prepare(
                'INSERT INTO orders
                 (order_number, user_id, restaurant_id, address_id, delivery_address, subtotal, discount_id, discount_amount, delivery_fee, total, payment_method, customer_note, delivery_time_slot)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $orderNumber,
                $user['id'],
                $summary['restaurant_id'],
                $addressId,
                $deliveryAddress,
                $summary['subtotal'],
                $discount['id'] ?? null,
                $discountValue,
                $summary['delivery_fee'],
                $total,
                $paymentMethod,
                $note,
                $deliveryTimeSlot
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_note, item_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($items as $item) {
                $itemStmt->execute([
                    $orderId,
                    $item['menu_item_id'],
                    $item['name'],
                    $item['price'],
                    $item['quantity'],
                    $item['item_note'],
                    (float) $item['price'] * (int) $item['quantity']
                ]);
            }

            $earnedPoints = max(1, (int) floor($total / 100));
            $stmt = $pdo->prepare('UPDATE users SET loyalty_points = loyalty_points + ? WHERE id = ?');
            $stmt->execute([$earnedPoints, $user['id']]);

            if ($paymentMethod === 'Wallet Balance' && !$simulateFailure) {
                record_wallet_transaction($pdo, $user['id'], $orderId, 'debit', $total, 'Wallet payment for order ' . $orderNumber);
            }
            $gatewayStatus = $paymentMethod === 'Cash on Delivery' ? 'Pending' : ($simulateFailure ? 'Failed' : 'Completed');
            $paymentRecord = record_payment(
                $pdo,
                $orderId,
                $user['id'],
                $paymentMethod,
                $total,
                $gatewayStatus,
                $paymentMethod === 'Cash on Delivery' ? 'Cash collection pending at delivery' : ($simulateFailure ? 'Simulated payment failed' : 'Simulated payment success')
            );

            create_notification(
                $pdo,
                'customer',
                $user['id'],
                'Order placed',
                'Your order ' . $orderNumber . ' has been placed successfully. You earned ' . $earnedPoints . ' loyalty points.',
                'orders.php'
            );
            create_notification(
                $pdo,
                'seller',
                $summary['restaurant_id'],
                'New customer order',
                'A new order has been placed for ' . format_money($total) . '.',
                'seller/orders.php'
            );

            $adminStmt = $pdo->query('SELECT id FROM admins');
            foreach ($adminStmt->fetchAll() as $adminRow) {
                create_notification(
                    $pdo,
                    'admin',
                    $adminRow['id'],
                    'New order placed',
                    'A customer placed a new order for ' . format_money($total) . '.',
                    'admin/orders.php'
                );
            }

            send_muncho_email($pdo, $user['email'], 'customer', $user['id'], 'Muncho order confirmed', 'Your order ' . $orderNumber . ' has been confirmed. Transaction: ' . $paymentRecord['transaction_id']);
            simulated_sms($pdo, $user['phone'], 'customer', $user['id'], 'Muncho: order ' . $orderNumber . ' placed successfully.');

            $stmt = $pdo->prepare('DELETE FROM cart WHERE user_id = ?');
            $stmt->execute([$user['id']]);
            unset($_SESSION['checkout_token']);
            $pdo->commit();
        } catch (Exception $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Order could not be placed. Please try again.';
        }

        if (!$errors) {
            set_flash($simulateFailure ? 'warning' : 'success', $simulateFailure ? 'Order saved, but simulated payment failed. You can retry or contact support.' : 'Order placed successfully with ' . $paymentMethod . '.');
            redirect('orders.php');
        }
    }
}

$previewDiscount = find_valid_discount($pdo, $discountCode, $summary['restaurant_id'], $summary['subtotal']);
$previewDiscountValue = discount_amount($previewDiscount, $summary['subtotal']);
$walletBalance = wallet_balance($pdo, $user['id']);

$page_title = 'Checkout';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Checkout</span>
                <h1>Complete your order</h1>
                <p>Confirm delivery details, pick a payment option, and place your order securely.</p>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <form class="grid grid-2" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="checkout_token" value="<?= e($checkoutToken) ?>">
            <div class="card card-body form-grid">
                <h2>Delivery address</h2>
                <?php foreach ($addresses as $address): ?>
                    <label class="address-option">
                        <input type="radio" name="address_id" value="<?= (int) $address['id'] ?>" <?= $address['is_default'] ? 'checked' : '' ?>>
                        <span>
                            <strong><?= e($address['label']) ?></strong>
                            <span class="help-text"><?= e($address['address_line'] . ', ' . $address['area'] . ', ' . $address['city']) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>

                <h3>Add new address</h3>
                <div class="form-grid two">
                    <div class="field">
                        <label>Label</label>
                        <input name="new_label" placeholder="Home, Hostel, Office">
                    </div>
                    <div class="field">
                        <label>Full name</label>
                        <input name="new_full_name" value="<?= e($user['name']) ?>">
                    </div>
                    <div class="field">
                        <label>Phone</label>
                        <input name="new_phone" value="<?= e($user['phone']) ?>">
                    </div>
                    <div class="field">
                        <label>City</label>
                        <input name="new_city" placeholder="Lahore">
                    </div>
                    <div class="field">
                        <label>Area</label>
                        <input name="new_area" placeholder="Gulberg">
                    </div>
                    <div class="field">
                        <label>Address line</label>
                        <input name="new_address_line" placeholder="House, street, block">
                    </div>
                    <div class="field">
                        <label>Latitude</label>
                        <input name="new_latitude" placeholder="31.5204">
                    </div>
                    <div class="field">
                        <label>Longitude</label>
                        <input name="new_longitude" placeholder="74.3587">
                    </div>
                </div>
                <div class="map-panel mini-map" data-map-picker>
                    <span class="map-pin customer-pin" style="left: 56%; top: 48%;">Pin</span>
                </div>
                <label class="address-option">
                    <input type="checkbox" name="new_is_default" value="1">
                    <span>
                        <strong>Make this my default address</strong>
                        <span class="help-text">Your next checkout will select it automatically.</span>
                    </span>
                </label>

                <div class="field">
                    <label>Order note</label>
                    <textarea name="customer_note" placeholder="Optional note for the restaurant"></textarea>
                </div>
            </div>

            <div class="summary card card-body">
                <h2>Payment summary</h2>
                <?php foreach ($items as $item): ?>
                    <div>
                        <div class="summary-line">
                            <span><?= (int) $item['quantity'] ?> x <?= e($item['name']) ?></span>
                            <strong><?= format_money((float) $item['price'] * (int) $item['quantity']) ?></strong>
                        </div>
                        <?php if (!empty($item['item_note'])): ?>
                            <p class="help-text order-item-note">Note: <?= e($item['item_note']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="summary-line">
                    <span>Subtotal</span>
                    <strong><?= format_money($summary['subtotal']) ?></strong>
                </div>
                <div class="summary-line">
                    <span>Delivery</span>
                    <strong><?= format_money($summary['delivery_fee']) ?></strong>
                </div>
                <div class="field">
                    <label>Discount code</label>
                    <input name="discount_code" value="<?= e($discountCode) ?>" placeholder="MUNCHO10">
                </div>
                <div class="field">
                    <label>Delivery time</label>
                    <select name="delivery_time_slot">
                        <option value="ASAP - 30 to 45 minutes">ASAP - 30 to 45 minutes</option>
                        <option value="Today - 45 to 60 minutes">Today - 45 to 60 minutes</option>
                        <option value="Today - 60 to 90 minutes">Today - 60 to 90 minutes</option>
                        <option value="Schedule for evening">Schedule for evening</option>
                    </select>
                    <span class="help-text">Choose the timing that works best for your meal.</span>
                </div>
                <div class="field">
                    <label>Payment method</label>
                    <div class="payment-card-grid">
                        <?php
                        $methodLabels = [
                            'Cash on Delivery' => 'Pay when your rider arrives.',
                            'Credit Card' => 'Card gateway checkout in demo mode.',
                            'Debit Card' => 'Debit card gateway checkout in demo mode.',
                            'JazzCash' => 'JazzCash wallet/card checkout in demo mode.',
                            'Easypaisa' => 'Easypaisa online payment in demo mode.',
                            'Wallet Balance' => 'Available: ' . format_money($walletBalance),
                        ];
                        ?>
                        <?php foreach ($paymentMethods as $method): ?>
                            <label class="payment-card">
                                <input type="radio" name="payment_method" value="<?= e($method) ?>" <?= $method === 'Cash on Delivery' ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= e($method) ?></strong>
                                    <small><?= e($methodLabels[$method]) ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <label class="address-option" style="margin-top: 10px;">
                        <input type="checkbox" name="simulate_failure" value="1">
                        <span>
                            <strong>Test failed online payment response</strong>
                            <span class="help-text">Demo mode only. Hide this option when live gateway credentials are connected.</span>
                        </span>
                    </label>
                </div>
                <?php if ($previewDiscountValue > 0): ?>
                    <div class="summary-line">
                        <span>Discount</span>
                        <strong>-<?= format_money($previewDiscountValue) ?></strong>
                    </div>
                <?php endif; ?>
                <div class="summary-line">
                    <span>Payment</span>
                    <strong>COD, cards, JazzCash, Easypaisa, wallet</strong>
                </div>
                <div class="summary-line summary-total">
                    <span>Total</span>
                    <span><?= format_money($summary['subtotal'] + $summary['delivery_fee'] - $previewDiscountValue) ?></span>
                </div>
                <button class="btn btn-primary btn-block" type="submit">Place order</button>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
