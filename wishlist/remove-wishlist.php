<?php
/** AngResham — Remove from wishlist (DB, logged-in users). Guests use localStorage. */
require_once __DIR__ . '/../config/config.php';

$productId = (int)($_POST['product_id'] ?? $_GET['product_id'] ?? 0);
if ($productId <= 0) { json_out(['success' => false, 'message' => 'Invalid product.'], 400); }

if (!is_logged_in()) {
    json_out(['success' => true, 'guest' => true]);
}
if (!verify_csrf_request()) { json_out(['success' => false, 'message' => 'Your session expired. Please refresh the page.'], 419); }

try {
    $stmt = db()->prepare("DELETE FROM wishlist WHERE user_id = ? AND product_id = ?");
    $stmt->execute([$_SESSION['user_id'], $productId]);
    json_out(['success' => true, 'count' => wishlist_count()]);
} catch (Throwable $e) {
    json_out(['success' => false, 'message' => 'Could not update wishlist.'], 500);
}
