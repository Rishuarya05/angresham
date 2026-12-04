<?php
/** AngResham — Admin logout */
require_once __DIR__ . '/../config/config.php';
unset($_SESSION['admin_id']);
redirect('admin/login.php');
