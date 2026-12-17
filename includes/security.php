<?php
/**
 * AngResham — site address, rate limits and database-shape helpers (loaded by config.php).
 */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }

/* ---------------------------------------------------------------------------
 * The site's own address. HTTP_HOST is sent by the visitor and can be forged, so on the live site
 * every absolute link (password-reset emails, canonical, sitemap, cron) uses a FIXED address:
 * config/environment.php 'site_url', else the setting `site_url` (Settings → Website; filled in by
 * itself the first time an admin opens the panel on the real domain).
 * ------------------------------------------------------------------------- */

/** "https://www.shop.com/x" → "https://www.shop.com" ('' when it isn't a usable address). */
function clean_origin(string $u): string {
    $u = strtolower(trim($u));
    return preg_match('#^(https?://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::\d{1,5})?)(?:/.*)?$#', $u, $m) ? $m[1] : '';
}

/** The address of this request, as the visitor's browser sent it (not trustworthy on its own). */
function request_origin(): string {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:]+\])(?::\d{1,5})?$/', $host)) { $host = 'localhost'; }
    return ((APP_HTTPS || APP_ENV === 'production') ? 'https' : 'http') . '://' . $host;
}

/** The fixed address set for this site, or ''. */
function configured_origin(): string {
    return clean_origin(defined('APP_SITE_URL') ? APP_SITE_URL : '') ?: clean_origin((string)get_setting('site_url', ''));
}

/** Scheme + host for absolute links, without a trailing slash. */
function site_origin(): string {
    if (APP_ENV === 'production' || PHP_SAPI === 'cli') {
        $fixed = configured_origin();
        if ($fixed !== '') { return $fixed; }
    }
    return request_origin();
}

/** Remember the real domain the first time a signed-in admin uses the live site (never a temporary hosting address). */
function remember_site_origin(): void {
    if (APP_ENV !== 'production' || !APP_HTTPS || configured_origin() !== '') { return; }
    $o = request_origin();
    $host = (string)parse_url($o, PHP_URL_HOST);
    if (strpos($host, '.') === false || filter_var($host, FILTER_VALIDATE_IP) || preg_match('/(hostingersite\.com|hstgr\.(cloud|io)|\.temp\.|preview)/', $host)) { return; }
    set_setting('site_url', $o, 'text', 'general');
}

/* ---------------------------------------------------------------------------
 * Rate limits — counters in logs/limits/, so clearing cookies doesn't reset them.
 * If the folder can't be written the visitor is let through (a full disk must not close the shop).
 * ------------------------------------------------------------------------- */

function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? 'cli'); }

/** Runs $fn(array $times): array on the stored hit times (already limited to the last $window seconds), under a lock. */
function rate_limit_store(string $bucket, string $key, int $window, callable $fn): void {
    $dir = ROOT_PATH . '/logs/limits';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $fh = @fopen($dir . '/' . $bucket . '-' . substr(hash('sha256', $bucket . '|' . strtolower($key)), 0, 32) . '.json', 'c+');
    if (!$fh) { return; }
    flock($fh, LOCK_EX);
    $times = json_decode((string)stream_get_contents($fh), true);
    $times = array_values(array_filter(is_array($times) ? $times : [], fn($t) => is_int($t) && $t > time() - $window));
    $new = $fn($times);
    if ($new !== $times) {
        ftruncate($fh, 0); rewind($fh);
        fwrite($fh, json_encode(array_slice($new, -500)));
    }
    flock($fh, LOCK_UN); fclose($fh);
}

/** Seconds to wait before another try is allowed (0 = go ahead). Doesn't count as a try. */
function rate_limit_wait(string $bucket, string $key, int $max, int $window): int {
    $wait = 0;
    rate_limit_store($bucket, $key, $window, function (array $t) use ($max, $window, &$wait) {
        if (count($t) >= $max) { $wait = max(1, $t[count($t) - $max] + $window - time()); }
        return $t;
    });
    return $wait;
}

/** Count one try. Returns 0 when allowed, else the seconds to wait (a refused try isn't counted). */
function rate_limit_hit(string $bucket, string $key, int $max, int $window): int {
    $wait = 0;
    rate_limit_store($bucket, $key, $window, function (array $t) use ($max, $window, &$wait) {
        if (count($t) >= $max) { $wait = max(1, $t[count($t) - $max] + $window - time()); return $t; }
        $t[] = time();
        return $t;
    });
    return $wait;
}

function rate_limit_clear(string $bucket, string $key): void {
    rate_limit_store($bucket, $key, 86400 * 365, fn(array $t) => []);
}

/** "about 4 minutes" for a waiting message. */
function wait_text(int $seconds): string {
    $m = max(1, (int)ceil($seconds / 60));
    return $m >= 60 ? 'about an hour' : ($m === 1 ? 'a minute' : $m . ' minutes');
}

/* ---------------------------------------------------------------------------
 * Newer columns / tables: code must keep working between uploading the files and
 * pressing "Update database" (Admin → Launch checklist).
 * ------------------------------------------------------------------------- */

function db_has_column(string $table, string $column): bool {
    static $cache = [];
    $k = $table . '.' . $column;
    if (!isset($cache[$k])) {
        try {
            $s = db()->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $s->execute([$table, $column]);
            $cache[$k] = (int)$s->fetchColumn() > 0;
        } catch (Throwable $e) { $cache[$k] = false; }
    }
    return $cache[$k];
}

function db_has_table(string $table): bool {
    static $cache = [];
    if (!isset($cache[$table])) {
        try {
            $s = db()->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
            $s->execute([$table]);
            $cache[$table] = (int)$s->fetchColumn() > 0;
        } catch (Throwable $e) { $cache[$table] = false; }
    }
    return $cache[$table];
}
