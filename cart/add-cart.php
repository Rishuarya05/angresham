<?php
/** AngResham — Add to cart (DB, logged-in). Guests use localStorage. */
require_once __DIR__ . '/../config/config.php';

$productId = (int)($_POST['product_id'] ?? 0);
$qty       = max(1, (int)($_POST['quantity'] ?? 1));
if ($productId <= 0) { json_out(['success' => false, 'message' => 'Invalid product.'], 400); }

if (!is_logged_in()) {
    json_out(['success' => true, 'guest' => true]);
}
if (!verify_csrf_request()) { json_out(['success' => false, 'message' => 'Your session expired. Please refresh the page.'], 419); }

try {
    // upsert: add to existing quantity, capped at stock
    $stock = (int)db()->query("SELECT stock_quantity FROM products WHERE id = " . $productId)->fetchColumn();
    $stmt = db()->prepare(
        "INSERT INTO cart (user_id, product_id, quantity, status) VALUES (?, ?, ?, 'active')
         ON DUPLICATE KEY UPDATE quantity = LEAST(quantity + VALUES(quantity), GREATEST(?,1)), status = 'active'"
    );
    $stmt->execute([$_SESSION['user_id'], $productId, $qty, $stock]);
    json_out(['success' => true, 'count' => cart_count()]);
} catch (Throwable $e) {
    json_out(['success' => false, 'message' => 'Could not add to cart.'], 500);
}
