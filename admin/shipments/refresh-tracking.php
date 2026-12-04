<?php
/** AngResham — Admin: refresh shipment tracking (admin-guarded wrapper). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

// Delegates to the shipment tracking endpoint, which refreshes from Shiprocket
// (when configured) and returns the latest stored status + events as JSON.
require ROOT_PATH . '/shipment/track-shipment.php';
