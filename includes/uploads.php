<?php
/**
 * AngResham — uploaded photos and videos: a spare copy outside the website folder.
 *
 * Why: photos added through the admin live in assets/uploads/. They are store content, not code, so they are
 * not on GitHub. Putting a new version online by emptying the website folder first deletes them too
 * (19 Dec 2026: every saree on the live site lost its photos that way).
 *
 * How: on the live site every upload is also copied to "angresham-uploads", a folder NEXT TO the website
 * folder, which an update of the site doesn't touch. The small file assets/uploads/.kept means "nothing has
 * emptied this folder". When it is gone, whatever is missing is copied back before the page is built.
 * Files deleted on purpose go through delete_upload(), which removes the spare copy as well,
 * so they never come back.
 *
 * Switch / other place: 'uploads_copy' in config/environment.php. Off on a local copy.
 */

const UPLOAD_KINDS = ['products', 'categories', 'banners', 'reviews', 'videos'];
const UPLOAD_PATH  = '#^assets/uploads/(products|categories|banners|reviews|videos)/([A-Za-z0-9_-]+\.(?:webp|jpe?g|png|gif|avif|mp4|webm|mov))$#i';

/** The spare folder, made on first use. '' = there is none (local copy, switched off, or it can't be made). */
function uploads_spare_dir(): string {
    static $dir = null;
    if ($dir !== null) { return $dir; }
    $set = defined('UPLOADS_COPY') ? UPLOADS_COPY : 'auto';
    if ($set === 'auto') {
        $next = dirname(ROOT_PATH) . '/angresham-uploads';
        // (a command-line cron on the live server counts as "development", so there the folder itself is the sign)
        $set = APP_ENV === 'production' || (PHP_SAPI === 'cli' && @is_dir($next)) ? $next : '';
    }
    $path = is_string($set) ? rtrim(str_replace('\\', '/', $set), '/') : '';
    // Inside the website folder it would be wiped together with the originals
    if ($path === '' || str_starts_with($path . '/', str_replace('\\', '/', ROOT_PATH) . '/')) { return $dir = ''; }
    if (!@is_dir($path) && !@mkdir($path, 0755, true)) { return $dir = ''; }
    if (!@is_writable($path)) { return $dir = ''; }
    if (!@is_file($path . '/.htaccess')) { @file_put_contents($path . '/.htaccess', "Require all denied\n"); }
    if (!@is_file($path . '/READ-ME.txt')) {
        @file_put_contents($path . '/READ-ME.txt', "Spare copy of the photos and videos uploaded to the AngResham store.\r\n"
            . "The website keeps it up to date by itself and takes photos back from it if an update\r\nof the site ever empties assets/uploads. Please don't delete this folder.\r\n");
    }
    return $dir = $path;
}

/** Made from another photo and easy to make again: the phone-size copy and the picture for shared links. */
function upload_is_derived(string $name): bool {
    return (bool)preg_match('/-(sm\.webp|share\.jpg)$/i', $name);
}

/** Copy one file so that a half-written one is never left in place (two visits may copy the same one). */
function upload_copy(string $from, string $to): bool {
    if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0775, true) && !is_dir(dirname($to))) { return false; }
    $tmp = $to . '.' . bin2hex(random_bytes(4)) . '.part';
    if (!@copy($from, $tmp) || filesize($tmp) !== filesize($from)) { @unlink($tmp); return false; }
    @touch($tmp, (int)filemtime($from));
    if (@rename($tmp, $to)) { return true; }
    @unlink($tmp);
    return is_file($to);                                                // another visit was quicker
}

/** Is this upload on the server? A missing one is first looked for in the spare copy. */
function upload_present(string $rel): bool {
    $abs = ROOT_PATH . '/' . $rel;
    if (is_file($abs)) { return true; }
    if (!preg_match(UPLOAD_PATH, $rel, $m) || ($spare = uploads_spare_dir()) === '') { return false; }
    return is_file("$spare/$m[1]/$m[2]") && upload_copy("$spare/$m[1]/$m[2]", $abs);
}

/**
 * Delete an uploaded file for good: the file, the smaller pictures made from it and the spare copy.
 * Every deliberate delete goes through here (a plain unlink() would let the spare copy bring it back).
 */
function delete_upload(string $rel): bool {
    if (!preg_match(UPLOAD_PATH, $rel, $m)) { return false; }
    $abs  = ROOT_PATH . '/' . $rel;
    $stem = preg_replace('/\.[^.]+$/', '', $abs);
    foreach (['-sm.webp', '-share.jpg'] as $x) { if (is_file($stem . $x)) { @unlink($stem . $x); } }
    $spare = uploads_spare_dir();
    if ($spare !== '' && is_file("$spare/$m[1]/$m[2]")) { @unlink("$spare/$m[1]/$m[2]"); }
    return is_file($abs) && @unlink($abs);
}

/** Originals in one folder (photos and videos only — nothing else is ever copied). */
function upload_names(string $dir): array {
    $out = [];
    foreach (@scandir($dir) ?: [] as $n) {
        if (preg_match('/^[A-Za-z0-9_-]+\.(webp|jpe?g|png|gif|avif|mp4|webm|mov)$/i', $n) && !upload_is_derived($n)) { $out[] = $n; }
    }
    return $out;
}

