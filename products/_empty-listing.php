<?php if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; } ?>
<div class="empty-ornate">
    <div class="art">
        <svg viewBox="0 0 96 96" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" aria-hidden="true">
            <path d="M48 20c3 9 3 15 0 24-3-9-3-15 0-24Z" fill="currentColor" stroke="none" opacity=".5"/>
            <path d="M48 46c-6-4-9-10-9-18 6 3 9 9 9 18Zm0 0c6-4 9-10 9-18-6 3-9 9-9 18Z" fill="currentColor" stroke="none" opacity=".7"/>
            <path d="M49 48C39 46 32 41 27 33c9-1 17 4 22 15Zm-2 0c10-2 17-7 22-15-9-1-17 4-22 15Z" fill="currentColor" stroke="none"/>
        </svg>
    </div>
    <h3>No sarees found</h3>
    <p>Try another filter.</p>
    <a href="<?= e(url('products/')) ?>" class="btn btn-primary">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="margin-right:2px"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
        Clear All Filters
    </a>
</div>
