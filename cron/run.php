<?php
/**
 * AngResham — run the store automation jobs now.
 *
 * Recommended once the site is live (reliable even when nobody visits):
 *   Windows Task Scheduler, every 15 minutes:
 *     C:\xampp\php\php.exe C:\xampp\htdocs\Angresham-main\cron\run.php
 *   Linux cron, every 15 minutes:  php /path/to/site/cron/run.php
 *   or any uptime/cron service calling:  https://your-site/cron/run.php?key=<key from Admin → Settings → Automation>
 *
 * Add --force on the command line to ignore the 10-minute spacing.
 */
$cli = PHP_SAPI === 'cli';

if ($cli) {
    // From the command line there's no web request, so reuse the site address saved by the last web run
    // (logs/site-url.txt) — that keeps links inside automated emails pointing at the real site.
    $saved = @file_get_contents(__DIR__ . '/../logs/site-url.txt');
    if ($saved && preg_match('#^(https?)://([^/]+)(/.*)?$#', trim($saved), $m)) {
        $_SERVER['HTTP_HOST'] = $m[2];
        if ($m[1] === 'https') { $_SERVER['HTTPS'] = 'on'; }
        define('BASE_URL', rtrim($m[3] ?? '/', '/') ?: '/');
    } else {
        // Not visited yet: assume the usual XAMPP layout (htdocs/<this folder>) on localhost.
        $_SERVER['HTTP_HOST'] = 'localhost';
        define('BASE_URL', '/' . basename(dirname(__DIR__)));
    }
}
require_once __DIR__ . '/../config/config.php';

if (!$cli) {
    $key = (string)get_setting('automation_key', '');
    if ($key === '' || !hash_equals($key, (string)($_GET['key'] ?? ''))) {
        http_response_code(403);
        header('Content-Type: text/plain');
        exit("Forbidden — use the key shown in Admin → Settings → Automation.\n");
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$force = $cli ? in_array('--force', $argv ?? [], true) : isset($_GET['force']);
$result = run_automations($force);
echo 'AngResham automation · ' . date('d M Y, h:i A') . "\n";
foreach ($result as $job => $r) { echo str_pad($job, 26) . ' ' . (is_scalar($r) ? $r : json_encode($r)) . "\n"; }
