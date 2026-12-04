<?php
/** AngResham — "Notify me when back in stock" sign-up for a sold-out saree. */
require_once __DIR__ . '/../config/config.php';

$productId = (int)($_POST['product_id'] ?? 0);
$back = 'products/product-details.php?id=' . $productId . '#notify';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) { redirect($back); }

$email = normalize_email((string)($_POST['email'] ?? ''));
$exists = db()->prepare("SELECT 1 FROM products WHERE id = ? LIMIT 1");
$exists->execute([$productId]);

if (!$exists->fetchColumn()) {
    redirect('products/');
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    $_SESSION['alert_flash'] = ['bad', 'Please enter a valid email address.'];
} else {
    // Re-arm an old alert for the same email instead of duplicating it.
    db()->prepare(
        "INSERT INTO stock_alerts (product_id, user_id, email) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE notified_at = NULL, user_id = COALESCE(VALUES(user_id), user_id)"
    )->execute([$productId, is_logged_in() ? (int)$_SESSION['user_id'] : null, $email]);
    $_SESSION['alert_flash'] = ['ok', 'Done! We\'ll email ' . $email . ' as soon as it\'s back.'];
}
redirect($back);
