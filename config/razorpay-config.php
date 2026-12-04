<?php
/**
 * AngResham — Razorpay configuration
 * Keep your SECRET key on the server only. Never expose it in frontend JS.
 * Use TEST keys first (rzp_test_...), switch to LIVE keys after verification.
 */

return (static function () {
$config = [
    'key_id'         => 'rzp_test_XXXXXXXXXXXXXX',      // safe to send to frontend
    'key_secret'     => 'YOUR_TEST_KEY_SECRET',          // server-side ONLY
    'webhook_secret' => 'YOUR_WEBHOOK_SECRET',           // for verifying webhook signature
    'currency'       => 'INR',
    'company_name'   => 'AngResham',
    'theme_color'    => '#6E1124',
];

// Real values go in config/razorpay-config.local.php — it is never committed to git (see .gitignore).
// It returns only the keys you change, e.g.  <?php return ['key' => 'value'];
$local = __DIR__ . '/razorpay-config.local.php';
return is_file($local) ? array_replace($config, (array) require $local) : $config;
})();
