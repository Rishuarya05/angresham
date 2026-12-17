<?php
/**
 * AngResham — database updates. Files in database/migrations/ that haven't run on this database yet are
 * listed by db_pending_migrations() and applied by db_run_migrations() (Admin → Launch checklist →
 * "Update database"). What ran is remembered in the table schema_migrations.
 */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }

/** Updates from before this tool existed: the table each one created proves it already ran. */
const MIGRATION_PROOF = [
    '2026-11-27-contact-messages-and-ang20.sql'  => 'contact_messages',
    '2026-11-28-email-accounts.sql'              => 'user_tokens',
    '2026-11-28-newsletter.sql'                  => 'newsletter_subscribers',
    '2026-11-28-reviews-and-stock-alerts.sql'    => 'product_reviews',
    '2026-11-30-automation.sql'                  => 'activity_log',
];

function db_pending_migrations(): array {
    $files = array_map('basename', glob(ROOT_PATH . '/database/migrations/*.sql') ?: []);
    sort($files);
    $done = [];
    if (db_has_table('schema_migrations')) {
        $done = db()->query("SELECT name FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN);
    }
    return array_values(array_filter($files, fn($f) => !in_array($f, $done, true)
        && !(isset(MIGRATION_PROOF[$f]) && db_has_table(MIGRATION_PROOF[$f]))));
}

/** The statements of one file. "USE …" is dropped: the site's own database is used, whatever its name. */
function migration_statements(string $sql): array {
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', str_replace("\r\n", "\n", $sql));
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $out = [];
    foreach (preg_split('/;\s*(?:--[^\n]*)?(?:\n|$)/', $sql) as $st) {
        $st = trim($st);
        if ($st !== '' && !preg_match('/^USE\s/i', $st)) { $out[] = $st; }
    }
    return $out;
}

/** Runs every pending file in date order, stopping at the first problem. Returns [names applied, error text]. */
function db_run_migrations(): array {
    $pending = db_pending_migrations();
    db()->exec("CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(150) NOT NULL PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $note = db()->prepare("INSERT IGNORE INTO schema_migrations (name) VALUES (?)");
    $ran = [];
    foreach ($pending as $f) {
        foreach (migration_statements((string)file_get_contents(ROOT_PATH . '/database/migrations/' . $f)) as $st) {
            try { db()->exec($st); }
            catch (Throwable $e) { return [$ran, $f . ': ' . $e->getMessage()]; }
        }
        $note->execute([$f]);
        $ran[] = $f;
    }
    return [$ran, ''];
}
