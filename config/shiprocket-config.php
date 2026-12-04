<?php
/**
 * AngResham — Shiprocket configuration
 * Store credentials securely on the server. Never expose the API token in frontend.
 * The auth token is generated from email/password via the Shiprocket auth endpoint.
 */

return (static function () {
$config = [
    'email'        => 'YOUR_SHIPROCKET_EMAIL',
    'password'     => 'YOUR_SHIPROCKET_PASSWORD',
    'base_url'     => 'https://apiv2.shiprocket.in/v1/external',
    'pickup_location' => 'Primary',     // pickup nickname configured in Shiprocket
    'pickup_pincode'  => '',             // your warehouse pincode (for serviceability checks)
    'channel_id'   => '',                // optional channel id
    // Default parcel dimensions/weight used when creating a shipment
    'default_weight' => 0.5,             // kg
    'default_length' => 30,              // cm
    'default_breadth'=> 25,
    'default_height' => 5,
];

// Real values go in config/shiprocket-config.local.php — it is never committed to git (see .gitignore).
// It returns only the keys you change, e.g.  <?php return ['key' => 'value'];
$local = __DIR__ . '/shiprocket-config.local.php';
return is_file($local) ? array_replace($config, (array) require $local) : $config;
})();
