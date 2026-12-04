<?php
/** AngResham — Admin entry */
require_once __DIR__ . '/../config/config.php';
redirect(is_admin() ? 'admin/dashboard.php' : 'admin/login.php');
