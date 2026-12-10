<?php
/**
 * AngResham — Product reviews (admin-moderated).
 * Any signed-in customer may review a product (one review each, editable). If they have a
 * DELIVERED order containing it, the review stores that order_id and shows "Verified buyer".
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

/** The delivered order that makes this user a verified buyer of the product, or null. */
function review_order_for(int $userId, int $productId): ?int {
    $stmt = db()->prepare(
        "SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id = o.id
          WHERE o.user_id = ? AND oi.product_id = ? AND o.order_status IN ('delivered', 'return_requested', 'returned')
          ORDER BY o.id DESC LIMIT 1"
    );
    $stmt->execute([$userId, $productId]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

function user_review(int $userId, int $productId): ?array {
    $stmt = db()->prepare("SELECT * FROM product_reviews WHERE user_id = ? AND product_id = ? LIMIT 1");
    $stmt->execute([$userId, $productId]);
    return $stmt->fetch() ?: null;
}

/** Approved reviews, newest first, with a privacy-friendly display name ("Ananya R."). */
function approved_reviews(int $productId, int $limit = 30): array {
    $stmt = db()->prepare(
        "SELECT r.*, u.full_name FROM product_reviews r JOIN users u ON u.id = r.user_id
          WHERE r.product_id = ? AND r.status = 'approved' ORDER BY r.created_at DESC LIMIT " . (int)$limit
    );
    $stmt->execute([$productId]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) { $r['display_name'] = reviewer_name((string)$r['full_name']); }
    return $rows;
}

function reviewer_name(string $full): string {
    $parts = preg_split('/\s+/', trim($full)) ?: [];
    if (!$parts || $parts[0] === '') { return 'AngResham customer'; }
    $first = mb_convert_case($parts[0], MB_CASE_TITLE, 'UTF-8');
    $last  = count($parts) > 1 ? ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : '';
    return $first . $last;
}

/** [5 => n, 4 => n, ... 1 => n] counts of approved ratings. */
function rating_breakdown(int $productId): array {
    $out  = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    $stmt = db()->prepare("SELECT rating, COUNT(*) c FROM product_reviews WHERE product_id = ? AND status = 'approved' GROUP BY rating");
    $stmt->execute([$productId]);
    foreach ($stmt as $r) { $out[(int)$r['rating']] = (int)$r['c']; }
    return $out;
}
