<?php
/** AngResham — Homepage sections sub-navigation (included by the admin/homepage pages; not a page itself). */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }
$cur = basename($_SERVER['SCRIPT_NAME']);
$tabs = [
    'index.php' => 'Occasion, Best Sellers & bridal',
    'loom.php'  => 'The Art of the Loom',
];
?>
<nav class="sub-tabs" aria-label="Homepage sections">
    <?php foreach ($tabs as $file => $label): ?>
        <a class="<?= $cur === $file ? 'active' : '' ?>" href="<?= url('admin/homepage/' . $file) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
