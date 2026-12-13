<?php
/** AngResham — Admin settings sub-navigation (included by the settings pages; not a page itself). */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }
$cur = basename($_SERVER['SCRIPT_NAME']);
$tabs = [
    'website-settings.php'  => 'Website',
    'shipping-settings.php' => 'Shipping',
    'payment-settings.php'  => 'Payment',
    'email.php'             => 'Email',
    'automation.php'        => 'Automation',
    'launch.php'            => 'Launch checklist',
    'account.php'           => 'My account',
];
?>
<nav class="sub-tabs" aria-label="Settings sections">
    <?php foreach ($tabs as $file => $label): ?>
        <a class="<?= $cur === $file ? 'active' : '' ?>" href="<?= url('admin/settings/' . $file) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
