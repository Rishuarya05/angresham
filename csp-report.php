<?php
/**
 * AngResham — collects Content-Security-Policy reports (see config/config.php).
 * Browsers POST here when the strict script rule blocks — or, in report-only mode, would block —
 * something. Each distinct problem is written once a day to logs/csp-reports.log (Launch checklist
 * shows the count). Noise from browser extensions is ignored. Nothing is ever sent back.
 */
require_once __DIR__ . '/config/config.php';

http_response_code(204);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || rate_limit_hit('csp', client_ip(), 60, 3600) > 0) { exit; }

$raw = (string)file_get_contents('php://input', false, null, 0, 20000);
$in  = json_decode($raw, true);
if (!is_array($in)) { exit; }
// Old format {"csp-report": {...}} or the Reporting API's [{type, body: {...}}]
$reports = isset($in['csp-report']) ? [$in['csp-report']] : array_map(fn($r) => (array)($r['body'] ?? []), array_is_list($in) ? $in : [$in]);

$dir = ROOT_PATH . '/logs';
foreach (array_slice($reports, 0, 5) as $r) {
    $blocked = (string)($r['blocked-uri'] ?? $r['blockedURL'] ?? '');
    $source  = (string)($r['source-file'] ?? $r['sourceFile'] ?? '');
    if (preg_match('#^(chrome|moz|safari|ms-browser|webkit-masked)-extension|^about:#i', $blocked . ' ' . $source)) { continue; }   // the visitor's add-ons, not our site
    $entry = [
        'page'      => mb_substr(strtok((string)($r['document-uri'] ?? $r['documentURL'] ?? ''), '?'), 0, 200),
        'directive' => mb_substr((string)($r['effective-directive'] ?? $r['effectiveDirective'] ?? $r['violated-directive'] ?? ''), 0, 60),
        'blocked'   => mb_substr($blocked, 0, 200),
        'where'     => mb_substr($source, 0, 200) . (isset($r['line-number']) || isset($r['lineNumber']) ? ':' . (int)($r['line-number'] ?? $r['lineNumber']) : ''),
        'sample'    => mb_substr((string)($r['script-sample'] ?? $r['sample'] ?? ''), 0, 80),
    ];
    // one line per distinct problem per day
    $key  = md5(date('Ymd') . json_encode($entry));
    $seen = $dir . '/limits/csp-' . $key . '.json';   // tidied by the daily housekeeping
    if (is_file($seen)) { continue; }
    @touch($seen);
    @file_put_contents($dir . '/csp-reports.log', date('Y-m-d H:i:s') . ' ' . json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}
