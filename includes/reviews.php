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

/* ---------------------------------------------------------------------------
 * Review photos (review_photos table, files in assets/uploads/reviews/).
 * Up to REVIEW_PHOTO_MAX per review; made smaller in the customer's browser first
 * (products/review-photos.js), then on the server (WebP, camera/GPS data removed).
 * Every function here is safe before the 2026-12-13 migration has run (no table = no photos).
 * ------------------------------------------------------------------------- */

const REVIEW_PHOTO_MAX = 4;
const REVIEW_PHOTO_PX  = 1400;
const REVIEW_PHOTO_DIR = 'assets/uploads/reviews/';

/** [review_id => [['id' => …, 'path' => …], …]] for the given reviews, in upload order. */
function review_photos_for(array $reviewIds): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $reviewIds))));
    if (!$ids) { return []; }
    try {
        $st = db()->prepare("SELECT id, review_id, path FROM review_photos WHERE review_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY sort_order, id");
        $st->execute($ids);
        $out = [];
        foreach ($st as $r) { $out[(int)$r['review_id']][] = ['id' => (int)$r['id'], 'path' => $r['path']]; }
        return $out;
    } catch (Throwable $e) { return []; }
}

/** True once the review_photos table exists (the migration has run). */
function review_photos_ready(): bool {
    static $ok = null;
    if ($ok === null) {
        try { db()->query("SELECT 1 FROM review_photos LIMIT 1"); $ok = true; } catch (Throwable $e) { $ok = false; }
    }
    return $ok;
}

/**
 * Save uploaded photos ($_FILES['photos'] in PHP's multi-file shape) for a review, up to $room of them.
 * Returns [number saved, [problem messages]].
 */
function save_review_photos(int $reviewId, array $files, int $room): array {
    if (!review_photos_ready() || $room < 1 || empty($files['name']) || !is_array($files['name'])) { return [0, []]; }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $dir = ROOT_PATH . '/' . REVIEW_PHOTO_DIR;
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $next = (int)db()->query("SELECT COALESCE(MAX(sort_order), 0) FROM review_photos WHERE review_id = " . (int)$reviewId)->fetchColumn();
    $saved = 0; $problems = []; $skipped = 0;
    foreach ($files['name'] as $i => $name) {
        $err = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) { continue; }
        if ($saved >= $room) { $skipped++; continue; }
        if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($files['size'][$i] ?? 0) > 15 * 1048576) { $problems[] = 'A photo was too big to upload.'; continue; }
        if ($err !== UPLOAD_ERR_OK) { $problems[] = 'A photo could not be uploaded — please try again.'; continue; }
        $tmp  = $files['tmp_name'][$i];
        $mime = function_exists('mime_content_type') ? (string)mime_content_type($tmp) : '';
        if (!isset($allowed[$mime]) || !@getimagesize($tmp)) { $problems[] = 'Only JPG, PNG or WEBP photos can be added.'; continue; }
        $fn = 'rv' . $reviewId . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
        if (!@move_uploaded_file($tmp, $dir . $fn)) { $problems[] = 'A photo could not be saved.'; continue; }
        $fn = basename(optimize_uploaded_image($dir . $fn, $mime, REVIEW_PHOTO_PX));   // WebP, smaller, no camera / GPS data
        db()->prepare("INSERT INTO review_photos (review_id, path, sort_order) VALUES (?, ?, ?)")->execute([$reviewId, REVIEW_PHOTO_DIR . $fn, ++$next]);
        $saved++;
    }
    if ($skipped) { $problems[] = 'Only ' . REVIEW_PHOTO_MAX . ' photos fit on one review, so ' . $skipped . ' ' . ($skipped === 1 ? 'was' : 'were') . ' left out.'; }
    return [$saved, array_values(array_unique($problems))];
}

/** Delete the given photos (rows + files); $reviewId limits it to one review's photos. */
function delete_review_photos(array $photoIds, ?int $reviewId = null): int {
    $ids = array_values(array_unique(array_filter(array_map('intval', $photoIds))));
    if (!$ids || !review_photos_ready()) { return 0; }
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, path FROM review_photos WHERE id IN ($in)" . ($reviewId !== null ? ' AND review_id = ' . (int)$reviewId : '');
    $st  = db()->prepare($sql);
    $st->execute($ids);
    $rows = $st->fetchAll();
    foreach ($rows as $r) { review_photo_unlink($r['path']); }
    if ($rows) {
        db()->exec("DELETE FROM review_photos WHERE id IN (" . implode(',', array_map('intval', array_column($rows, 'id'))) . ")");
    }
    return count($rows);
}

/**
 * Remove the photo FILES of reviews about to be deleted (the rows go with the review: ON DELETE CASCADE).
 * $where is a trusted SQL condition on product_reviews (alias r), e.g. "r.id IN (1,2)" or "r.product_id = 5" or "1".
 */
function drop_review_photo_files(string $where): void {
    if (!review_photos_ready()) { return; }
    try {
        foreach (db()->query("SELECT ph.path FROM review_photos ph JOIN product_reviews r ON r.id = ph.review_id WHERE $where") as $r) {
            review_photo_unlink($r['path']);
        }
    } catch (Throwable $e) { /* never block a delete */ }
}

function review_photo_unlink(string $path): void {
    if (strpos($path, REVIEW_PHOTO_DIR) === 0 && strpos($path, '..') === false && is_file(ROOT_PATH . '/' . $path)) {
        @unlink(ROOT_PATH . '/' . $path);
    }
}
