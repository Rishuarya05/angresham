<?php
require_once __DIR__ . '/../../config/config.php';
redirect('admin/categories/manage-categories.php?edit=' . (int)($_GET['id'] ?? 0));
