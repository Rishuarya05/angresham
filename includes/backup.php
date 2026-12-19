<?php
/**
 * AngResham — full database backups (structure + data as a .sql file).
 * Used by Admin → Launch checklist ("Download backup now") and the nightly automatic backup
 * (auto_job_backup() in includes/automation.php), which keeps the last BACKUP_KEEP copies in
 * logs/backups/ (the logs folder is never served to the web).
 */

const BACKUP_KEEP = 7;

/** Write a complete backup to an open stream (php://output, a file, or a gzip stream). */
function db_backup_write($fh, ?callable $write = null): void {
    $write = $write ?: fn(string $s) => fwrite($fh, $s);
    $db = db();
    $write("-- AngResham database backup · " . date('d M Y, h:i A') . "\n-- Restore with: mysql -u USER -p DATABASE < this-file.sql\n"
        . "-- The Gmail App Password is stored encrypted; on a new server re-enter it in Admin → Settings → Email.\n\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
    $tables = $db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
    foreach ($tables as [$table]) {
        $create = $db->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM)[1];
        $write("DROP TABLE IF EXISTS `$table`;\n$create;\n\n");
        // Row by row from the server (unbuffered), so a big orders table never has to fit in memory.
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $rows = $db->query('SELECT * FROM `' . $table . '`', PDO::FETCH_ASSOC);
            $batch = [];
            foreach ($rows as $r) {
                $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string)$v), $r)) . ')';
                if (count($batch) === 200) { $write("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
            }
            $rows->closeCursor();
            if ($batch) { $write("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n"); }
        } finally {
            $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
        $write("\n");
    }
    $write("SET FOREIGN_KEY_CHECKS = 1;\n");
}

function backup_dir(): string { return ROOT_PATH . '/logs/backups'; }

/** Save a gzipped backup into logs/backups/ and keep only the newest BACKUP_KEEP. Returns the file name. */
function db_backup_to_file(): string {
    $dir = backup_dir();
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Require all denied\n"); }
    $name = 'angresham-backup-' . date('Y-m-d-Hi') . '.sql.gz';
    $gz = gzopen($dir . '/' . $name . '.part', 'wb6');
    if (!$gz) { throw new RuntimeException('Could not write to ' . $dir); }
    try {
        db_backup_write(null, fn(string $s) => gzwrite($gz, $s));
    } finally {
        gzclose($gz);
    }
    rename($dir . '/' . $name . '.part', $dir . '/' . $name);
    $all = glob($dir . '/angresham-backup-*.sql.gz') ?: [];
    rsort($all);
    foreach (array_slice($all, BACKUP_KEEP) as $old) { @unlink($old); }
    foreach (glob($dir . '/*.part') ?: [] as $p) { if (filemtime($p) < time() - 86400) { @unlink($p); } }
    return $name;
}

/** Saved automatic backups, newest first: [['name' =>, 'size' =>, 'time' =>], …] */
function backup_files(): array {
    $out = [];
    foreach (glob(backup_dir() . '/angresham-backup-*.sql.gz') ?: [] as $f) {
        $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}
