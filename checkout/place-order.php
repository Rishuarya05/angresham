<?php
/** AngResham — Place Order (AJAX). Creates user/address/order/items/payment. */
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }
if (!verify_csrf($_POST['csrf'] ?? '')) { json_out(['success' => false, 'message' => 'Session expired. Please refresh.'], 419); }

// ---- Validate input ----
$name    = trim($_POST['full_name'] ?? '');
$phone   = preg_replace('/\D/', '', $_POST['phone'] ?? '');
$email   = trim($_POST['email'] ?? '');
$address = trim($_POST['address'] ?? '');
$city    = trim($_POST['city'] ?? '');
$state   = trim($_POST['state'] ?? '');
$pincode = preg_replace('/\D/', '', $_POST['pincode'] ?? '');
$method  = $_POST['payment_method'] ?? '';

$errors = [];
if ($name === '')                     { $errors[] = 'Full name is required.'; }
if (strlen($phone) !== 10)            { $errors[] = 'A valid 10-digit phone number is required.'; }
if ($address === '')                  { $errors[] = 'Address is required.'; }
if ($city === '')                     { $errors[] = 'City is required.'; }
if ($state === '')                    { $errors[] = 'State is required.'; }
if (strlen($pincode) !== 6)           { $errors[] = 'A valid 6-digit pincode is required.'; }
if (!in_array($method, ['razorpay', 'cod'], true)) { $errors[] = 'Please choose a payment method.'; }
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Please enter a valid email.'; }

if (!$errors && $method === 'razorpay' && !online_payment_enabled()) {
    $errors[] = cod_enabled() ? 'Online payment is not available right now. Please choose Cash on Delivery.' : 'Online payment is not available right now.';
}
if (!$errors && $method === 'cod' && !cod_enabled()) {
    $errors[] = online_payment_enabled() ? 'Cash on Delivery is not available right now. Please pay online.' : 'Cash on Delivery is not available right now.';
}

if ($errors) { json_out(['success' => false, 'message' => implode(' ', $errors)], 422); }

// ---- Cart (server-authoritative) ----
$pairs = is_logged_in() ? db_cart_pairs() : parse_guest_cart($_POST['items'] ?? '[]');
$cart  = cart_with_coupon(compute_cart($pairs));
$payableItems = array_values(array_filter($cart['items'], fn($i) => $i['eff_qty'] > 0));

if (!$payableItems || $cart['total'] <= 0) {
    json_out(['success' => false, 'message' => 'Your cart is empty or items are out of stock.'], 400);
}
if ($cart['coupon_message'] !== '') {
    // The applied code stopped qualifying (cart changed / offer ended) — let the customer see the new total first.
    json_out(['success' => false, 'message' => $cart['coupon_message'] . ' Please review your total.', 'coupon_removed' => true], 409);
}

try {
    db()->beginTransaction();

    $userId = find_or_create_user($name, $phone, $email);

    // Address
    $addrStmt = db()->prepare(
        "INSERT INTO addresses (user_id, full_name, phone, address_line1, city, state, pincode, is_default)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
    );
    $addrStmt->execute([$userId, $name, $phone, $address, $city, $state, $pincode]);
    $addressId = (int)db()->lastInsertId();

    // Order
    $orderNumber = generate_order_number();
    $isCod       = $method === 'cod';
    $orderStatus = $isCod ? 'confirmed' : 'pending';

    $ordStmt = db()->prepare(
        "INSERT INTO orders
           (user_id, address_id, coupon_id, order_number, subtotal, discount_amount, shipping_charge, tax_amount, total_amount, order_status, payment_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 'unpaid')"
    );
    $ordStmt->execute([
        $userId, $addressId, $cart['coupon_id'], $orderNumber,
        $cart['subtotal'], $cart['discount'] + $cart['coupon_discount'], $cart['shipping'], $cart['total'], $orderStatus,
    ]);
    $orderId = (int)db()->lastInsertId();

    // Order items + stock decrement
    $itemStmt = db()->prepare(
        "INSERT INTO order_items
           (order_id, product_id, product_name, product_sku, product_image, quantity, mrp, selling_price, total_price, item_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stockStmt = db()->prepare(
        "UPDATE products
            SET status = IF(stock_quantity - ? <= 0 AND status = 'active', 'out_of_stock', status),   -- before stock changes: MySQL applies SET left to right
                stock_quantity = GREATEST(stock_quantity - ?, 0)
          WHERE id = ?"
    );

    foreach ($payableItems as $it) {
        $itemStmt->execute([
            $orderId, $it['id'], $it['name'], $it['sku'], $it['image_path'] ?? '',
            $it['eff_qty'], $it['mrp'], $it['selling_price'], $it['line_total'],
            $isCod ? 'confirmed' : 'pending',
        ]);
        // Reserve stock immediately for COD; for Razorpay it is reserved on verify.
        if ($isCod) {
            $stockStmt->execute([$it['eff_qty'], $it['eff_qty'], $it['id']]);
        }
    }

    // Payment record
    $payStmt = db()->prepare(
        "INSERT INTO payments (order_id, payment_gateway, amount, currency, payment_method, status)
         VALUES (?, ?, ?, 'INR', ?, ?)"
    );
    $payStmt->execute([
        $orderId,
        $isCod ? 'cod' : 'razorpay',
        $cart['total'],
        $isCod ? 'COD' : 'razorpay',
        $isCod ? 'pending' : 'created',
    ]);

    // COD is final now: empty the saved cart and redeem the promo code.
    // Online payments keep the cart until verify-payment.php confirms the money arrived,
    // so a failed or cancelled payment can simply be retried.
    if ($isCod) {
        if (is_logged_in()) {
            db()->prepare("DELETE FROM cart WHERE user_id = ?")->execute([$userId]);
        }
        if ($cart['coupon_id']) {
            db()->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?")->execute([$cart['coupon_id']]);
        }
    }

    db()->commit();

    $_SESSION['last_order_number'] = $orderNumber;
    remember_order($orderNumber);

    on_order_placed($orderId, $isCod);   // automation: low-stock alert + courier booking (COD)
    if ($isCod) {
        unset($_SESSION['coupon_code']);
        send_order_emails($orderId);
        json_out([
            'success'      => true,
            'payment'      => 'cod',
            'order_number' => $orderNumber,
            'redirect'     => url('payment/payment-success.php?order=' . urlencode($orderNumber)),
        ]);
    }

    // Razorpay: client proceeds to create the gateway order next.
    json_out([
        'success'      => true,
        'payment'      => 'razorpay',
        'order_id'     => $orderId,
        'order_number' => $orderNumber,
        'amount'       => round($cart['total'], 2),
    ]);

} catch (AccountExistsException $e) {
    if (db()->inTransaction()) { db()->rollBack(); }
    json_out([
        'success'        => false,
        'login_required' => true,
        'message'        => $e->getMessage(),
        'login_url'      => url('profile/login.php?next=checkout/'),
    ], 409);
} catch (Throwable $e) {
    if (db()->inTransaction()) { db()->rollBack(); }
    json_out(['success' => false, 'message' => 'Could not place your order. Please try again.'], 500);
}
