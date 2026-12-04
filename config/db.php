<?php
/**
 * AngResham — Database connection (PDO / MySQL)
 * Adjust credentials for your environment if needed.
 */

$DB_HOST    = '127.0.0.1';
$DB_PORT    = '3306';
$DB_NAME    = 'angresham_db';
$DB_USER    = 'root';
$DB_PASS    = '';            // XAMPP default — your real password goes in db.local.php
$DB_CHARSET = 'utf8mb4';

// Real credentials (your MySQL password, or the live server's database details) go in
// config/db.local.php — it is never committed to git. It just re-sets any variable above, e.g.
//   <?php $DB_PASS = 'your-password';
if (is_file(__DIR__ . '/db.local.php')) { require __DIR__ . '/db.local.php'; }

$dsn = "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset={$DB_CHARSET}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
    // Same clock as PHP (Asia/Kolkata, see config/config.php) so NOW() and date() always agree.
    $pdo->exec("SET time_zone = '+05:30'");
} catch (PDOException $e) {
    http_response_code(500);
    if (PHP_SAPI !== 'cli' && (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
        exit;
    }
    error_log('AngResham DB connection failed: ' . $e->getMessage());
    if (defined('APP_DEBUG') && APP_DEBUG) {
        die('Database connection failed. Please make sure MySQL is running in XAMPP and that ' .
            'the <strong>angresham_db</strong> database has been imported from /database/angresham.sql.');
    }
    // Live site: never reveal technical details to visitors.
    die('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>We\'ll be right back — AngResham</title>'
      . '<div style="font-family:Georgia,serif;max-width:520px;margin:14vh auto;padding:0 24px;text-align:center;color:#33161C">'
      . '<div style="font-size:34px;color:#6E1124">Ang<em style="color:#B76E79">Resham</em></div>'
      . '<h1 style="font-weight:normal;font-size:26px;margin:28px 0 10px">We\'ll be right back</h1>'
      . '<p style="font-family:Arial,sans-serif;color:#8A6E72;line-height:1.6">The store is taking a short break. Please try again in a few minutes.</p></div>');
}
