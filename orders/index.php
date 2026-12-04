<?php
/** AngResham — Orders entry: My Orders if logged in, else track page. */
require_once __DIR__ . '/../config/config.php';
if (is_logged_in()) {
    require __DIR__ . '/my-orders.php';
} else {
    redirect('orders/track-order.php');
}
