<?php
/** AngResham — robots.txt (served via .htaccess rewrite so the sitemap URL is always absolute). */
require_once __DIR__ . '/config/config.php';
header('Content-Type: text/plain; charset=UTF-8');
$base = rtrim(url(''), '/');
$private = ['admin/', 'cart/', 'checkout/', 'payment/', 'profile/', 'orders/', 'wishlist/', 'shipment/', 'config/', 'includes/', 'database/', 'logs/'];
$rules = function () use ($private, $base) {
    foreach ($private as $p) { echo 'Disallow: ' . $base . '/' . $p . "\n"; }
    echo 'Disallow: ' . $base . "/search/?\n";
};

echo "User-agent: *\n";
$rules();

// AI assistants and AI search (ChatGPT, Perplexity, Claude, Gemini, Apple) may read the public shop pages,
// so they can recommend and cite the store. Customer areas stay closed to them too. To opt out of AI use,
// change "Allow" to "Disallow: /" for the bots you don't want. A host / Cloudflare "block AI bots"
// switch overrides this file, so check that too.
echo "\n# AI assistants and AI search: welcome on public pages (see llms.txt)\n";
foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'Google-Extended', 'Applebot-Extended'] as $bot) {
    echo "User-agent: $bot\n";
}
echo 'Allow: ' . $base . "/\n";
$rules();

echo "\nSitemap: " . abs_url('sitemap.xml') . "\n";
