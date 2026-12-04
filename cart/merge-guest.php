<?php
/** AngResham — Fold a guest's browser cart + wishlist into the account on the first page after login (AJAX). */
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }
// Custom header can't be sent cross-site without CORS, so this only accepts requests from our own pages.
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') { json_out(['success' => false], 400); }
if (!is_logged_in()) { json_out(['success' => false, 'message' => 'Not logged in.'], 401); }
if (!verify_csrf_request()) { json_out(['success' => false, 'message' => 'Your session expired. Please refresh the page.'], 419); }

$wish = json_decode((string)($_POST['wish'] ?? '[]'), true);
$wish = is_array($wish) ? array_slice(array_values(array_filter(array_map('intval', $wish))), 0, 200) : [];
$cart = array_slice(parse_guest_cart($_POST['cart'] ?? '[]'), 0, 100, true);

try {
    merge_guest_into_account((int)$_SESSION['user_id'], $cart, $wish);
    json_out(['success' => true] + account_mirror());
} catch (Throwable $e) {
    json_out(['success' => false, 'message' => 'Could not merge.'], 500);
}