/**
 * Make both folders complete: first take back what the website folder lost, then copy new uploads to the spare one.
 * Stops after $seconds, so a page never waits long; the next visit carries on.
 * Returns ['back' => files put back, 'saved' => files copied to the spare folder,
 *          'state' => 'done' | 'more' (out of time) | 'failed' (a copy didn't work, e.g. disk full) | 'busy' | 'off'].
 */
function uploads_sync(float $seconds = 8.0): array {
    $r = ['back' => 0, 'saved' => 0, 'state' => 'off'];
    $spare = uploads_spare_dir();
    if ($spare === '') { return $r; }
    $lock = @fopen($spare . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { $r['state'] = 'busy'; return $r; }      // another visit is doing it
    $site = ROOT_PATH . '/assets/uploads';
    $stop = microtime(true) + $seconds;
    $r['state'] = 'done';
    foreach ([[$spare, $site, 'back'], [$site, $spare, 'saved']] as [$from, $to, $what]) {
        foreach (UPLOAD_KINDS as $kind) {
            foreach (upload_names("$from/$kind") as $name) {
                if (is_file("$to/$kind/$name")) { continue; }
                if (microtime(true) > $stop) { $r['state'] = 'more'; break 3; }
                if (upload_copy("$from/$kind/$name", "$to/$kind/$name")) { $r[$what]++; } else { $r['state'] = 'failed'; }
            }
        }
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    if ($r['back'] > 0) {
        log_activity('photos_back', 'store', null, $r['back'] . ' uploaded photo' . ($r['back'] === 1 ? ' was' : 's were')
            . ' missing from the website folder and ' . ($r['back'] === 1 ? 'has' : 'have') . ' been put back from the spare copy', 'system');
    }
    return $r;
}

/** Runs on every request (config.php): one quick file check while everything is in place. */
function uploads_guard(): void {
    if ((defined('UPLOADS_COPY') ? UPLOADS_COPY : 'auto') === 'auto' && APP_ENV !== 'production') { return; }
    if (!empty($_FILES)) { register_shutdown_function('uploads_sync', 5.0); }        // keep what is being uploaded now
    $kept = ROOT_PATH . '/assets/uploads/.kept';
    if (is_file($kept) || uploads_spare_dir() === '') { return; }
    // The folder was emptied, replaced or is new. Something that keeps failing is tried once a minute, not on every visit.
    $failed = uploads_spare_dir() . '/.failed';
    if (is_file($failed) && filemtime($failed) > time() - 60) { return; }
    $state = uploads_sync()['state'];
    if ($state === 'more' || $state === 'busy') { return; }                          // the next visit carries on
    $note = "The uploads are complete. If this file disappears, the website takes missing photos back from its spare copy (includes/uploads.php).\n";
    if ($state !== 'done' || @file_put_contents($kept, $note) === false) { @touch($failed); }
}

/** Scheduled job: new files that arrived another way (File Manager, FTP, a restored backup) are copied too. */
function auto_job_photo_copy(): string {
    $r = uploads_sync(20.0);
    $say = array_filter([$r['back'] ? $r['back'] . ' put back' : '', $r['saved'] ? $r['saved'] . ' new copied' : '']);
    return $say ? implode(', ', $say) : ($r['state'] === 'done' ? 'complete' : $r['state']);
}

/** [how many uploads there are, how many of them have a spare copy] (for the admin). */
function uploads_copied(): array {
    $spare = uploads_spare_dir();
    $all = $copied = 0;
    foreach (UPLOAD_KINDS as $kind) {
        foreach (upload_names(ROOT_PATH . '/assets/uploads/' . $kind) as $name) {
            $all++;
            if ($spare !== '' && is_file("$spare/$kind/$name")) { $copied++; }
        }
    }
    return [$all, $copied];
}

/**
 * Photos the store still lists but that aren't on the server any more (for the admin):
 * ['sarees' => [id => name], 'categories' => [names], 'banners' => [titles], 'files' => how many].
 */
function lost_uploads(): array {
    $r = ['sarees' => [], 'categories' => [], 'banners' => [], 'files' => 0];
    $lost = fn($u) => !photo_available((string)$u);
    foreach (db()->query("SELECT p.id, p.name, i.image_url FROM product_images i JOIN products p ON p.id = i.product_id WHERE i.status = 'active' AND i.image_url <> '' ORDER BY p.name") as $x) {
        if ($lost($x['image_url'])) { $r['sarees'][(int)$x['id']] = $x['name']; $r['files']++; }
    }
    foreach (db()->query("SELECT name, image_url FROM categories WHERE image_url IS NOT NULL AND image_url <> ''") as $x) {
        if ($lost($x['image_url'])) { $r['categories'][] = $x['name']; $r['files']++; }
    }
    foreach (db()->query("SELECT title, image_url FROM banners WHERE image_url IS NOT NULL AND image_url <> ''") as $x) {
        if ($lost($x['image_url'])) { $r['banners'][] = $x['title']; $r['files']++; }
    }
    return $r;
}

/** "12 sarees, 3 categories and 1 banner" for a lost_uploads() result. */
function lost_uploads_text(array $lost): string {
    $parts = [];
    foreach ([['sarees', 'saree', 'sarees'], ['categories', 'category', 'categories'], ['banners', 'banner', 'banners']] as [$k, $one, $many]) {
        if ($n = count($lost[$k])) { $parts[] = $n . ' ' . ($n === 1 ? $one : $many); }
    }
    $last = array_pop($parts);
    return $parts ? implode(', ', $parts) . ' and ' . $last : (string)$last;
}
