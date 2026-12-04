<?php
/** AngResham — Save a product review (verified buyers only). Every new or edited review waits for admin approval. */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';

$productId = (int)($_POST['product_id'] ?? 0);
$back = 'products/product-details.php?id=' . $productId . '#reviews';
require_login('products/product-details.php?id=' . $productId);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) { redirect($back); }

$uid     = (int)$_SESSION['user_id'];
$rating  = (int)($_POST['rating'] ?? 0);
$title   = trim((string)($_POST['title'] ?? ''));
$body    = trim((string)($_POST['body'] ?? ''));
$orderId = review_order_for($uid, $productId);

if (!$orderId) {
    $_SESSION['review_flash'] = ['bad', 'Only customers who have received this saree can review it.'];
} elseif ($rating < 1 || $rating > 5) {
    $_SESSION['review_flash'] = ['bad', 'Please choose a star rating.'];
} elseif (mb_strlen($body) < 10) {
    $_SESSION['review_flash'] = ['bad', 'Please write at least a few words (10+ characters) about the saree.'];
} else {
    // Automation (Settings → Automation): verified 4–5★ reviews can publish straight away; everything else waits for a check.
    $auto = auto_on('auto_approve_reviews', false) && $rating >= 4;
    $st = $auto ? 'approved' : 'pending';
    db()->prepare(
        "INSERT INTO product_reviews (product_id, user_id, order_id, rating, title, body, status)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE rating = VALUES(rating), title = VALUES(title), body = VALUES(body), status = VALUES(status), order_id = VALUES(order_id)"
    )->execute([$productId, $uid, $orderId, $rating, mb_substr($title, 0, 150) ?: null, mb_substr($body, 0, 3000), $st]);
    if ($auto) { log_activity('review_auto_published', 'product', $productId, $rating . '★ review published automatically', 'system'); }
    $_SESSION['review_flash'] = ['ok', $auto ? 'Thank you! Your review is now live.' : 'Thank you! Your review will appear once our team has checked it.'];
}
redirect($back);
