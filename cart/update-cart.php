<?php
/** AngResham — Update cart quantity (DB, logged-in). Guests use localStorage. */
require_once __DIR__ . '/../config/config.php';

$productId = (int)($_POST['product_id'] ?? 0);
$qty       = (int)($_POST['quantity'] ?? 1);
if ($productId <= 0) { json_out(['success' => false, 'message' => 'Invalid product.'], 400); }

if (!is_logged_in()) {
    json_out(['success' => true, 'guest' => true]);
}
if (!verify_csrf_request()) { json_out(['success' => false, 'message' => 'Your session expired. Please refresh the page.'], 419); }

try {
    if ($qty <= 0) {
        $stmt = db()->prepare("DELETE FROM cart WHERE user_id = ? AND product_id = ?");
        $stmt->execute([$_SESSION['user_id'], $productId]);
    } else {
        $stock = (int)db()->query("SELECT stock_quantity FROM products WHERE id = " . $productId)->fetchColumn();
        $qty   = min($qty, max($stock, 1));
        $stmt = db()->prepare("UPDATE cart SET quantity = ? WHERE user_id = ? AND product_id = ?");
        $stmt->execute([$qty, $_SESSION['user_id'], $productId]);
    }
    json_out(['success' => true, 'count' => cart_count()]);
} catch (Throwable $e) {
    json_out(['success' => false, 'message' => 'Could not update cart.'], 500);
}
