<?php
/**
 * AngResham — Save a product review. Any signed-in customer may review a saree (one review each,
 * editable); a review from someone with a delivered order for it is marked "Verified buyer".
 * Every new or edited review waits for admin approval (Admin → Reviews).
 * Up to REVIEW_PHOTO_MAX photos per review (field photos[]; remove_photos[] = photo ids to drop) — see includes/reviews.php.
 */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';

// Photos bigger than the server allows in total make PHP drop the whole form: say so instead of failing silently.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $_SESSION['review_flash'] = ['bad', 'Those photos were too big to upload together. Please add fewer or smaller photos.'];
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    $pid = preg_match('/[?&]id=(\d+)/', $ref, $m) ? (int)$m[1] : 0;
    redirect($pid ? 'products/product-details.php?id=' . $pid . '#reviews' : 'products/');
}

$productId = (int)($_POST['product_id'] ?? 0);
$back = 'products/product-details.php?id=' . $productId . '#reviews';
require_login('products/product-details.php?id=' . $productId);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) { redirect($back); }

$uid     = (int)$_SESSION['user_id'];
$rating  = (int)($_POST['rating'] ?? 0);
$title   = trim((string)($_POST['title'] ?? ''));
$body    = trim((string)($_POST['body'] ?? ''));

$live = db()->prepare("SELECT 1 FROM products WHERE id = ? AND status IN ('active','out_of_stock')");
$live->execute([$productId]);

if (!$live->fetchColumn()) {
    $_SESSION['review_flash'] = ['bad', 'This saree is no longer available to review.'];
} elseif ($rating < 1 || $rating > 5) {
    $_SESSION['review_flash'] = ['bad', 'Please choose a star rating.'];
} elseif (mb_strlen($body) < 10) {
    $_SESSION['review_flash'] = ['bad', 'Please write at least a few words (10+ characters) about the saree.'];
} else {
    $orderId = review_order_for($uid, $productId);   // null = not (yet) a buyer — still welcome, just not "Verified buyer"
    // Automation (Settings → Automation): verified buyers' 4–5★ reviews can publish straight away; everything else waits for a check.
    $auto = $orderId && auto_on('auto_approve_reviews', false) && $rating >= 4;
    $st = $auto ? 'approved' : 'pending';
    db()->prepare(
        "INSERT INTO product_reviews (product_id, user_id, order_id, rating, title, body, status)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE rating = VALUES(rating), title = VALUES(title), body = VALUES(body), status = VALUES(status), order_id = VALUES(order_id)"
    )->execute([$productId, $uid, $orderId, $rating, mb_substr($title, 0, 150) ?: null, mb_substr($body, 0, 3000), $st]);
    if ($auto) { log_activity('review_auto_published', 'product', $productId, $rating . '★ review published automatically', 'system'); }

    // Photos: drop the ones the customer unticked, then add new ones (up to REVIEW_PHOTO_MAX in all)
    $rid = (int)db()->query("SELECT id FROM product_reviews WHERE user_id = " . $uid . " AND product_id = " . $productId)->fetchColumn();
    $photoNote = '';
    if ($rid && review_photos_ready()) {
        delete_review_photos((array)($_POST['remove_photos'] ?? []), $rid);
        $have = count(review_photos_for([$rid])[$rid] ?? []);
        [$added, $problems] = save_review_photos($rid, $_FILES['photos'] ?? [], REVIEW_PHOTO_MAX - $have);
        if ($problems) { $photoNote = ' ' . implode(' ', $problems); }
    }
    $_SESSION['review_flash'] = [$photoNote !== '' ? 'warn' : 'ok', ($auto ? 'Thank you! Your review is now live.' : 'Thank you! Your review will appear once our team has checked it.') . $photoNote];
}
redirect($back);
