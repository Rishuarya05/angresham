<?php
/** AngResham — Web app manifest ("Add to Home Screen"), built with the correct base path. */
require_once __DIR__ . '/config/config.php';
header('Content-Type: application/manifest+json; charset=UTF-8');
echo json_encode([
    'name'             => get_setting('site_name', 'AngResham') . ' — Premium Sarees',
    'short_name'       => get_setting('site_name', 'AngResham'),
    'description'      => 'Handpicked premium sarees — silk, Banarasi, wedding, party and daily wear.',
    'start_url'        => url(''),
    'scope'            => url(''),
    'display'          => 'standalone',
    'background_color' => '#FBF6EE',
    'theme_color'      => '#6E1124',
    'icons'            => [
        ['src' => asset('images/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => asset('images/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ['src' => asset('images/favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
