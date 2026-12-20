<?php
/** AngResham — Search empty state (shared by index.php + search-products.php AJAX). */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }
?>
<div class="empty-ornate empty-search">
    <div class="art">
        <svg viewBox="0 0 96 96" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="41" cy="41" r="21"/>
            <path d="M56 56 73 73"/>
            <path d="M41 33a8 8 0 0 0-8 8" stroke-width="2"/>
            <path d="M75 20c0 3.3 2.2 5.5 5.5 5.5-3.3 0-5.5 2.2-5.5 5.5 0-3.3-2.2-5.5-5.5-5.5 3.3 0 5.5-2.2 5.5-5.5Z" stroke-width="1.7"/>
            <path d="M19 68c0 2.4 1.6 4 4 4-2.4 0-4 1.6-4 4 0-2.4-1.6-4-4-4 2.4 0 4-1.6 4-4Z" stroke-width="1.7"/>
        </svg>
    </div>
    <h3>No sarees found</h3>
    <p>No sarees found for your search.</p>
    <button type="button" class="btn btn-primary" data-search-focus>Try Different Keywords</button>
</div>
<?php include ROOT_PATH . '/includes/keep-browsing.php'; ?>
