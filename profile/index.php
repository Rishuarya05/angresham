<?php
/** AngResham — Account entry: dashboard if logged in, else login. */
require_once __DIR__ . '/../config/config.php';
if (is_logged_in()) {
    require __DIR__ . '/profile.php';
} else {
    redirect('profile/login.php');
}
