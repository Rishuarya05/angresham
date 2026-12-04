<?php
require_once __DIR__ . '/../../config/config.php';
redirect('admin/banners/manage-banners.php?edit=' . (int)($_GET['id'] ?? 0));
