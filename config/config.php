<?php
/**
 * AngResham — Global bootstrap
 * Include this at the top of every page:  require_once __DIR__ . '/../config/config.php';
 */

// One clock for the whole app: PHP and MySQL (see config/db.php) both use Indian Standard Time,
// so link expiry, return windows and order dates agree no matter how the server is configured.
date_default_timezone_set('Asia/Kolkata');

// ---- Paths ----
define('ROOT_PATH', dirname(__DIR__)); // filesystem root of the app

// ---- Environment: development on your computer, production on the live server ----
$agEnv  = is_file(__DIR__ . '/environment.php') ? (array)require __DIR__ . '/environment.php' : [];
$agHost = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
$agMode = $agEnv['mode'] ?? 'auto';
if ($agMode === 'auto') {
    $agLocal = PHP_SAPI === 'cli' || $agHost === '' || in_array($agHost, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || preg_match('/\.(test|local|localhost)$/', $agHost);
    $agMode = $agLocal ? 'development' : 'production';
}
define('APP_ENV', $agMode === 'production' ? 'production' : 'development');
define('APP_DEBUG', APP_ENV === 'development');
define('APP_SITE_URL', (string)($agEnv['site_url'] ?? ''));   // fixed address for absolute links (see includes/security.php)
define('UPLOADS_COPY', $agEnv['uploads_copy'] ?? 'auto');     // spare copy of uploaded photos (see includes/uploads.php)
define('APP_HTTPS', (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || ($_SERVER['SERVER_PORT'] ?? '') === '443'
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

// Errors: on screen while developing; hidden from visitors (and written to logs/php-errors.log) when live.
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT_PATH . '/logs/php-errors.log');

if (PHP_SAPI !== 'cli') {
    // Live site: always HTTPS (customer details and payments must never travel unencrypted).
    if (APP_ENV === 'production' && !APP_HTTPS && ($agEnv['force_https'] ?? true) && $agHost !== '') {
        header('Location: https://' . $_SERVER['HTTP_HOST'] . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    // Browser security headers
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        // Content-Security-Policy is sent just below, once BASE_URL is known (it names the report address).
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()');
        if (APP_ENV === 'production' && APP_HTTPS) { header('Strict-Transport-Security: max-age=31536000'); }
        header_remove('X-Powered-By');
    }
    // Live site: a crash shows a calm page instead of a blank screen or technical details.
    if (!APP_DEBUG) {
        register_shutdown_function(function () {
            $err = error_get_last();
            if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
                echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>We\'ll be right back — AngResham</title>'
                   . '<div style="font-family:Georgia,serif;max-width:520px;margin:12vh auto;padding:0 24px;text-align:center;color:#33161C">'
                   . '<div style="font-size:34px;color:#6E1124">Ang<em style="color:#B76E79">Resham</em></div>'
                   . '<h1 style="font-weight:normal;font-size:26px;margin:28px 0 10px">Something went wrong on our side</h1>'
                   . '<p style="font-family:Arial,sans-serif;color:#8A6E72;line-height:1.6">Please refresh the page in a moment. If it keeps happening, write to us — your bag is saved.</p>'
                   . '<p><a href="/" style="display:inline-block;margin-top:14px;padding:12px 26px;border-radius:999px;background:#6E1124;color:#fff;text-decoration:none;font-family:Arial,sans-serif">Back to the store</a></p></div>';
            }
        });
    }
}

// ---- Session: one cookie, protected from scripts and other sites ----
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('AGSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => APP_HTTPS,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Derive the web base path (e.g. "/AngResham") from document root.
if (!defined('BASE_URL')) {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT'])
        ? rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/')
        : '';
    $appRoot = str_replace('\\', '/', ROOT_PATH);
    $base = $docRoot && strpos($appRoot, $docRoot) === 0
        ? substr($appRoot, strlen($docRoot))
        : '/' . basename(ROOT_PATH);
    define('BASE_URL', $base === '' ? '/' : $base);
}

// ---- Content-Security-Policy: what pages may load. Our own files and Razorpay only (fonts are self-hosted).
// Adding another outside service (analytics, chat widget…) means adding its address here, or the browser blocks it.
// Scripts: every inline <script> carries the per-request nonce (csp_nonce_attr()); buttons use data-… attributes
// handled by assets/js/actions.js instead of onclick="…". Until 'csp_strict' is true in config/environment.php,
// inline scripts are still allowed and the strict rule only REPORTS what it would block (to csp-report.php →
// logs/csp-reports.log, shown on the Launch checklist). Turn it on once that log stays empty on the live site.
define('CSP_NONCE', base64_encode(random_bytes(16)));
define('CSP_STRICT', !empty($agEnv['csp_strict']));
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    $agScriptStrict = "script-src 'self' 'nonce-" . CSP_NONCE . "' https://*.razorpay.com";
    $agReport       = rtrim(BASE_URL, '/') . '/csp-report.php';
    header("Content-Security-Policy: default-src 'self'; "
        . (CSP_STRICT ? $agScriptStrict : "script-src 'self' 'unsafe-inline' https://*.razorpay.com") . "; "
        . "style-src 'self' 'unsafe-inline' https://*.razorpay.com; font-src 'self' data: https://*.razorpay.com; "
        . "img-src 'self' data: blob: https:; media-src 'self' blob: https:; connect-src 'self' blob: https://*.razorpay.com; "
        . "frame-src 'self' https://*.razorpay.com; worker-src 'self' blob:; manifest-src 'self'; "
        . "object-src 'none'; base-uri 'self'; form-action 'self' https://*.razorpay.com; frame-ancestors 'self'"
        . (CSP_STRICT ? "; report-uri " . $agReport : ''));
    if (!CSP_STRICT) {
        header("Content-Security-Policy-Report-Only: " . $agScriptStrict . "; report-uri " . $agReport);
    }
    unset($agScriptStrict, $agReport);
}

/** ' nonce="…"' for an inline <script> tag, so the security policy lets it run. */
function csp_nonce_attr(): string {
    return ' nonce="' . CSP_NONCE . '"';
}

// ---- Site constants ----
define('SITE_NAME', 'AngResham');
define('SITE_TAGLINE', 'Grace in Every Drape');
define('CURRENCY', '₹');

// ---- Storefront links only ever carry plain text values. "?category[]=x" would otherwise reach
// trim() as an array and crash the page, so such values are dropped (admin bulk tools use arrays). ----
if (PHP_SAPI !== 'cli' && !preg_match('#/admin/#', (string)($_SERVER['SCRIPT_NAME'] ?? ''))) {
    foreach ($_GET as $agK => $agV) {
        if (is_array($agV)) { unset($_GET[$agK], $_REQUEST[$agK]); }
    }
    unset($agK, $agV);
}

// ---- Core includes ----
require_once __DIR__ . '/db.php';
require_once ROOT_PATH . '/includes/functions.php';
require_once ROOT_PATH . '/includes/uploads.php';      // uploaded photos + their spare copy outside the website folder
require_once ROOT_PATH . '/includes/security.php';     // fixed site address, rate limits
require_once ROOT_PATH . '/includes/gst.php';          // invoice numbers + GST split
require_once ROOT_PATH . '/includes/mailer.php';
require_once ROOT_PATH . '/includes/account.php';
require_once ROOT_PATH . '/includes/reviews.php';
require_once ROOT_PATH . '/includes/automation.php';   // event hooks + scheduled jobs (see Admin → Settings → Automation)

// Live site: if an update emptied the uploads folder, put the photos back before the page is built.
try { uploads_guard(); } catch (Throwable $e) { error_log('uploads_guard: ' . $e->getMessage()); }
