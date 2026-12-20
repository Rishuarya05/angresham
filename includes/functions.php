<?php
/**
 * AngResham — Shared helper functions
 */

if (!defined('ROOT_PATH')) {
    // allow standalone include during testing
    require_once __DIR__ . '/../config/config.php';
}

/* ---------------------------------------------------------------------------
 * Output / URL helpers
 * ------------------------------------------------------------------------- */

/** Escape for safe HTML output. */
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Build an absolute app URL from a relative path. */
function url(string $path = ''): string {
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

/** Build an absolute URL into the /assets folder. */
function asset(string $path = ''): string {
    $path = ltrim($path, '/');
    $url  = rtrim(BASE_URL, '/') . '/assets/' . $path;
    // CSS / JS carry their change time, so browsers can cache them for long and still get updates at once.
    if (preg_match('/\.(css|js)$/', $path) && is_file($f = ROOT_PATH . '/assets/' . $path)) {
        $url .= '?v=' . filemtime($f);
    }
    return $url;
}

/**
 * One combined, lightly minified stylesheet for several files in assets/css/ (fewer requests, smaller
 * download). Built on first use into assets/css/bundle-<hash>.css — the hash changes whenever any of
 * the files changes, so browsers never keep an old copy. Same folder, so url(...) paths inside still work.
 * Returns the <link> tags; if the folder can't be written, the separate files are linked instead.
 */
function css_bundle(array $files): string {
    $tags = fn() => implode("\n    ", array_map(fn($f) => '<link rel="stylesheet" href="' . e(asset('css/' . $f)) . '">', $files));
    if (APP_DEBUG) { return $tags(); }                       // while developing: plain files, easy to inspect
    $dir = ROOT_PATH . '/assets/css';
    $sig = '';
    foreach ($files as $f) {
        if (!is_file($dir . '/' . $f)) { return $tags(); }
        $sig .= $f . filemtime($dir . '/' . $f) . filesize($dir . '/' . $f) . '|';
    }
    $name = 'bundle-' . substr(md5($sig), 0, 12) . '.css';
    if (!is_file($dir . '/' . $name)) {
        $css = '';
        foreach ($files as $f) { $css .= "/* {$f} */\n" . file_get_contents($dir . '/' . $f) . "\n"; }
        // Quoted strings (content: "…", data: URIs, font names) are set aside so nothing inside them changes
        // and comments are dropped; one pass, so an apostrophe in a comment or "/*" in a string can't confuse it.
        $keep = [];
        $css = preg_replace_callback('#/\*.*?\*/|"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'#s', function ($m) use (&$keep) {
            if (str_starts_with($m[0], '/*')) { return preg_match('#^/\* [a-z-]+\.css \*/$#', $m[0]) ? $m[0] : ''; }
            $keep[] = $m[0];
            return "\x01" . (count($keep) - 1) . "\x01";
        }, $css);
        $css = preg_replace('/[ \t]*\R[ \t]*/', "\n", $css);                    // indentation
        $css = preg_replace('/\n{2,}/', "\n", $css);
        $css = preg_replace('/\s*([{};,>])\s*/', '$1', $css);                    // spaces around punctuation
        $css = str_replace(';}', '}', $css);
        $css = preg_replace_callback('/\x01(\d+)\x01/', fn($m) => $keep[(int)$m[1]], $css);
        // Written under a name of its own first: several visitors can get here at once, and a half-written file
        // would be remembered by browsers and the CDN for weeks.
        $tmp = $dir . '/' . $name . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $css) !== strlen($css) || !@rename($tmp, $dir . '/' . $name)) {
            @unlink($tmp);
            if (!is_file($dir . '/' . $name)) { return $tags(); }
        }
        foreach (glob($dir . '/bundle-*.css') ?: [] as $old) {               // tidy older builds after a day
            if (basename($old) !== $name && filemtime($old) < time() - 86400) { @unlink($old); }
        }
    }
    return '<link rel="stylesheet" href="' . e(rtrim(BASE_URL, '/') . '/assets/css/' . $name) . '">';
}

/**
 * The store's identity for legal pages, invoices and the Contact page (Admin → Settings → Website).
 * Empty values stay empty — the Launch checklist flags them.
 */
function business_info(): array {
    $support = trim((string)get_setting('support_email', ''));
    return [
        'brand'       => get_setting('site_name', 'AngResham') ?: 'AngResham',
        'legal_name'  => trim((string)get_setting('legal_business_name', '')),
        'address'     => trim((string)get_setting('business_address', '')),
        'phone'       => trim((string)get_setting('business_phone', '')),
        'email'       => $support,
        'gstin'       => trim((string)get_setting('gstin', '')),
        'grievance'   => trim((string)get_setting('grievance_officer', '')),
        'grievance_email' => trim((string)get_setting('grievance_email', '')) ?: $support,
        'city'        => trim((string)get_setting('jurisdiction_city', '')),
    ];
}

/**
 * Where customers post their returns (Settings → Website); one line per row. Falls back to the
 * business address (Settings → Website → Business & legal details). No address is written into
 * the code: the repository is public.
 */
function return_address(): string {
    $set = trim((string)get_setting('return_address', ''));
    if ($set !== '') { return $set; }
    $b = business_info();
    return $b['address'] !== '' ? ($b['legal_name'] ?: $b['brand']) . "\nAttn: Returns\n" . $b['address'] : '';
}

/**
 * Add ?v=<file time> to a local CSS/JS URL built with url() (page-specific files outside /assets).
 * The live site sits at the top of its domain, so its folder part is empty ("/products/product.css"). That is a
 * normal case: treating it as "not ours" once left the live page styles without a version, and visitors saw new
 * pages with styles that were weeks old.
 */
function with_version(string $u): string {
    if (strpos($u, '?') !== false || !preg_match('/\.(css|js)$/', $u)) { return $u; }
    $base = rtrim(BASE_URL, '/') . '/';                                                // "/" live, "/Angresham-main/" locally
    if (!str_starts_with($u, $base) || str_starts_with($u, '//')) { return $u; }        // a file on another site
    if (is_file($f = ROOT_PATH . '/' . substr($u, strlen($base)))) { $u .= '?v=' . filemtime($f); }
    return $u;
}

/** Format a money value for display, e.g. ₹ 2,499. */
function money($amount): string {
    return CURRENCY . ' ' . number_format((float)$amount, 0);
}

/** Like money(), but with paise when there are any (refunds, tax). */
function money_exact($amount): string {
    $a = round((float)$amount, 2);
    return CURRENCY . ' ' . number_format($a, abs($a - round($a)) > 0.004 ? 2 : 0);
}

/** Get the shared PDO instance. */
function db(): PDO {
    global $pdo;
    return $pdo;
}

/** Send a JSON response and stop. */
function json_out($data, int $code = 200): void {
    if ($code === 419) { $code = 403; }   // "session expired": 419 isn't a standard code and Apache turns it into a 500
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/** Path of a "Log out" link: 'admin/logout.php' or 'profile/logout.php' with this session's token. */
function logout_path(string $page): string {
    return $page . '?t=' . rawurlencode(csrf_token());
}

/** Redirect helper. */
function redirect(string $path): void {
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

/** A permanent (301) move, e.g. an old ?id= product link to its readable address. */
function redirect_permanent(string $path): void {
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)), true, 301);
    exit;
}

/**
 * Readable product address: "saree/red-banarasi-silk" (served by products/product-details.php through
 * a rule in .htaccess). Pass the slug when you have it; otherwise it is looked up once per request.
 * Old "products/product-details.php?id=12" links still work and are moved here with a 301.
 */
function product_path(int $id, ?string $slug = null): string {
    static $slugs = [];
    if ($slug === null) {
        if (!array_key_exists($id, $slugs)) {
            try {
                $s = db()->prepare("SELECT slug FROM products WHERE id = ?");
                $s->execute([$id]);
                $slugs[$id] = (string)($s->fetchColumn() ?: '');
            } catch (Throwable $e) { $slugs[$id] = ''; }
        }
        $slug = $slugs[$id];
    }
    return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string)$slug)
        ? 'saree/' . $slug
        : 'products/product-details.php?id=' . $id;
}

/** Readable category address: "sarees/banarasi-silk/" (products/index.php?category=… through .htaccess). */
function category_path(string $slug): string {
    return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) ? 'sarees/' . $slug . '/' : 'products/?category=' . rawurlencode($slug);
}

/** Photo description for a saree: its name plus colour and fabric when the name doesn't say them ("Riya — maroon Banarasi silk saree"). */
function product_alt(array $p): string {
    $name   = trim((string)($p['name'] ?? ''));
    $extras = [];
    foreach (['color', 'fabric'] as $k) {
        $v = trim((string)($p[$k] ?? ''));
        if ($v !== '' && stripos($name, $v) === false) { $extras[] = $k === 'color' ? mb_strtolower($v) : $v; }
    }
    return $extras ? $name . ' — ' . implode(' ', $extras) . (stripos($name, 'saree') === false ? ' saree' : '') : $name;
}

/* ---------------------------------------------------------------------------
 * Settings
 * ------------------------------------------------------------------------- */

/** Read an active setting value (cached for the request). */
function &settings_cache(): array {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $stmt = db()->query("SELECT setting_key, setting_value FROM settings WHERE status = 'active'");
            foreach ($stmt as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            // settings table not ready yet — fall back to defaults
        }
    }
    return $cache;
}

function get_setting(string $key, $default = null) {
    $cache = &settings_cache();
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

/** Upsert a setting value; the request cache is updated too, so later reads see the new value. */
function set_setting(string $key, string $value, string $type = 'text', string $group = 'general'): void {
    $stmt = db()->prepare(
        "INSERT INTO settings (setting_key, setting_value, setting_type, group_name, status)
         VALUES (?, ?, ?, ?, 'active')
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );
    $stmt->execute([$key, $value, $type, $group]);
    $cache = &settings_cache();
    $cache[$key] = $value;
}

/**
 * Strict email check for every form where someone gives us their email (sign-up, account,
 * checkout, newsletter, notify-me, contact, admin setup). Returns an error message, or null if
 * the address is fine. Catches: bad format, misspelt popular providers ("gamail.com" →
 * "Did you mean …@gmail.com?" — such typo domains often really exist, so DNS alone can't
 * catch them) and domains that don't exist at all. Not used on login, so nobody who signed
 * up earlier is ever locked out.
 */
function email_problem(string $email): ?string {
    $email = strtolower(trim($email));
    if ($email === '') { return 'Please enter your email address.'; }
    $at = strrpos($email, '@');
    if ($at === false || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address, like name@gmail.com.';
    }
    $local = substr($email, 0, $at);
    $domain = substr($email, $at + 1);
    if (strlen($local) > 64 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $domain)) {
        return 'Please enter a valid email address, like name@gmail.com.';
    }
    if ($suggest = email_domain_suggestion($domain)) {
        return "Please check the spelling — did you mean {$local}@{$suggest}?";
    }
    if (!email_domain_exists($domain)) {
        return "We couldn't find the email provider \"{$domain}\". Please check the part after the @.";
    }
    return null;
}

/** Popular providers people mistype; returns the provider a typo was meant to be, or null. */
function email_domain_suggestion(string $domain): ?string {
    static $popular = ['gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.in', 'yahoo.in', 'ymail.com', 'rediffmail.com',
        'outlook.com', 'outlook.in', 'hotmail.com', 'live.com', 'live.in', 'msn.com', 'icloud.com', 'me.com', 'mac.com',
        'aol.com', 'protonmail.com', 'proton.me', 'zoho.com', 'zohomail.in'];
    // Real providers that happen to look like a popular one — never "correct" these
    static $real = ['mail.com', 'email.com', 'gmx.com', 'gmx.net', 'rocketmail.com', 'yahoo.co.uk', 'hotmail.co.uk',
        'live.co.uk', 'outlook.co.uk', 'yandex.com', 'yandex.ru', 'zohomail.com', 'tutanota.com', 'hey.com', 'fastmail.com'];
    if (in_array($domain, $popular, true) || in_array($domain, $real, true)) { return null; }
    $best = null; $bestDist = 99;
    foreach ($popular as $p) {
        $d = levenshtein($domain, $p);
        if ($d < $bestDist) { $best = $p; $bestDist = $d; }
    }
    if (strlen($best) >= 9) {
        // gmail.com, hotmail.com, rediffmail.com… — their typos are often bought up and DO exist, so go by spelling alone
        return $bestDist <= 2 ? $best : null;
    }
    // short names (aol.com, msn.com, me.com…): one slip, and only if that domain doesn't exist —
    // a real company like aon.com must never be "corrected"
    return ($bestDist <= 1 && !email_dns_has($domain)) ? $best : null;
}

/** Does this domain exist on the internet (has mail or web records)? Never blocks anyone if DNS itself is unreachable. */
function email_domain_exists(string $domain): bool {
    static $dnsWorks = null;
    if (!function_exists('checkdnsrr')) { return true; }
    if (in_array($domain, ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com', 'rediffmail.com'], true)) { return true; }
    if (email_dns_has($domain)) { return true; }
    if ($dnsWorks === null) { $dnsWorks = email_dns_has('gmail.com'); }   // can we look anything up right now?
    return !$dnsWorks;
}

/** Raw DNS lookup (MX or A record), remembered for the request. */
function email_dns_has(string $domain): bool {
    static $cache = [];
    if (!function_exists('checkdnsrr')) { return true; }
    if (!array_key_exists($domain, $cache)) {
        $cache[$domain] = @checkdnsrr($domain . '.', 'MX') || @checkdnsrr($domain . '.', 'A');
    }
    return $cache[$domain];
}

/**
 * One-time admin setup: until someone completes admin/setup.php, the footer's "AngResham"
 * opens it on a local copy so the owner can choose the admin email + password. On a live server the page
 * also asks for the one-time code it writes to logs/admin-setup-code.log, which only someone with access
 * to the hosting files can read. After that it is closed for good (setting `admin_setup_done` holds the
 * time it was used; changing the admin password in Settings → My account closes it too).
 */
function admin_setup_open(): bool {
    return trim((string)get_setting('admin_setup_done', '')) === '';
}

/* ---------------------------------------------------------------------------
 * Pricing
 * ------------------------------------------------------------------------- */

/** Whole-number discount percentage between MRP and selling price. */
function discount_pct($mrp, $selling): int {
    $mrp = (float)$mrp;
    $selling = (float)$selling;
    if ($mrp <= 0 || $selling >= $mrp) {
        return 0;
    }
    return (int)round((($mrp - $selling) / $mrp) * 100);
}

/* ---------------------------------------------------------------------------
 * Images
 * ------------------------------------------------------------------------- */

/**
 * Resolve a product/banner image URL.
 * Accepts absolute http(s) URLs, app-relative paths, or empty (placeholder). A photo whose file is
 * missing shows the placeholder too, never a broken-image icon with its text spilling over the card.
 */
function image_url(?string $path, string $fallbackName = 'AngResham', int $seed = 0): string {
    $path = trim((string)$path);
    if (!photo_available($path)) {
        return url('assets/images/placeholder.php?c=' . $seed . '&name=' . rawurlencode($fallbackName));
    }
    return preg_match('#^https?://#', $path) ? $path : url(image_rel_path($path));
}

/** Is the file behind a stored photo there? (Photos on other sites count as there; a lost upload is first taken from the spare copy.) */
function photo_available(?string $path): bool {
    $rel = image_rel_path($path);
    if ($rel === '') { return false; }
    if (preg_match('#^(https?:)?//#i', $rel)) { return true; }
    return upload_present((string)strtok($rel, '?'));
}

/** The stored photo, or '' when its file is missing (for places that have their own artwork without a photo). */
function photo_or_none(?string $path): string {
    return photo_available($path) ? trim((string)$path) : '';
}

/**
 * A stored image reference as a site-relative path ("assets/…"). Older order rows saved the
 * display URL ("/AngResham/assets/…"); strip the site folder so it isn't added twice.
 */
function image_rel_path(?string $path): string {
    $path = trim((string)$path);
    if ($path === '' || preg_match('#^(https?:)?//#i', $path)) { return $path; }
    $base = rtrim(BASE_URL, '/');
    if ($base !== '' && str_starts_with($path, $base . '/')) { $path = substr($path, strlen($base)); }
    return ltrim($path, '/');
}

/* ---------------------------------------------------------------------------
 * Phone-size product photos. Every product photo also gets a 600 px WebP copy ("<name>-sm.webp")
 * so phones don't download the full-size picture. New uploads get it straight away; older photos
 * get theirs a few at a time as pages are viewed (a GD resize takes a moment).
 * ------------------------------------------------------------------------- */

const PHOTO_SMALL_PX = 600;

/** Make the small copy of a photo on disk if it is wider than PHOTO_SMALL_PX. Returns its path, or null. */
function make_small_photo(string $abs): ?string {
    if (!function_exists('imagewebp') || !is_file($abs) || str_ends_with($abs, '-sm.webp')) { return null; }
    $small = preg_replace('/\.(jpe?g|png|webp)$/i', '', $abs) . '-sm.webp';
    if (is_file($small)) { return $small; }
    $info = @getimagesize($abs);
    if (!$info || max($info[0], $info[1]) <= PHOTO_SMALL_PX * 1.25 || !image_memory_ok($info[0] * $info[1])) { return null; }
    $src = match ($info['mime'] ?? '') {
        'image/jpeg' => @imagecreatefromjpeg($abs),
        'image/png'  => @imagecreatefrompng($abs),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($abs) : false,
        default      => false,
    };
    if (!$src) { return null; }
    $w = imagesx($src); $h = imagesy($src);
    $s = PHOTO_SMALL_PX / max($w, $h);
    $dst = imagecreatetruecolor(max(1, (int)round($w * $s)), max(1, (int)round($h * $s)));
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
    $src = null;
    $tmp = $small . '.' . bin2hex(random_bytes(4)) . '.part';                // two visitors may make the same one
    if (!@imagewebp($dst, $tmp, 78) || !@rename($tmp, $small)) { @unlink($tmp); return is_file($small) ? $small : null; }
    return $small;
}

/**
 * srcset + sizes attributes for a product photo (site-relative path as stored), or '' when there is
 * no small copy. $sizes describes how wide the image shows, e.g. "(max-width: 640px) 50vw, 300px".
 */
function photo_srcset(?string $path, string $sizes): string {
    static $made = 0;
    $rel = image_rel_path($path);
    if ($rel === '' || !str_starts_with($rel, 'assets/uploads/')) { return ''; }
    $abs   = ROOT_PATH . '/' . $rel;
    $small = preg_replace('/\.(jpe?g|png|webp)$/i', '', $abs) . '-sm.webp';
    if (!is_file($small)) {
        if ($made >= 3 || !is_file($abs)) { return ''; }        // a few per page, so no page is ever slow
        $made++;
        if (!make_small_photo($abs)) { return ''; }
    }
    $full = @getimagesize($abs);
    $sm   = @getimagesize($small);
    if (!$full || !$sm) { return ''; }
    $smUrl = url(substr($small, strlen(ROOT_PATH) + 1));
    return ' srcset="' . e($smUrl) . ' ' . (int)$sm[0] . 'w, ' . e(url($rel)) . ' ' . (int)$full[0] . 'w" sizes="' . e($sizes) . '"';
}

/* ---------------------------------------------------------------------------
 * Picture for shared links (WhatsApp, Facebook, Telegram …)
 * ------------------------------------------------------------------------- */

const SHARE_W = 1200;
const SHARE_H = 630;

/**
 * Those apps show a wide JPEG. Saree photos are tall WebP files, which they crop to the middle or don't show at all,
 * so a saree gets its own picture: the whole photo on a soft, blurred background. Made once, next to the photo
 * ("<name>-share.jpg"). Returns its site-relative path, or null when there is no photo or no GD.
 */
function share_photo(?string $path): ?string {
    $rel = image_rel_path($path);
    if (!str_starts_with($rel, 'assets/uploads/') || !preg_match('/\.(jpe?g|png|webp)$/i', $rel) || !photo_available($rel)) { return null; }
    $outRel = preg_replace('/\.[^.]+$/', '', $rel) . '-share.jpg';
    $out    = ROOT_PATH . '/' . $outRel;
    if (is_file($out)) { return $outRel; }
    foreach (['imagejpeg', 'imagescale', 'imagefilter'] as $need) { if (!function_exists($need)) { return null; } }
    $abs  = ROOT_PATH . '/' . $rel;
    $info = @getimagesize($abs);
    if (!$info || !image_memory_ok($info[0] * $info[1])) { return null; }
    $src = match ($info['mime'] ?? '') {
        'image/jpeg' => @imagecreatefromjpeg($abs),
        'image/png'  => @imagecreatefrompng($abs),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($abs) : false,
        default      => false,
    };
    if (!$src) { return null; }
    $w = imagesx($src); $h = imagesy($src);
    $im = imagecreatetruecolor(SHARE_W, SHARE_H);

    // Background: the photo itself, shrunk to a few pixels, blurred and stretched again (quick and very soft), in the store's maroon
    $k  = max(SHARE_W / $w, SHARE_H / $h);
    $cw = (int)round(SHARE_W / $k); $ch = (int)round(SHARE_H / $k);
    $bg = imagecreatetruecolor(60, 32);
    imagefill($bg, 0, 0, imagecolorallocate($bg, 251, 246, 238));
    imagecopyresampled($bg, $src, 0, 0, intdiv($w - $cw, 2), (int)(($h - $ch) * .3), 60, 32, $cw, $ch);
    for ($i = 0; $i < 8; $i++) { imagefilter($bg, IMG_FILTER_GAUSSIAN_BLUR); }
    // imagescale() blends between the pixels; imagecopyresampled() would leave them visible as squares
    if ($mid = imagescale($bg, 240, 128, IMG_BILINEAR_FIXED)) {
        for ($i = 0; $i < 8; $i++) { imagefilter($mid, IMG_FILTER_GAUSSIAN_BLUR); }
        if ($soft = imagescale($mid, SHARE_W + 40, SHARE_H + 40, IMG_BILINEAR_FIXED)) { imagecopy($im, $soft, 0, 0, 20, 20, SHARE_W, SHARE_H); }
    }
    imagefilledrectangle($im, 0, 0, SHARE_W, SHARE_H, imagecolorallocatealpha($im, 74, 13, 27, 62));

    // The whole photo in the middle, in a thin gold frame
    $s  = min((SHARE_H - 44) / $h, (SHARE_W - 120) / $w);
    $pw = (int)round($w * $s); $ph = (int)round($h * $s);
    $x  = intdiv(SHARE_W - $pw, 2); $y = intdiv(SHARE_H - $ph, 2);
    imagefilledrectangle($im, $x - 5, $y - 5, $x + $pw + 4, $y + $ph + 4, imagecolorallocate($im, 217, 190, 130));
    imagefilledrectangle($im, $x - 3, $y - 3, $x + $pw + 2, $y + $ph + 2, imagecolorallocate($im, 251, 246, 238));
    imagecopyresampled($im, $src, $x, $y, 0, 0, $pw, $ph, $w, $h);

    imageinterlace($im, true);
    $tmp = $out . '.' . bin2hex(random_bytes(4)) . '.part';
    foreach ([84, 72, 58] as $q) {                                       // WhatsApp skips pictures that are too heavy
        if (!@imagejpeg($im, $tmp, $q)) { @unlink($tmp); return null; }
        clearstatcache(true, $tmp);
        if (filesize($tmp) < 290 * 1024) { break; }
    }
    if (!@rename($tmp, $out)) { @unlink($tmp); return is_file($out) ? $outRel : null; }     // another visitor was quicker
    return $outRel;
}

/* ---------------------------------------------------------------------------
 * Auth (storefront users)
 * ------------------------------------------------------------------------- */

/**
 * Logged in = the session names a customer whose account is still active and whose password
 * hasn't changed since this session signed in. A blocked account, or a password changed in
 * another browser, ends the session here (cart, wishlist, reviews and addresses all check this).
 */
function is_logged_in(): bool {
    if (empty($_SESSION['user_id'])) { return false; }
    if (current_user() === null) {
        unset($_SESSION['user_id'], $_SESSION['user_mark']);
        return false;
    }
    return true;
}

/** Stamp of the password a session signed in with (see admin_session_mark()). */
function user_session_mark(?string $passwordHash): string {
    return substr(hash('sha256', 'ag-user|' . (string)$passwordHash), 0, 24);
}

function current_user(): ?array {
    static $cache = [];
    $id = (int)($_SESSION['user_id'] ?? 0);
    if ($id <= 0) { return null; }
    if (!array_key_exists($id, $cache)) {
        $stmt = db()->prepare("SELECT * FROM users WHERE id = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch() ?: null;
        if ($row) {
            $mark = user_session_mark($row['password_hash'] ?? null);
            if (!isset($_SESSION['user_mark'])) {
                $_SESSION['user_mark'] = $mark;              // sessions from before this check
            } elseif (!hash_equals((string)$_SESSION['user_mark'], $mark)) {
                $row = null;                                 // password changed elsewhere
            }
        }
        $cache[$id] = $row;
    }
    return $cache[$id];
}

const ADMIN_IDLE_SECONDS = 3600;   // signed out after an hour without opening anything

/**
 * A signed-in admin whose account is still active, whose password hasn't been changed elsewhere since,
 * and who has been around in the last hour. Anything else ends the admin session.
 */
function is_admin(): bool {
    static $checked = null;
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id <= 0) { return false; }
    if ($checked === $id) { return true; }
    $s = db()->prepare("SELECT password_hash FROM admin_users WHERE id = ? AND status = 'active'");
    $s->execute([$id]);
    $hash = $s->fetchColumn();
    $idle = time() - (int)($_SESSION['admin_seen'] ?? time()) > ADMIN_IDLE_SECONDS;
    $mark = $hash === false ? '' : admin_session_mark((string)$hash);
    if ($hash === false || $idle || !hash_equals($mark, (string)($_SESSION['admin_mark'] ?? $mark))) {
        unset($_SESSION['admin_id'], $_SESSION['admin_seen'], $_SESSION['admin_mark']);
        if ($idle) { $_SESSION['admin_idle'] = true; }
        return false;
    }
    $_SESSION['admin_seen'] = time();
    $_SESSION['admin_mark'] = $mark;
    $checked = $id;
    return true;
}

/** Changes whenever the password changes, so other signed-in browsers are signed out. */
function admin_session_mark(string $passwordHash): string {
    return substr(hash('sha256', 'ag|' . $passwordHash), 0, 24);
}

/* ---------------------------------------------------------------------------
 * Cart / Wishlist counts (server-side, for logged-in users)
 * Guests are counted client-side from localStorage.
 * ------------------------------------------------------------------------- */

function cart_count(): int {
    if (!is_logged_in()) {
        return 0;
    }
    $stmt = db()->prepare("SELECT COALESCE(SUM(quantity),0) FROM cart WHERE user_id = ? AND status = 'active'");
    $stmt->execute([$_SESSION['user_id']]);
    return (int)$stmt->fetchColumn();
}

function wishlist_count(): int {
    if (!is_logged_in()) {
        return 0;
    }
    $stmt = db()->prepare("SELECT COUNT(*) FROM wishlist WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return (int)$stmt->fetchColumn();
}

/* ---------------------------------------------------------------------------
 * WhatsApp
 * ------------------------------------------------------------------------- */

function whatsapp_number(): string {
    $n = preg_replace('/\D/', '', (string)get_setting('whatsapp_number', '9999999999'));
    if (strlen($n) === 10) {
        $n = '91' . $n; // default India country code
    }
    return $n;
}

/** WhatsApp chat URL. Until a real number is set in Settings, points to the Contact page instead of a dead chat. */
function whatsapp_link(string $message): string {
    if (!whatsapp_configured()) { return url('legal/contact.php'); }
    return 'https://wa.me/' . whatsapp_number() . '?text=' . rawurlencode($message);
}

/** The WhatsApp logo as inline SVG (fill = currentColor unless a class colours it). */
function wa_icon_svg(string $class = 'wa-ico'): string {
    return '<svg class="' . e($class) . '" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 3C9.4 3 4 8.4 4 15c0 2.1.6 4.1 1.6 5.9L4 29l8.3-1.6c1.7.9 3.6 1.4 5.7 1.4 6.6 0 12-5.4 12-12S22.6 3 16 3Zm0 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-3.6.7.7-3.5-.2-.4c-1-1.6-1.5-3.4-1.5-5.3 0-5.4 4.4-9.8 9.8-9.8s9.8 4.4 9.8 9.8-4.4 9.8-9.9 9.8Zm5.4-7.3c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.7 1-.9 1.2-.2.2-.3.2-.6.1-1.8-.9-3-1.6-4.2-3.6-.3-.5.3-.5.8-1.6.1-.2 0-.4 0-.5 0-.1-.7-1.6-.9-2.2-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.2.2 2.2 3.4 5.3 4.7 2 .8 2.7.9 3.7.8.6-.1 1.8-.8 2.1-1.5.3-.7.3-1.4.2-1.5-.1-.2-.3-.2-.6-.3Z"/></svg>';
}

/**
 * A "get help" link: WhatsApp when configured, otherwise the Contact page with an honest label.
 * $icon is trusted SVG markup shown only on the WhatsApp version.
 */
function wa_help_link(string $message, string $label, string $class = '', string $fallbackLabel = 'Contact us', string $icon = '', string $style = ''): string {
    $styleAttr = $style !== '' ? ' style="' . e($style) . '"' : '';
    if (whatsapp_configured()) {
        return '<a class="' . e($class) . '" href="' . e(whatsapp_link($message)) . '" target="_blank" rel="noopener"' . $styleAttr . '>' . $icon . e($label) . '</a>';
    }
    $class = trim(str_replace('btn-wa', 'btn-outline', $class));
    return '<a class="' . e($class) . '" href="' . e(url('legal/contact.php')) . '"' . $styleAttr . '>' . e($fallbackLabel) . '</a>';
}

/* ---------------------------------------------------------------------------
 * Products
 * ------------------------------------------------------------------------- */

/** Standard product SELECT with the primary image joined in. */
function product_select_base(): string {
    return "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   COALESCE(
                       (SELECT pi.image_url FROM product_images pi
                         WHERE pi.product_id = p.id AND pi.is_primary = 1 AND pi.status='active'
                         ORDER BY pi.sort_order LIMIT 1),
                       (SELECT pi.image_url FROM product_images pi
                         WHERE pi.product_id = p.id AND pi.status='active'
                         ORDER BY pi.sort_order LIMIT 1)
                   ) AS primary_image,
                   (SELECT pi.image_url FROM product_images pi
                     WHERE pi.product_id = p.id AND pi.is_primary = 0 AND pi.status='active'
                     ORDER BY pi.sort_order, pi.id LIMIT 1) AS hover_image,
                   (SELECT ROUND(AVG(r.rating), 1) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved') AS avg_rating,
                   (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved') AS review_count
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id";
}

/** Fetch products by a list of ids, preserving the given order. */
function products_by_ids(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) { return []; }
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $rows = fetch_products("WHERE p.id IN ($in)", $ids);
    $map  = [];
    foreach ($rows as $r) { $map[(int)$r['id']] = $r; }
    $out = [];
    foreach ($ids as $id) { if (isset($map[$id])) { $out[] = $map[$id]; } }
    return $out;
}

/** Fetch products with a custom WHERE/ORDER tail. */
function fetch_products(string $tail = "WHERE p.status='active' ORDER BY p.created_at DESC", array $params = [], int $limit = 0, int $offset = 0): array {
    $sql = product_select_base() . ' ' . $tail;
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int)$limit . ($offset > 0 ? ' OFFSET ' . (int)$offset : '');
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return use_photos_that_exist($stmt->fetchAll());
}

/** A saree whose main photo file is missing is shown with its next photo that is there (normally nothing is missing). */
function use_photos_that_exist(array $rows): array {
    $lost = [];
    foreach ($rows as $r) {
        foreach (['primary_image', 'hover_image'] as $k) {
            if (!empty($r[$k]) && !photo_available($r[$k])) { $lost[(int)$r['id']] = []; }
        }
    }
    if (!$lost) { return $rows; }
    foreach (db()->query("SELECT product_id, image_url FROM product_images WHERE status = 'active' AND product_id IN (" . implode(',', array_keys($lost)) . ") ORDER BY is_primary DESC, sort_order, id") as $i) {
        if (photo_available($i['image_url'])) { $lost[(int)$i['product_id']][] = $i['image_url']; }
    }
    foreach ($rows as &$r) {
        if (isset($lost[(int)$r['id']])) {
            $r['primary_image'] = $lost[(int)$r['id']][0] ?? null;
            $r['hover_image']   = $lost[(int)$r['id']][1] ?? null;
        }
    }
    return $rows;
}

/**
 * Build a WHERE/ORDER tail + params from listing filter inputs ($_GET-style).
 * Recognised keys: category (slug), fabric, color, occasion, min, max, sort.
 * Out-of-stock products are included so the card can show the badge.
 */
/** Products shown per "page" on the listing (more arrive via "Load more"). */
const PRODUCTS_PER_PAGE = 24;

/** Total rows a build_products_filter() tail would return (ORDER BY is ignored). */
function count_products(string $tail, array $params = []): int {
    $where = preg_replace('/\s+ORDER\s+BY\s+.*$/is', '', $tail);
    $stmt  = db()->prepare("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id = p.category_id " . $where);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

/** The store's live categories, slug => name (cached per request). */
function active_categories(): array {
    static $cats = null;
    if ($cats === null) {
        try {
            $cats = db()->query("SELECT slug, name FROM categories WHERE status = 'active' ORDER BY sort_order, id")->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable $e) {
            $cats = [];
        }
    }
    return $cats;
}

/**
 * The live category an old / demo / typed slug means: the exact slug, or a category with the same
 * words ("silk-sarees" ↔ "silk-saree", "party-wear" ↔ "Party"). Null when the store has none.
 */
function resolve_category_slug(string $slug): ?string {
    $slug = strtolower(trim($slug));
    if ($slug === '') { return null; }
    $cats = active_categories();
    if (isset($cats[$slug])) { return $slug; }
    $key = static function (string $s): string {
        $w = preg_split('/[^a-z0-9]+/', strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
        $w = array_filter($w, fn($x) => !in_array($x, ['saree', 'sarees', 'sari', 'saris', 'collection', 'wear', 'edit', 'the'], true));
        $w = array_map(fn($x) => strlen($x) > 3 && str_ends_with($x, 's') && !str_ends_with($x, 'ss') ? substr($x, 0, -1) : $x, $w);
        sort($w);
        return implode(' ', array_unique($w));
    };
    $want = $key($slug);
    if ($want === '') { return null; }
    foreach ($cats as $s => $name) {
        if ($key((string)$s) === $want || $key((string)$name) === $want) { return (string)$s; }
    }
    return null;
}

/** How many sarees customers can see in each live category, slug => count (cached per request). */
function category_counts(): array {
    static $n = null;
    if ($n === null) {
        try {
            $n = array_map('intval', db()->query(
                "SELECT c.slug, COUNT(p.id) FROM categories c LEFT JOIN products p ON p.category_id = c.id AND p.status IN ('active','out_of_stock')
                  WHERE c.status = 'active' GROUP BY c.id, c.slug ORDER BY c.sort_order, c.id"
            )->fetchAll(PDO::FETCH_KEY_PAIR));
        } catch (Throwable $e) { $n = []; }
    }
    return $n;
}

/**
 * Only the categories that have sarees, so menus and tiles never lead to an empty page. An empty one
 * comes back by itself with its first saree. A brand-new store (nothing anywhere) keeps them all.
 */
function stocked_categories(array $cats): array {
    $n  = category_counts();
    $on = array_values(array_filter($cats, fn($c) => ($n[(string)$c['slug']] ?? 0) > 0));
    return $on ?: $cats;
}

/**
 * Site path for a collection link such as "Wedding" or "Banarasi" (header, footer, homepage):
 * that category if it has sarees, else that occasion, else a search for $words if any saree matches,
 * otherwise All Sarees — so these links never open an empty page.
 */
function shop_path(string $slug, string $words = ''): string {
    static $memo = [];
    $k = $slug . '|' . $words;
    if (isset($memo[$k])) { return $memo[$k]; }
    $real = resolve_category_slug($slug);
    if ($real !== null && (category_counts()[$real] ?? 0) > 0) {
        return $memo[$k] = category_path($real);
    }
    $words = trim($words !== '' ? $words : str_replace('-', ' ', $slug));
    foreach (product_distinct('occasion') as $o) {
        if ($words !== '' && mb_strtolower(trim((string)$o)) === mb_strtolower($words)) { return $memo[$k] = 'products/?occasion=' . rawurlencode((string)$o); }
    }
    if ($words !== '' && search_product_ids($words)) {
        return $memo[$k] = 'search/?q=' . rawurlencode($words);
    }
    return $memo[$k] = 'products/';
}

/**
 * Menu / footer collection links: the wanted [label, slug, words] ones this store really has sarees for,
 * topped up to $max with its own fullest categories. Returns [label => site path].
 */
function shop_links(array $wanted, int $max): array {
    $out = [];
    foreach ($wanted as [$label, $slug, $words]) {
        $path = shop_path($slug, $words);
        if ($path !== 'products/' && !in_array($path, $out, true) && count($out) < $max) { $out[$label] = $path; }
    }
    $n = array_filter(category_counts());
    arsort($n);
    foreach ($n as $slug => $_) {
        if (count($out) >= $max) { break; }
        $path = category_path((string)$slug);
        if (!in_array($path, $out, true)) { $out[(string)(active_categories()[$slug] ?? $slug)] = $path; }
    }
    return $out;
}

/** "Under ₹2,000" / "Above ₹10,000" / "₹2,000 – ₹5,000" for a price filter ('' = no price filter). */
function price_range_label($min, $max): string {
    $lo = is_numeric($min) ? (float)$min : 0; $hi = is_numeric($max) ? (float)$max : 0;
    $m  = fn(float $v) => '₹' . number_format($v);
    if ($lo > 0 && $hi > 0) { return $m($lo) . ' – ' . $m($hi); }
    return $hi > 0 ? 'Under ' . $m($hi) : ($lo > 0 ? 'Above ' . $m($lo) : '');
}

/**
 * What a listing page is called, from its filters, so it carries the name of the link that opened it
 * ("Wedding" → "Wedding Sarees", "Best Sellers"). Used by the page and by live filtering (filter-products.php).
 * Returns title, accent, name (both together), sub, all (true = plain "All Sarees"), tiles (filter button values).
 */
function listing_heading(array $g, int $total): array {
    $v = fn(string $k) => trim(is_string($g[$k] ?? null) ? $g[$k] : '');
    $short = fn(string $s, int $w) => mb_strimwidth((string)preg_replace('/\s+/', ' ', $s), 0, $w, '…');
    $cat   = $v('category') !== '' ? (string)(active_categories()[$v('category')] ?? '') : '';
    $price = price_range_label($v('min'), $v('max'));
    $look  = array_filter(['occasion' => $v('occasion'), 'fabric' => $v('fabric'), 'color' => $v('color'), 'price' => $price], fn($x) => $x !== '');

    $title = 'All'; $accent = 'Sarees'; $all = false;
    if ($cat !== '')             { $title = $cat; $accent = ''; }
    elseif (count($look) === 1)  { $title = $short((string)reset($look), 40); $accent = preg_match('/\bsar(ee|i)s?$/i', $title) ? '' : 'Sarees'; }
    elseif ($look)               { $title = 'Your'; $accent = 'Selection'; }
    elseif ($v('sort') === 'best')   { $title = 'Best'; $accent = 'Sellers'; }
    elseif ($v('sort') === 'latest') { $title = 'New'; $accent = 'Arrivals'; }
    else { $all = true; }

    return [
        'title' => $title, 'accent' => $accent, 'name' => trim($title . ' ' . $accent), 'all' => $all,
        'sub'   => $total > 0 ? $total . ' handpicked ' . ($total === 1 ? 'saree' : 'sarees') . ' to explore'
            : ($look ? 'Nothing matches this choice yet. A few you may love are below.' : 'New pieces are on the loom. Meanwhile, a few you may love are below.'),
        'tiles' => [
            'category' => $cat !== '' ? $cat : 'All', 'fabric' => $v('fabric') !== '' ? $short($v('fabric'), 24) : 'All',
            'color' => $v('color') !== '' ? $short($v('color'), 24) : 'All', 'occasion' => $v('occasion') !== '' ? $short($v('occasion'), 24) : 'All',
            'price' => $price !== '' ? $price : 'All',
        ],
    ];
}

/** Words typed by the search box animation: the store's own categories, occasions and prices, so each one finds sarees. */
function search_hint_words(int $max = 7): array {
    static $words = null;
    if ($words === null) {
        $clean = fn($s) => trim((string)preg_replace(['/\s+/', '/\s*\b(sarees?|saris?)$/i'], [' ', ''], trim((string)$s)));
        $cats  = [];
        $n     = array_filter(category_counts());
        arsort($n);                                     // the fullest ones first
        foreach ($n as $slug => $_) { $cats[] = $clean(active_categories()[$slug] ?? ''); }
        try {
            $occ = array_map($clean, db()->query("SELECT occasion FROM products WHERE occasion <> '' AND status IN ('active','out_of_stock') GROUP BY occasion ORDER BY COUNT(*) DESC, occasion LIMIT 8")->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) { $occ = []; }
        $words = [];
        for ($i = 0; $i < max(count($cats), count($occ)); $i++) {
            foreach ([$cats[$i] ?? '', $occ[$i] ?? ''] as $w) {
                if ($w !== '' && mb_strlen($w) <= 22) { $words[mb_strtolower($w)] = $w; }
            }
        }
        $words = array_slice(array_values($words), 0, $max - 1);
        try {
            $low = (float)db()->query("SELECT MIN(selling_price) FROM products WHERE status = 'active'")->fetchColumn();
            foreach ([2000, 3000, 5000, 10000] as $cap) { if ($low > 0 && $low <= $cap) { $words[] = 'under ₹' . number_format($cap); break; } }
        } catch (Throwable $e) { /* catalogue not ready */ }
    }
    return array_slice($words, 0, $max);
}

/** "Popular searches" that really find sarees: the usual ones, topped up with the store's own categories. */
function search_popular_terms(int $max = 8): array {
    $want = ['Pink Saree', 'Silk Saree', 'Wedding Saree', 'Banarasi Saree', 'Saree under 2000', 'Red Saree', 'Green Saree', 'Party Wear Saree'];
    foreach (search_hint_words() as $w) { $want[] = str_starts_with($w, 'under ') ? 'Saree ' . str_replace(['₹', ','], '', $w) : $w . ' Saree'; }
    $out = [];
    foreach ($want as $t) {
        if (count($out) >= $max) { break; }
        if (!isset($out[mb_strtolower($t)]) && search_product_ids($t)) { $out[mb_strtolower($t)] = $t; }
    }
    return array_values($out);
}

function build_products_filter(array $g): array {
    $where  = ["p.status IN ('active','out_of_stock')"];
    $params = [];

    if (!empty($g['category'])) { $where[] = 'c.slug = ?';   $params[] = trim(is_string($g['category']) ? $g['category'] : ''); }
    if (!empty($g['fabric']))   { $where[] = 'p.fabric = ?'; $params[] = trim(is_string($g['fabric']) ? $g['fabric'] : ''); }
    if (!empty($g['color']))    { $where[] = 'p.color = ?';  $params[] = trim(is_string($g['color']) ? $g['color'] : ''); }
    if (!empty($g['occasion'])) { $where[] = 'p.occasion = ?'; $params[] = trim(is_string($g['occasion']) ? $g['occasion'] : ''); }
    if (isset($g['min']) && $g['min'] !== '') { $where[] = 'p.selling_price >= ?'; $params[] = (float)$g['min']; }
    if (isset($g['max']) && $g['max'] !== '') { $where[] = 'p.selling_price <= ?'; $params[] = (float)$g['max']; }

    switch ($g['sort'] ?? 'latest') {
        case 'price_low':  $order = 'p.selling_price ASC';  break;
        case 'price_high': $order = 'p.selling_price DESC'; break;
        // Best Selling = pieces actually sold (confirmed orders onward, not cancelled / unpaid), then featured
        case 'best':       $order = "(SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
                                       WHERE oi.product_id = p.id AND o.order_status IN ('confirmed','processing','shipped','delivered')) DESC,
                                     p.is_featured DESC, p.updated_at DESC"; break;
        default:           $order = 'p.created_at DESC, p.id DESC';
    }
    return ['WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $order, $params];
}

/**
 * Search synonyms: colour families ("purple" also finds lilac / plum / mauve…), Hindi colour
 * names ("lal" = red), occasions and common spellings ("kanjeevaram" = "kanjivaram").
 * word => the other words it should also find. Add new ones here, not in SQL.
 */
function search_synonyms(): array {
    static $map = null;
    if ($map === null) {
        $groups = [
            // colour families (key => what it should also find)
            'red'    => ['crimson', 'maroon', 'wine', 'ruby', 'scarlet', 'cherry', 'burgundy', 'rani'],
            'pink'   => ['rose', 'blush', 'magenta', 'fuchsia', 'rani', 'salmon', 'baby pink', 'onion'],
            'purple' => ['lilac', 'lavender', 'plum', 'mauve', 'violet', 'magenta', 'orchid', 'aubergine', 'wine'],
            'violet' => ['purple', 'lilac', 'lavender', 'plum', 'mauve'],
            'blue'   => ['navy', 'teal', 'turquoise', 'aqua', 'sky', 'cobalt', 'indigo', 'peacock', 'firozi', 'royal'],
            'green'  => ['mint', 'sage', 'teal', 'olive', 'emerald', 'bottle', 'parrot', 'mehendi', 'mehndi', 'pista', 'lime', 'sea green'],
            'yellow' => ['mango', 'lemon', 'mustard', 'haldi', 'turmeric', 'butter'],
            'orange' => ['peach', 'rust', 'coral', 'saffron', 'tangerine', 'apricot'],
            'white'  => ['ivory', 'cream', 'off white', 'off-white', 'offwhite'],
            'offwhite' => ['off white', 'off-white', 'ivory', 'cream'],
            'cream'  => ['ivory', 'off white', 'off-white', 'offwhite', 'beige'],
            'ivory'  => ['cream', 'off white', 'off-white', 'offwhite'],
            'gold'   => ['golden', 'champagne'],
            'golden' => ['gold', 'champagne'],
            'silver' => ['grey', 'gray'],
            'grey'   => ['gray', 'silver', 'charcoal', 'ash', 'smoke'],
            'gray'   => ['grey', 'silver', 'charcoal', 'ash', 'smoke'],
            'black'  => ['charcoal', 'ebony'],
            'brown'  => ['beige', 'coffee', 'chocolate', 'tan', 'camel', 'mocha', 'copper', 'bronze', 'rust'],
            'beige'  => ['nude', 'sand', 'fawn', 'cream'],
            'maroon' => ['wine', 'burgundy'],
            'navy'   => ['navy blue', 'ink blue'],
            'multi'  => ['multicolour', 'multicolor', 'multi colour', 'patchwork'],
            'multicolour' => ['multi', 'multicolor', 'patchwork'],
            'multicolor'  => ['multi', 'multicolour', 'patchwork'],
            // Hindi colour words
            'lal'      => ['red', 'crimson', 'maroon'],
            'gulabi'   => ['pink', 'rose', 'rani'],
            'neela'    => ['blue', 'navy'],  'nila' => ['blue', 'navy'],  'neeli' => ['blue', 'navy'],
            'hara'     => ['green'],         'hari' => ['green'],
            'peela'    => ['yellow', 'mango', 'lemon', 'mustard'],  'pila' => ['yellow', 'mango', 'lemon', 'mustard'],  'peeli' => ['yellow', 'mango', 'lemon'],
            'kala'     => ['black'],         'kali' => ['black'],
            'safed'    => ['white', 'ivory', 'cream'],
            'jamuni'   => ['purple', 'plum', 'lilac'],  'baingani' => ['purple', 'plum'],
            'sunehra'  => ['gold', 'golden'],
            'narangi'  => ['orange', 'peach'],
            // occasions
            'wedding'  => ['bridal', 'bride', 'shaadi'],
            'bridal'   => ['wedding', 'bride'],
            'shaadi'   => ['wedding', 'bridal'],
            'party'    => ['cocktail', 'reception'],
            'festive'  => ['festival', 'puja', 'diwali'],
            'festival' => ['festive', 'puja'],
            'daily'    => ['office', 'casual', 'everyday'],
            'casual'   => ['daily', 'everyday'],
        ];
        // spellings that mean the same thing (every word finds all the others)
        $same = [
            ['kanjivaram', 'kanjeevaram', 'kanchipuram', 'kanjeevram', 'kanjivram', 'kanchi'],
            ['banarasi', 'banarsi', 'benarasi', 'benarsi', 'varanasi'],
            ['chanderi', 'chandheri'],
            ['georgette', 'georgete', 'jorjet'],
            ['chiffon', 'chifon', 'shifon'],
            ['organza', 'organja'],
            ['kasavu', 'kerala'],
            ['sequin', 'sequins', 'sequinned', 'sequined', 'sitara'],
            ['embroidered', 'embroidery'],
            ['zari', 'jari'],
        ];
        $map = $groups;
        foreach ($same as $set) {
            foreach ($set as $word) {
                $map[$word] = array_values(array_unique(array_merge($map[$word] ?? [], array_diff($set, [$word]))));
            }
        }
    }
    return $map;
}

/**
 * A word plus what it should also find (see search_synonyms()), and its plural / "-ish" stem.
 * A family word finds its members; a specific shade ("lilac") finds only itself + spellings.
 */
function search_word_variants(string $w): array {
    $map = search_synonyms();
    $out = array_merge([$w], $map[$w] ?? []);
    // plural / "-ish": "blues" → "blue", "pinkish" → "pink" (and that word's family)
    $stem = null;
    if (mb_strlen($w) > 4 && str_ends_with($w, 'ish')) { $stem = mb_substr($w, 0, -3); }
    elseif (mb_strlen($w) > 3 && str_ends_with($w, 's') && !str_ends_with($w, 'ss')) { $stem = mb_substr($w, 0, -1); }
    if ($stem !== null) { $out = array_merge($out, [$stem], $map[$stem] ?? []); }
    return array_values(array_unique($out));
}

/** The colour family of a specific shade ("maroon" → "red"), so a search also shows similar shades. */
function search_word_family(string $w): ?string {
    static $parent = [
        'red'    => ['maroon', 'crimson', 'wine', 'burgundy', 'scarlet', 'ruby', 'cherry', 'rani'],
        'pink'   => ['rose', 'blush', 'magenta', 'fuchsia', 'salmon', 'onion', 'baby'],
        'purple' => ['lilac', 'lavender', 'plum', 'mauve', 'violet', 'orchid', 'aubergine', 'jamuni', 'baingani'],
        'blue'   => ['navy', 'teal', 'turquoise', 'aqua', 'sky', 'cobalt', 'indigo', 'peacock', 'firozi', 'royal', 'powder', 'ink'],
        'green'  => ['mint', 'sage', 'olive', 'emerald', 'bottle', 'parrot', 'mehendi', 'mehndi', 'pista', 'lime', 'sea'],
        'yellow' => ['mango', 'lemon', 'mustard', 'haldi', 'turmeric', 'butter'],
        'orange' => ['peach', 'rust', 'coral', 'saffron', 'tangerine', 'apricot'],
        'white'  => ['ivory', 'cream', 'offwhite', 'pearl', 'chalk'],
        'grey'   => ['charcoal', 'ash', 'smoke', 'silver', 'steel'],
        'brown'  => ['beige', 'coffee', 'chocolate', 'tan', 'camel', 'mocha', 'copper', 'bronze', 'nude', 'sand', 'fawn'],
        'gold'   => ['champagne', 'golden', 'antique'],
    ];
    foreach ($parent as $family => $shades) {
        if (in_array($w, $shades, true)) { return $family; }
    }
    return null;
}

/** Typing-mistake distance between two words (edits, counting a swapped pair of letters as one). */
function search_typo_distance(string $a, string $b): int {
    $la = strlen($a); $lb = strlen($b);
    if (abs($la - $lb) > 2) { return 3; }
    $d = [];
    for ($i = 0; $i <= $la; $i++) { $d[$i][0] = $i; }
    for ($j = 0; $j <= $lb; $j++) { $d[0][$j] = $j; }
    for ($i = 1; $i <= $la; $i++) {
        for ($j = 1; $j <= $lb; $j++) {
            $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + ($a[$i - 1] === $b[$j - 1] ? 0 : 1));
            if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) { $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1); }
        }
    }
    return $d[$la][$lb];
}

/**
 * Forgiving keyword search: any saree that matches even part of what was typed is shown,
 * best matches first. Looks in name, colour, fabric, occasion, category, SKU, blouse colour,
 * short and full description; price phrases ("under 2000", "below ₹2,000", "above 5k",
 * "between 2000 and 5000") become filters and filler words ("saree", "for", "with"…) are ignored.
 * Each word is matched separately and may also find (in falling order of weight):
 * synonyms / colour family ("purple" → plum, "lal" → red), a word it begins ("purp" → purple),
 * a corrected spelling ("pnik" → pink, "banrasi" → banarasi), similar shades ("lilac" → other
 * purples), and — for 4+ letters — text inside a longer word ("ilac" → lilac).
 * Order: sarees whose own keyword (Admin → Products → "Search keywords") is exactly what was typed are
 * pinned on top; then those matching more of the typed words, then by how strong the match is.
 */
function search_products(string $q): array {
    $ids = search_product_ids($q);
    return $ids ? products_by_ids($ids) : [];
}

/** Lower-case words only; vowel signs (Hindi "लाल") stay part of their word. */
function search_norm($s): string {
    return trim((string)preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower((string)$s)));
}

/** Words that say nothing about which saree is meant. */
const SEARCH_STOP_WORDS = ['saree', 'sarees', 'sari', 'saris', 'saaree', 'saare', 'sadi', 'sarri', 'for', 'the', 'a', 'an', 'and', 'with', 'in', 'of', 'on',
    'to', 'or', 'colour', 'color', 'colours', 'colors', 'coloured', 'colored', 'shade', 'shades', 'wala', 'wali', 'wale',
    'ka', 'ki', 'ke', 'me', 'mein', 'my', 'women', 'woman', 'ladies', 'under', 'below', 'above', 'over', 'from', 'between',
    'upto', 'within', 'less', 'more', 'than', 'max', 'min', 'rs', 'inr', 'price'];

/** What a keyword and a typed search are compared by: filler words, plurals and word order don't matter ("Bridal Sarees" = "bridal"). */
function search_keyword_key(string $s): string {
    $w = array_diff(explode(' ', search_norm($s)), SEARCH_STOP_WORDS, ['']);
    $w = array_map(fn($x) => strlen($x) > 3 && str_ends_with($x, 's') && !str_ends_with($x, 'ss') ? substr($x, 0, -1) : $x, $w);
    sort($w);
    return implode(' ', array_unique($w));
}

/** Admin's keyword text → a clean list: split on commas / new lines, no doubles, up to 20 of 40 letters, 500 in all. */
function clean_keywords(string $text): array {
    $out = []; $len = 0;
    foreach (preg_split('/[,;\r\n]+/', strip_tags($text)) as $k) {
        $k = trim(mb_substr(trim((string)preg_replace('/\s+/u', ' ', $k)), 0, 40));
        if (search_norm($k) === '' || isset($out[mb_strtolower($k)])) { continue; }
        $len += mb_strlen($k) + 2;
        if (count($out) >= 20 || $len > 500) { break; }
        $out[mb_strtolower($k)] = $k;
    }
    return array_values($out);
}

/** The ids search_products() shows, best first (light: no photos or prices are loaded). */
function search_product_ids(string $q): array {
    static $memo = [];
    if (isset($memo[$q])) { return $memo[$q]; }
    return $memo[$q] = search_product_ids_run($q);
}

function search_product_ids_run(string $q): array {
    $q = trim($q);
    if ($q === '') { return []; }
    $typed = $q;

    $num = static function (string $n, string $k = ''): float {
        $v = (float)str_replace(',', '', $n);
        return strtolower($k) === 'k' ? $v * 1000 : $v;
    };
    $amount = '(?:₹|rs\.?|inr)?\s*(\d[\d,]*(?:\.\d+)?)\s*(k\b)?';
    $priceMax = null;
    $priceMin = null;
    if (preg_match('/\bbetween\s*' . $amount . '\s*(?:and|to|-)\s*' . $amount . '/iu', $q, $m)) {
        $priceMin = $num($m[1], $m[2] ?? '');
        $priceMax = $num($m[3], $m[4] ?? '');
        if ($priceMin > $priceMax) { [$priceMin, $priceMax] = [$priceMax, $priceMin]; }
        $q = str_replace($m[0], ' ', $q);
    } else {
        if (preg_match('/\b(?:under|below|less than|upto|up to|within|max)\s*' . $amount . '/iu', $q, $m)) {
            $priceMax = $num($m[1], $m[2] ?? '');
            $q = str_replace($m[0], ' ', $q);
        }
        if (preg_match('/\b(?:above|over|more than|from|min)\s*' . $amount . '/iu', $q, $m)) {
            $priceMin = $num($m[1], $m[2] ?? '');
            $q = str_replace($m[0], ' ', $q);
        }
    }

    // Words to look for
    $stop  = SEARCH_STOP_WORDS;
    $key   = search_keyword_key($q);      // what a saree's own keyword must equal to be pinned (price words already taken out)
    $typed = search_norm($typed);         // … or the typed text word for word
    $q     = preg_replace('/\boff[\s\-]*white\b/iu', 'offwhite', $q);   // "off white" / "off-white" is one colour
    $tokens = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
    $words  = array_values(array_unique(array_filter($tokens, fn($w) => !in_array($w, $stop, true) && (mb_strlen($w) > 1 || ctype_digit($w)))));
    $words  = array_slice($words, 0, 8);
    $filler = (bool)array_intersect($tokens, $stop);   // e.g. just "sarees"

    $where  = ["p.status IN ('active','out_of_stock')"];
    $params = [];
    if ($priceMax !== null) { $where[] = 'p.selling_price <= ?'; $params[] = $priceMax; }
    if ($priceMin !== null) { $where[] = 'p.selling_price >= ?'; $params[] = $priceMin; }
    $order = ' ORDER BY p.is_featured DESC, p.created_at DESC, p.id DESC';

    // The searchable text of every live saree (one light query — the catalogue is small); ranked in PHP.
    $norm = 'search_norm';
    $hasKw = db_has_column('products', 'keywords');
    // field => weight. "Weak" fields only count the typed word itself or its corrected spelling,
    // never a synonym ("…styled with an ivory blouse" is not a white saree).
    $weights = ['keywords' => 7, 'color' => 6, 'sku' => 6, 'name' => 4, 'category_name' => 3, 'fabric' => 3, 'occasion' => 3,
                'blouse_color' => 1, 'short_description' => 1, 'description' => 0.5];
    $weak    = ['blouse_color' => true, 'short_description' => true, 'description' => true];
    $stmt = db()->prepare(
        "SELECT p.id, p.name, p.color, p.fabric, p.occasion, p.sku, p.blouse_color, p.short_description, p.description, " . ($hasKw ? 'p.keywords' : 'NULL AS keywords') . ", c.name AS category_name
           FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE " . implode(' AND ', $where) . $order
    );
    $stmt->execute($params);
    $docs = []; $vocab = []; $pinned = [];
    foreach ($stmt as $r) {
        $doc = [];
        foreach ($r['keywords'] ? explode(',', (string)$r['keywords']) : [] as $kw) {
            if (($key !== '' && search_keyword_key($kw) === $key) || ($typed !== '' && search_norm($kw) === $typed)) { $pinned[(int)$r['id']] = true; break; }
        }
        foreach ($weights as $f => $_) {
            $doc[$f] = ' ' . $norm($r[$f] ?? '') . ' ';   // spaces at both ends: ' ' . word = "starts a word"
            if (!isset($weak[$f]) || $f === 'short_description') {
                foreach (explode(' ', $doc[$f]) as $t) { if (strlen($t) >= 3 && !ctype_digit($t)) { $vocab[$t] = true; } }
            }
        }
        $docs[(int)$r['id']] = $doc;
    }
    if (!$docs) { return []; }
    if (!$words) {
        // Only filler / a price was typed ("sarees", "under 3000"): show everything that fits, pinned ones first.
        // A lone letter ("q") or punctuation means nothing yet — no results (unless it is somebody's keyword).
        $rest = ($priceMax === null && $priceMin === null && !$filler) ? [] : array_diff(array_keys($docs), array_keys($pinned));
        return array_merge(array_keys($pinned), array_values($rest));
    }
    $synonyms = search_synonyms();
    foreach (array_keys($synonyms) as $t) { $vocab[$t] = true; }

    // What each typed word may match: [text => [weight factor, also counts in weak fields]]
    $terms = [];
    foreach ($words as $w) {
        $vs  = [];
        $add = static function (array &$vs, string $v, float $f, bool $weakOk) use ($norm): void {
            $v = $norm($v);
            if ($v === '') { return; }
            $vs[$v] = [max($f, $vs[$v][0] ?? 0), $weakOk || ($vs[$v][1] ?? false)];
        };
        // 1.0 the word / its plural stem · 0.8 its synonyms & colour family
        foreach (search_word_variants($w) as $v) {
            $own = $v === $w || (str_starts_with($w, $v) && strlen($w) - strlen($v) <= 3);
            $add($vs, $v, $own ? 1.0 : 0.8, $own);
        }
        // 0.9 a known word it begins, still being typed ("purp" → purple, "kanji" → kanjivaram)
        if (strlen($w) >= 3) {
            foreach ($synonyms as $k => $_) {
                if ($k !== $w && str_starts_with((string)$k, $w)) {
                    foreach (search_word_variants((string)$k) as $v) { $add($vs, $v, $v === $k ? 0.9 : 0.75, false); }
                }
            }
        }
        // 0.9 words typed without a space ("partywear" → party + wear, "redsaree" → red)
        if (strlen($w) >= 6 && !isset($vocab[$w])) {
            for ($i = 3, $n = strlen($w); $i <= $n - 3; $i++) {
                $a = substr($w, 0, $i); $b = substr($w, $i);
                $okA = isset($vocab[$a]) || in_array($a, $stop, true);
                $okB = isset($vocab[$b]) || in_array($b, $stop, true);
                if ($okA && $okB) {
                    foreach ([$a, $b] as $part) {
                        if (in_array($part, $stop, true)) { continue; }
                        foreach (search_word_variants($part) as $v) { $add($vs, $v, $v === $part ? 0.9 : 0.7, $v === $part); }
                    }
                }
            }
        }
        // 0.65 a corrected spelling ("pnik" → pink, "banrasi" → banarasi, "purpel" → purple)
        $fixed = [];
        if (strlen($w) >= 4 && !isset($vocab[$w]) && !preg_match('/[^a-z0-9]/', $w)) {   // English letters only: Hindi ones are several bytes each
            $maxD = strlen($w) >= 7 ? 2 : 1;
            foreach (array_keys($vocab) as $t) {
                $t = (string)$t;
                if ((abs(strlen($t) - strlen($w)) <= $maxD && search_typo_distance($w, $t) <= $maxD)
                    || (strlen($w) >= 5 && strlen($t) > strlen($w) && search_typo_distance($w, substr($t, 0, strlen($w))) <= 1)) {
                    $fixed[] = $t;
                }
            }
            foreach ($fixed as $t) {
                foreach (search_word_variants($t) as $v) { $add($vs, $v, $v === $t ? 0.65 : 0.55, $v === $t); }
            }
        }
        // 0.5 similar shades of the same colour ("lilac" → other purples, "maroon" → reds)
        foreach (array_merge([$w], $fixed) as $base) {
            if ($fam = search_word_family($base)) {
                foreach (search_word_variants($fam) as $v) { $add($vs, $v, 0.5, false); }
            }
        }
        $terms[] = $vs;
    }

    $ranked = []; $pos = 0;
    foreach ($docs as $id => $doc) {
        $hits = 0; $score = 0.0;
        foreach ($terms as $vs) {
            $best = 0.0;
            foreach ($weights as $f => $wt) {
                if ($wt <= $best || $doc[$f] === '  ') { continue; }
                foreach ($vs as $v => [$tier, $weakOk]) {
                    if (isset($weak[$f]) && !$weakOk) { continue; }
                    $s = $wt * $tier;
                    if ($s <= $best) { continue; }
                    $v = (string)$v;
                    if (strpos($doc[$f], ' ' . $v) !== false) { $best = $s; }                                            // starts a word
                    elseif (strlen($v) >= 4 && strpos($doc[$f], $v) !== false) { $best = max($best, $s * 0.4); }         // inside a word
                }
            }
            if ($best > 0) { $hits++; $score += $best; }
        }
        $pin = isset($pinned[$id]) ? 1 : 0;
        if ($hits > 0 || $pin) { $ranked[] = [$pin, $hits, $score, $pos, $id]; }
        $pos++;
    }
    // Pinned by keyword first, then more of the typed words, the stronger match, featured / newest (the SQL order).
    usort($ranked, fn($a, $b) => [$b[0], $b[1], $b[2], $a[3]] <=> [$a[0], $a[1], $a[2], $b[3]]);
    return array_column($ranked, 4);
}

/** Distinct non-empty values of a product column (for filter dropdowns). */
function product_distinct(string $column): array {
    $allowed = ['fabric', 'color', 'occasion'];
    static $seen = [];
    if (!in_array($column, $allowed, true)) { return []; }
    if (isset($seen[$column])) { return $seen[$column]; }
    $sql = "SELECT DISTINCT $column AS v FROM products
            WHERE $column IS NOT NULL AND $column <> '' AND status IN ('active','out_of_stock')
            ORDER BY $column";
    return $seen[$column] = db()->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Real star rating from approved customer reviews: ['stars' => float, 'count' => int].
 * count = 0 means "no reviews yet" — callers should then show no stars at all.
 * Uses the avg_rating / review_count columns from product_select_base() when present.
 */
function product_rating($p): array {
    if (is_array($p) && array_key_exists('review_count', $p)) {
        return ['stars' => round((float)($p['avg_rating'] ?? 0), 1), 'count' => (int)$p['review_count']];
    }
    $id   = (int)(is_array($p) ? ($p['id'] ?? 0) : $p);
    $stmt = db()->prepare("SELECT ROUND(AVG(rating), 1), COUNT(*) FROM product_reviews WHERE product_id = ? AND status = 'approved'");
    $stmt->execute([$id]);
    [$avg, $count] = $stmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
    return ['stars' => round((float)$avg, 1), 'count' => (int)$count];
}

/** Star glyphs for a rating (full / half / empty), as inline SVG. */
function stars_html(float $rating, string $class = 'stars'): string {
    $out = '<span class="' . e($class) . '" aria-label="' . number_format($rating, 1) . ' out of 5">';
    $whole = (int)round($rating);
    for ($i = 1; $i <= 5; $i++) {
        $out .= '<svg viewBox="0 0 24 24" class="st ' . ($i <= $whole ? 'st-full' : 'st-empty') . '" aria-hidden="true">'
              . '<path d="M12 17.27 18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';
    }
    return $out . '</span>';
}

/** True when a product was created within the last $days days (for the "New" badge). */
function product_is_new($p, int $days = 30): bool {
    $created = is_array($p) ? ($p['created_at'] ?? '') : '';
    if ($created === '' || $created === null) { return false; }
    $ts = strtotime((string)$created);
    return $ts !== false && $ts >= time() - $days * 86400;
}

/* ---------------------------------------------------------------------------
 * Cart calculation (server-authoritative — never trust client totals)
 * ------------------------------------------------------------------------- */

/**
 * @param array $pairs  [product_id => quantity]
 * @return array { items[], subtotal, discount, payable, shipping, total, count, free_above }
 *   subtotal = Σ MRP·qty, discount = Σ (MRP−price)·qty, payable = Σ price·qty.
 *   Quantities are capped at available stock; out-of-stock lines contribute 0.
 */
function compute_cart(array $pairs): array {
    $ids      = array_keys($pairs);
    $products = products_by_ids($ids);

    $items = [];
    $mrpTotal = 0.0; $sellTotal = 0.0; $count = 0;

    foreach ($products as $p) {
        $pid   = (int)$p['id'];
        $qty   = max(1, (int)($pairs[$pid] ?? 1));
        $stock = (int)$p['stock_quantity'];
        $hidden = !in_array($p['status'], ['active', 'out_of_stock'], true);   // draft / hidden sarees can't be bought
        $out   = $hidden || ($p['status'] === 'out_of_stock') || $stock <= 0;

        $warn = null; $eff = $qty;
        if ($hidden)           { $eff = 0; $warn = 'No longer available'; }
        elseif ($out)          { $eff = 0; $warn = 'Out of stock'; }
        elseif ($qty > $stock) { $eff = $stock; $warn = 'Only ' . $stock . ' in stock'; }

        $mrpTotal  += (float)$p['mrp'] * $eff;
        $sellTotal += (float)$p['selling_price'] * $eff;
        $count     += $eff;

        $items[] = [
            'id'            => $pid,
            'name'          => $p['name'],
            'slug'          => $p['slug'],
            'sku'           => $p['sku'],
            'color'         => $p['color'] ?? '',
            'fabric'        => $p['fabric'] ?? '',
            'image'         => image_url($p['primary_image'] ?? '', $p['name'], $pid),
            'image_path'    => image_rel_path($p['primary_image'] ?? ''),   // what orders store (site-relative)
            'mrp'           => (float)$p['mrp'],
            'selling_price' => (float)$p['selling_price'],
            'qty'           => $qty,
            'eff_qty'       => $eff,
            'stock'         => $stock,
            'out'           => $out,
            'warn'          => $warn,
            'line_total'    => (float)$p['selling_price'] * $eff,
        ];
    }

    $freeAbove  = (int)get_setting('free_shipping_above', 1499);
    $shipCharge = (int)get_setting('shipping_charge', 79);

    $subtotal = $mrpTotal;
    $discount = $mrpTotal - $sellTotal;
    $payable  = $sellTotal;
    $shipping = ($payable <= 0 || $payable >= $freeAbove) ? 0 : $shipCharge;
    $total    = $payable + $shipping;

    return [
        'items' => $items, 'subtotal' => $subtotal, 'discount' => $discount,
        'payable' => $payable, 'shipping' => $shipping, 'total' => $total,
        'count' => $count, 'free_above' => $freeAbove,
    ];
}

/** Current user's cart as [product_id => qty] from the DB (logged-in only). */
function db_cart_pairs(): array {
    if (!is_logged_in()) { return []; }
    $stmt = db()->prepare("SELECT product_id, quantity FROM cart WHERE user_id = ? AND status = 'active'");
    $stmt->execute([$_SESSION['user_id']]);
    $pairs = [];
    foreach ($stmt as $r) { $pairs[(int)$r['product_id']] = (int)$r['quantity']; }
    return $pairs;
}

/** Parse a guest cart JSON string ([{id,qty}]) into [product_id => qty]. */
function parse_guest_cart(?string $json): array {
    $arr = json_decode((string)$json, true);
    if (!is_array($arr)) { return []; }
    $pairs = [];
    foreach ($arr as $it) {
        $id = (int)($it['id'] ?? 0);
        if ($id > 0) { $pairs[$id] = max(1, (int)($it['qty'] ?? 1)); }
    }
    return $pairs;
}

/* ---------------------------------------------------------------------------
 * Orders / checkout helpers
 * ------------------------------------------------------------------------- */

/** Slugify a string and guarantee uniqueness within a table column. */
function slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text !== '' ? $text : 'item';
}

function unique_slug(string $base, string $table, ?int $ignoreId = null): string {
    $base = slugify($base);
    $slug = $base; $n = 1;
    while (true) {
        $sql = "SELECT id FROM {$table} WHERE slug = ?" . ($ignoreId ? " AND id <> " . (int)$ignoreId : '') . " LIMIT 1";
        $stmt = db()->prepare($sql);
        $stmt->execute([$slug]);
        if (!$stmt->fetchColumn()) { return $slug; }
        $slug = $base . '-' . (++$n);
    }
}

/**
 * Handle multiple product image uploads. Moves valid images into
 * /assets/uploads/products and inserts product_images rows.
 * @param array $files  $_FILES['images'] style array
 * @param int   $primaryIndex which uploaded file is the primary image
 */
/**
 * Delete an uploaded product photo — unless a past order still shows it (order history, invoices and the
 * admin order page keep the photo of what was bought). Returns true when the file was removed.
 */
function delete_product_photo(?string $rel): bool {
    $rel = (string)$rel;
    if (strpos($rel, 'assets/uploads/products/') !== 0) { return false; }
    $s = db()->prepare("SELECT 1 FROM order_items WHERE product_image = ? OR product_image LIKE ? LIMIT 1");
    $s->execute([$rel, '%/' . $rel]);
    if ($s->fetchColumn()) { return false; }      // kept for order history
    return delete_upload($rel);
}

/**
 * Uploaded files nothing points to any more (left behind by failed uploads or old tests).
 * Returns [list of relative paths, total bytes].
 */
function unused_uploads(): array {
    $used = [];
    $q = "SELECT image_url FROM product_images UNION SELECT product_image FROM order_items WHERE product_image IS NOT NULL
          UNION SELECT image_url FROM categories WHERE image_url IS NOT NULL UNION SELECT image_url FROM banners WHERE image_url IS NOT NULL";
    foreach (db()->query($q)->fetchAll(PDO::FETCH_COLUMN) as $u) { $used[image_rel_path((string)$u)] = true; }
    $files = []; $bytes = 0;
    foreach (['products', 'categories', 'banners'] as $dir) {
        foreach (glob(ROOT_PATH . '/assets/uploads/' . $dir . '/*') ?: [] as $f) {
            if (!is_file($f) || str_starts_with(basename($f), '.')) { continue; }
            $rel = 'assets/uploads/' . $dir . '/' . basename($f);
            if (upload_is_derived(basename($f))) {                  // the small copy / share picture belongs to its photo
                $stem = preg_replace('/-(sm\.webp|share\.jpg)$/i', '', $rel);
                foreach (['webp', 'jpg', 'jpeg', 'png'] as $x) { if (isset($used["$stem.$x"])) { continue 2; } }
            }
            if (!isset($used[$rel]) && filemtime($f) < time() - 3600) { $files[] = $rel; $bytes += filesize($f); }   // skip uploads still in progress
        }
    }
    return [$files, $bytes];
}

/** Total size of a folder in bytes. */
function folder_bytes(string $dir): int {
    $t = 0;
    if (!is_dir($dir)) { return 0; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) { $t += $f->getSize(); }
    return $t;
}

/**
 * Photo compression presets (Admin → Settings → Website → Photo compression).
 * The admin's browser compresses with the same numbers before uploading (assets/js/admin.js),
 * and the server compresses again if a photo still arrives big (old browser, JS off).
 */
function image_presets(): array {
    return [
        'tiny'     => ['max' => 1200, 'q' => 60, 'label' => 'Maximum saving',          'hint' => 'about 50–120 KB a photo — smallest files, slightly softer when zoomed'],
        'small'    => ['max' => 1400, 'q' => 70, 'label' => 'Small (recommended)',     'hint' => 'about 80–200 KB a photo — sharp on phones and laptops'],
        'balanced' => ['max' => 1800, 'q' => 80, 'label' => 'Balanced',                'hint' => 'about 150–350 KB a photo — crisper zoom'],
        'high'     => ['max' => 2400, 'q' => 88, 'label' => 'High quality',            'hint' => 'about 300–700 KB a photo — biggest files'],
    ];
}
/** Longest side for photos that are always shown small / full-width, whatever the preset. */
const PHOTO_MAX_CATEGORY = 700;    // ~150 px circles on the homepage and menu
const PHOTO_MAX_BANNER   = 1920;   // full-width hero slides

function image_preset(): array {
    $p = image_presets();
    $k = (string)get_setting('image_compression', 'small');
    if (!isset($p[$k])) { $k = 'small'; }
    return ['max' => $p[$k]['max'], 'q' => $p[$k]['q'], 'key' => $k];
}

/**
 * Compress an uploaded photo: turn it upright, shrink it to the preset size, save it as WebP
 * (much smaller than JPG/PNG) and drop hidden camera data (EXIF, including GPS location).
 * $max overrides the preset's longest side (e.g. small category circles). Needs PHP's GD extension;
 * without it the file is kept as is. Returns the final file path (the extension may change to .webp).
 */
/** Is there (or can we make) enough memory to open a photo of $pixels pixels with GD? */
function image_memory_ok(int $pixels): bool {
    $toBytes = function (string $v): int {
        $v = trim($v); if ($v === '' || $v === '-1') { return -1; }
        $n = (int)$v; $u = strtolower(substr($v, -1));
        return $u === 'g' ? $n << 30 : ($u === 'm' ? $n << 20 : ($u === 'k' ? $n << 10 : $n));
    };
    $need = (int)($pixels * 5.2) + 24 * 1048576 + memory_get_usage();   // the photo + the smaller copy + headroom
    if ($need > 1024 * 1048576) { return false; }                        // > ~190 megapixels: not worth the risk
    $limit = $toBytes((string)ini_get('memory_limit'));
    if ($limit === -1 || $limit >= $need) { return true; }
    @ini_set('memory_limit', (string)max($need, 256 * 1048576));          // most hosts allow raising it
    $limit = $toBytes((string)ini_get('memory_limit'));
    return $limit === -1 || $limit >= $need;
}

function optimize_uploaded_image(string $file, string $mime, int $max = 0): string {
    if (!function_exists('imagecreatetruecolor') || !is_file($file)) { return $file; }
    $preset = image_preset();
    $max = $max > 0 ? $max : $preset['max'];
    try {
        $info = @getimagesize($file);
        if (!$info) { return $file; }
        [$w, $h] = $info;
        // Already a small, compact WebP (the admin's browser compressed it) — don't re-encode and lose detail.
        if ($mime === 'image/webp' && max($w, $h) <= $max && filesize($file) <= 450 * 1024) { return $file; }

        // Opening a photo takes ~5 bytes per pixel (a 48-megapixel phone photo ≈ 240 MB). Running out of
        // memory is a fatal error that can't be caught, so make room first — or keep the file as it is.
        if (!image_memory_ok($w * $h)) { return $file; }

        $src = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($file) : false,
            'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($file) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
            default      => false,
        };
        if (!$src) { return $file; }
        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $src = null;   // free the big original straight away
        // Phone photos are often stored sideways with an "orientation" flag — turn them upright
        // (after shrinking, so the rotation is cheap).
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $o = (int)(@exif_read_data($file)['Orientation'] ?? 1);
            $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($deg) { $r = imagerotate($dst, $deg, 0); if ($r) { $dst = $r; } }
        }

        $canWebp = function_exists('imagewebp');
        $out = $canWebp ? preg_replace('/\.(jpe?g|png|webp)$/i', '', $file) . '.webp' : $file;
        $tmp = $out . '.tmp';
        $ok = $canWebp ? imagewebp($dst, $tmp, (int)$preset['q'])
                       : ($mime === 'image/png' ? imagepng($dst, $tmp, 9) : imagejpeg($dst, $tmp, (int)$preset['q'] + 8));
        if (!$ok || !is_file($tmp)) { @unlink($tmp); return $file; }
        // Keep whichever is smaller (a tiny original can beat a re-encode)
        if (filesize($tmp) >= filesize($file) && $scale >= 1) { @unlink($tmp); return $file; }
        rename($tmp, $out);
        if ($out !== $file) { @unlink($file); }
        return $out;
    } catch (Throwable $e) {
        return $file;   // keep the original if anything goes wrong
    }
}

/**
 * Re-compress photos that were uploaded before compression existed (or at a higher preset).
 * Converts them to WebP and updates every place that points to them. Returns [files, bytes saved].
 */
function recompress_existing_uploads(int $limit = 150): array {
    if (!function_exists('imagewebp')) { return [0, 0]; }
    @set_time_limit(300);
    $done = 0; $saved = 0;
    $maxFor = ['products' => 0, 'categories' => PHOTO_MAX_CATEGORY, 'banners' => PHOTO_MAX_BANNER];
    foreach ($maxFor as $dir => $max) {
        foreach (glob(ROOT_PATH . '/assets/uploads/' . $dir . '/*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [] as $abs) {
            if ($done >= $limit) { break 2; }
            $mime = function_exists('mime_content_type') ? (string)mime_content_type($abs) : '';
            if (!in_array($mime, ['image/jpeg', 'image/png'], true)) { continue; }
            if (is_file(preg_replace('/\.[^.]+$/', '', $abs) . '.webp')) { continue; }   // a WebP of the same name exists — don't overwrite it
            $before = filesize($abs);
            $oldRel = 'assets/uploads/' . $dir . '/' . basename($abs);
            $newAbs = optimize_uploaded_image($abs, $mime, $max);
            if ($newAbs === $abs) { continue; }
            $newRel = 'assets/uploads/' . $dir . '/' . basename($newAbs);
            foreach (['product_images' => 'image_url', 'order_items' => 'product_image', 'categories' => 'image_url', 'banners' => 'image_url'] as $t => $col) {
                db()->prepare("UPDATE $t SET $col = ? WHERE $col = ? OR $col LIKE ?")->execute([$newRel, $oldRel, '%/' . $oldRel]);
            }
            delete_upload($oldRel);                                  // the JPG / PNG is gone: drop its smaller pictures and spare copy too
            $saved += max(0, $before - (int)filesize($newAbs));
            $done++;
        }
    }
    return [$done, $saved];
}

/**
 * Save uploaded product photos. $primaryIndex = which new file becomes the main photo
 * (-1 = keep the current main photo). Files that are too big / not images are skipped and
 * listed in $skipped so the admin can be told.
 */
function save_product_images(int $productId, array $files, int $primaryIndex = 0, int $startOrder = 0, ?array &$skipped = null): int {
    $skipped = [];
    if (empty($files['name']) || !is_array($files['name'])) { return 0; }
    $dir = ROOT_PATH . '/assets/uploads/products';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $saved = 0;
    $count = count($files['name']);
    $ins = db()->prepare("INSERT INTO product_images (product_id, image_url, alt_text, is_primary, sort_order) VALUES (?, ?, ?, ?, ?)");
    if ($primaryIndex >= 0) {
        // a new main photo was chosen — the old one steps down
        $hasValid = false;
        for ($i = 0; $i < $count; $i++) { if (($files['error'][$i] ?? 1) === UPLOAD_ERR_OK) { $hasValid = true; break; } }
        if ($hasValid) { db()->prepare("UPDATE product_images SET is_primary = 0 WHERE product_id = ?")->execute([$productId]); }
    }

    for ($i = 0; $i < $count; $i++) {
        $err   = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        $label = (string)($files['name'][$i] ?? 'file');
        if ($err === UPLOAD_ERR_NO_FILE) { continue; }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || ($files['size'][$i] ?? 0) > 20 * 1024 * 1024) { $skipped[] = "$label (over 20 MB)"; continue; }
        if ($err !== UPLOAD_ERR_OK) { $skipped[] = "$label (upload failed)"; continue; }
        $tmp  = $files['tmp_name'][$i];
        $gi   = @getimagesize($tmp);   // never trust the browser's own label for the file type
        $mime = function_exists('mime_content_type') ? (string)mime_content_type($tmp) : (string)($gi['mime'] ?? '');
        if (!$gi) { $mime = ''; }
        if (!isset($allowed[$mime])) { $skipped[] = "$label (not a JPG, PNG, WEBP or GIF)"; continue; }
        $ext  = $allowed[$mime];
        $name = 'p' . $productId . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        if (@move_uploaded_file($tmp, $dir . '/' . $name)) {
            // compress: web size, WebP, no GPS / camera data (the file name may change to .webp)
            $name = basename(optimize_uploaded_image($dir . '/' . $name, $mime));
            make_small_photo($dir . '/' . $name);   // phone-size copy for srcset
            $rel = 'assets/uploads/products/' . $name;
            $ins->execute([$productId, $rel, null, $i === $primaryIndex ? 1 : 0, $startOrder + $i]);
            $saved++;
        } else {
            $skipped[] = "$label (could not be saved)";
        }
    }
    // Ensure at least one primary exists
    $hasPrimary = (int)db()->query("SELECT COUNT(*) FROM product_images WHERE product_id = {$productId} AND is_primary = 1")->fetchColumn();
    if (!$hasPrimary) {
        db()->query("UPDATE product_images SET is_primary = 1 WHERE product_id = {$productId} ORDER BY sort_order LIMIT 1");
    }
    return $saved;
}

/** Generate a unique, human-friendly order number, e.g. AR250616-7K3QF. */
function generate_order_number(): string {
    for ($i = 0; $i < 6; $i++) {
        $candidate = 'AR' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = db()->prepare("SELECT 1 FROM orders WHERE order_number = ? LIMIT 1");
        $stmt->execute([$candidate]);
        if (!$stmt->fetchColumn()) { return $candidate; }
    }
    return 'AR' . date('ymdHis');
}

/**
 * Find an existing user by phone (or email), else create a lightweight guest
 * account. Returns the user id. Updates name/email when better data arrives.
 */
function find_or_create_user(string $name, string $phone, string $email = ''): int {
    if (is_logged_in()) { return (int)$_SESSION['user_id']; }

    $phone = preg_replace('/\D/', '', $phone);
    $email = strtolower(trim($email));

    $stmt = db()->prepare("SELECT id, email, password_hash FROM users WHERE phone = ? LIMIT 1");
    $stmt->execute([$phone]);
    $row = $stmt->fetch();

    if (!$row && $email !== '') {
        $stmt = db()->prepare("SELECT id, email, password_hash FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $row = $stmt->fetch();
    }

    if ($row) {
        // A registered (password) account is never written to by a guest checkout — the owner must log in.
        if (!empty($row['password_hash'])) {
            throw new AccountExistsException('This phone number or email belongs to an AngResham account. Please log in to place your order.');
        }
        // Earlier guest record: anyone can type someone else's phone number at checkout, so we never
        // rewrite that record. Changing its name would show up in the real person's account, and adding
        // an email would let a stranger "claim" those orders by signing up with it. The name and
        // address for this order live on the address/order rows; only an empty name is filled in.
        db()->prepare("UPDATE users SET full_name = ? WHERE id = ? AND (full_name IS NULL OR full_name = '')")
            ->execute([$name, $row['id']]);
        return (int)$row['id'];
    }

    $ins = db()->prepare("INSERT INTO users (full_name, phone, email, status) VALUES (?, ?, ?, 'active')");
    $ins->execute([$name, $phone, $email !== '' ? $email : null]);
    return (int)db()->lastInsertId();
}

/** Reduce product stock for every line in an order (idempotent guard via flag). */
function reduce_stock_for_order(int $orderId): void {
    $stmt = db()->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL");
    $stmt->execute([$orderId]);
    $upd = db()->prepare(
        "UPDATE products
            SET status = IF(stock_quantity - ? <= 0 AND status = 'active', 'out_of_stock', status),   -- before stock changes: MySQL applies SET left to right
                stock_quantity = GREATEST(stock_quantity - ?, 0)
          WHERE id = ?"
    );
    foreach ($stmt as $row) {
        $upd->execute([(int)$row['quantity'], (int)$row['quantity'], (int)$row['product_id']]);
    }
}

/**
 * Build the tracking timeline steps for an order + shipment status.
 * Returns [['label'=>..., 'done'=>bool, 'current'=>bool], ...].
 */
function order_timeline(string $orderStatus, string $shipmentStatus = 'pending', string $paymentStatus = 'unpaid'): array {
    $rank = ['pending'=>0,'pickup_scheduled'=>1,'picked_up'=>2,'in_transit'=>3,'out_for_delivery'=>4,'delivered'=>5];
    $sr   = $rank[$shipmentStatus] ?? 0;
    $confirmed = in_array($orderStatus, ['confirmed','processing','shipped','delivered'], true) || $paymentStatus === 'paid';
    $delivered = $orderStatus === 'delivered' || $sr >= 5;

    $steps = [
        ['label' => 'Order Placed',     'done' => true],
        ['label' => 'Order Confirmed',  'done' => $confirmed],
        ['label' => 'Packed',           'done' => in_array($orderStatus, ['processing','shipped','delivered'], true) || $sr >= 1],
        ['label' => 'Pickup Scheduled', 'done' => $sr >= 1],
        ['label' => 'Shipped',          'done' => $sr >= 2 || in_array($orderStatus, ['shipped','delivered'], true)],
        ['label' => 'In Transit',       'done' => $sr >= 3],
        ['label' => 'Out for Delivery', 'done' => $sr >= 4],
        ['label' => 'Delivered',        'done' => $delivered],
    ];

    $lastDone = -1;
    foreach ($steps as $i => $s) { if ($s['done']) { $lastDone = $i; } }
    foreach ($steps as $i => &$s) { $s['current'] = ($i === $lastDone); }
    unset($s);
    return $steps;
}

/** Human label + css class for an order status. */
/** Days after delivery during which a customer may request a return (Settings → "return_days", default 7). */
function return_window_days(): int {
    return max(0, (int)get_setting('return_days', 7));
}

function return_reasons(): array {
    return ['Damaged or defective', 'Wrong item received', 'Not as described / pictured', 'Colour looks different', 'Quality not as expected', 'Other'];
}

function return_status_label(string $status): array {
    $map = [
        'requested'  => ['Return requested', 'warn'], 'approved' => ['Return approved', 'info'],
        'processing' => ['Refund processing', 'info'], 'refunded' => ['Refunded', 'ok'],
        'rejected'   => ['Return declined', 'bad'],   'cancelled' => ['Cancelled', 'muted'],
    ];
    return $map[$status] ?? [ucfirst($status), 'info'];
}

function order_status_label(string $status): array {
    $map = [
        'pending' => ['Pending', 'warn'], 'confirmed' => ['Confirmed', 'ok'],
        'processing' => ['Processing', 'info'], 'shipped' => ['Shipped', 'info'],
        'delivered' => ['Delivered', 'ok'], 'cancelled' => ['Cancelled', 'bad'],
        'return_requested' => ['Return Requested', 'warn'], 'returned' => ['Returned', 'bad'],
        'refund_requested' => ['Refund Requested', 'warn'], 'refunded' => ['Refunded', 'bad'],
    ];
    return $map[$status] ?? [ucfirst($status), 'info'];
}

/* ---------------------------------------------------------------------------
 * CSRF
 * ------------------------------------------------------------------------- */

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

/** CSRF check for AJAX endpoints: the form field or the X-CSRF-Token header the storefront adds to every POST. */
function verify_csrf_request(): bool {
    return verify_csrf($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
}

function verify_csrf(?string $token): bool {
    return !empty($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

/* ---------------------------------------------------------------------------
 * Decorative SVG (LUX layer)
 * ------------------------------------------------------------------------- */

/** Mandala ornament (16 petals + rings). Purely decorative, colour via currentColor. */
function lx_mandala(string $class): string {
    $petals = '';
    for ($k = 0; $k < 16; $k++) {
        $petals .= '<path transform="rotate(' . ($k * 22.5) . ' 100 100)" d="M100 22c7 14 7 28 0 42-7-14-7-28 0-42Z"/>';
    }
    $dots = '';
    for ($k = 0; $k < 32; $k++) {
        $dots .= '<circle transform="rotate(' . ($k * 11.25) . ' 100 100)" cx="100" cy="8" r="1.4"/>';
    }
    return '<svg class="' . e($class) . '" viewBox="0 0 200 200" fill="none" stroke="currentColor" stroke-width=".6" aria-hidden="true">'
         . '<circle cx="100" cy="100" r="96"/><circle cx="100" cy="100" r="88" stroke-dasharray="2 4"/>'
         . '<circle cx="100" cy="100" r="66"/><circle cx="100" cy="100" r="34"/><circle cx="100" cy="100" r="18" stroke-dasharray="1 3"/>'
         . '<g>' . $petals . '</g><g fill="currentColor" stroke="none">' . $dots . '</g></svg>';
}

/** Lotus mark (brand ornament). */
function lx_lotus(string $class = '', bool $outline = false): string {
    $paint = $outline ? 'fill="none" stroke="currentColor" stroke-width=".8" stroke-linejoin="round"' : 'fill="currentColor"';
    return '<svg class="' . e($class) . '" viewBox="0 0 48 30" ' . $paint . ' aria-hidden="true">'
         . '<path d="M24 2c2.2 6.5 2.2 11 0 17-2.2-6-2.2-10.5 0-17Z"/>'
         . '<path d="M24 19c-4.2-3-6.4-7.2-6.4-12.6 4.2 2 6.6 6.4 6.4 12.6Zm0 0c4.2-3 6.4-7.2 6.4-12.6-4.2 2-6.6 6.4-6.4 12.6Z"/>'
         . '<path d="M24.2 20.5C18 19.4 13.8 16 10.6 10.6c6.4-1 11.6 2.4 13.6 9.9Zm-.4 0C30 19.4 34.2 16 37.4 10.6c-6.4-1-11.6 2.4-13.6 9.9Z"/></svg>';
}

/* ---------------------------------------------------------------------------
 * Integration readiness
 * ------------------------------------------------------------------------- */

/** True only when real Razorpay keys are configured (not the shipped placeholders). */
function razorpay_ready(): bool {
    static $ready = null;
    if ($ready === null) {
        $cfg    = require ROOT_PATH . '/config/razorpay-config.php';
        $key    = trim((string)($cfg['key_id'] ?? ''));
        $secret = trim((string)($cfg['key_secret'] ?? ''));
        $ready  = $key !== '' && $secret !== ''
               && stripos($key, 'XXXX') === false
               && stripos($secret, 'YOUR_') !== 0;
    }
    return $ready;
}

/** Online payment offered at checkout: real keys AND switched on in Admin → Settings → Payment. */
function online_payment_enabled(): bool {
    return razorpay_ready() && get_setting('razorpay_enabled', 'true') !== 'false';
}

/**
 * Cash on Delivery is NOT offered — the store takes prepaid orders only (owner's decision).
 * Every page that mentions COD checks this, so checkout, header, homepage and FAQ all follow it.
 * Older COD orders are still handled normally in the admin.
 */
function cod_enabled(): bool {
    return false;
}

/**
 * Turn an admin-entered link (banner "redirect URL") into a safe href:
 * full https/http links and #anchors pass through; site paths like "products/?category=x"
 * or "/products/" are resolved against BASE_URL so they work from every page.
 */
function link_href(?string $link, string $fallback = 'products/'): string {
    $link = trim((string)$link);
    if ($link === '') { return url($fallback); }
    if (preg_match('#^https?://#i', $link) || $link[0] === '#') { return $link; }
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $link)) { return url($fallback); } // javascript:, data: …
    $base = rtrim(BASE_URL, '/');
    if ($base !== '' && strpos($link, $base . '/') === 0) { return $link; }       // already a full site path
    return url(ltrim($link, '/'));
}

/**
 * Does this order currently hold stock? COD orders reserve stock when placed; online
 * orders only once payment succeeds. Used so cancelling/refunding never adds back
 * stock that was never taken.
 */
function order_holds_stock(int $orderId): bool {
    $s = db()->prepare(
        "SELECT o.payment_status, (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS gw
           FROM orders o WHERE o.id = ?"
    );
    $s->execute([$orderId]);
    $r = $s->fetch();
    if (!$r) { return false; }
    return $r['gw'] === 'cod' || in_array($r['payment_status'], ['paid', 'refunded', 'partial_refund'], true);
}

/** Money for this order has arrived online (some of it may have been given back since). */
function order_paid(array $order): bool {
    return in_array($order['payment_status'] ?? '', ['paid', 'partial_refund'], true);
}

/** What is still owed back if this paid order is called off now. */
function order_refund_due(array $order): float {
    $p = order_main_payment((int)$order['id']);
    return $p && $p['status'] === 'captured' ? payment_refundable($p) : (float)$order['total_amount'];
}

/** Put an order's items back into stock (and email anyone waiting for them). */
function restock_order(int $orderId): void {
    $its = db()->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL");
    $its->execute([$orderId]);
    $up = db()->prepare("UPDATE products SET stock_quantity = stock_quantity + ?, status = IF(status = 'out_of_stock', 'active', status) WHERE id = ?");
    foreach ($its->fetchAll() as $r) {
        $up->execute([(int)$r['quantity'], (int)$r['product_id']]);
        send_stock_alerts((int)$r['product_id']);
    }
}

/** Keep a product's status in step with its stock: 0 ⇒ out_of_stock, back above 0 ⇒ active again. */
function stock_status_for(int $stock, string $status): string {
    if ($stock <= 0 && $status === 'active') { return 'out_of_stock'; }
    if ($stock > 0 && $status === 'out_of_stock') { return 'active'; }
    return $status;
}

/** True when a real WhatsApp number has been set in Settings (not the 9999999999 placeholder). */
function whatsapp_configured(): bool {
    $n = whatsapp_number();
    $local = substr($n, -10);
    return strlen($local) === 10 && !preg_match('/^(\d)\1{9}$/', $local);
}

/* ---------------------------------------------------------------------------
 * Order ownership (who may see an order's details)
 * ------------------------------------------------------------------------- */

/** Remember an order placed in this browser session so its confirmation page can show details. */
function remember_order(string $orderNumber): void {
    $list = $_SESSION['my_orders'] ?? [];
    if (!in_array($orderNumber, $list, true)) { $list[] = $orderNumber; }
    $_SESSION['my_orders'] = array_slice($list, -20);
}

/** The logged-in owner, or the browser session that placed the order, may view it. */
function can_view_order(array $order): bool {
    if (is_logged_in() && (int)$order['user_id'] === (int)$_SESSION['user_id']) { return true; }
    return in_array((string)$order['order_number'], $_SESSION['my_orders'] ?? [], true);
}

/** 98•••••210 style masking for showing a phone number back to a visitor. */
function mask_phone(?string $phone): string {
    $d = preg_replace('/\D/', '', (string)$phone);
    if (strlen($d) < 6) { return $d; }
    return substr($d, 0, 2) . str_repeat('•', strlen($d) - 5) . substr($d, -3);
}

/* ---------------------------------------------------------------------------
 * Coupons
 * ------------------------------------------------------------------------- */

/** Everything that identifies the customer of an order: account, phone and email. */
function order_customer_keys(int $orderId): array {
    $s = db()->prepare("SELECT o.user_id, a.phone, u.phone AS uphone, u.email FROM orders o JOIN users u ON u.id = o.user_id LEFT JOIN addresses a ON a.id = o.address_id WHERE o.id = ?");
    $s->execute([$orderId]);
    $r = $s->fetch() ?: [];
    return ['user_id' => (int)($r['user_id'] ?? 0), 'phone' => (string)(($r['phone'] ?? '') ?: ($r['uphone'] ?? '')), 'email' => (string)($r['email'] ?? '')];
}

/**
 * Why this customer can't use this code (uses per customer, first order only, or the last use is being paid for
 * by someone else right now) — null when they can. Past orders count by account, phone or email, so a guest
 * checkout doesn't reset the limit. Orders that were cancelled don't count.
 */
function coupon_customer_problem(array $c, array $who, int $exceptOrder = 0): ?string {
    $uid = (int)($who['user_id'] ?? 0);
    $ph  = substr(preg_replace('/\D/', '', (string)($who['phone'] ?? '')), -10);
    $em  = strtolower(trim((string)($who['email'] ?? '')));
    $limit = (int)($c['per_user_limit'] ?? 0);
    $first = !empty($c['first_order_only']);
    if (($limit > 0 || $first) && ($uid || $ph !== '' || $em !== '')) {
        $s = db()->prepare(
            "SELECT COUNT(DISTINCT o.id) AS total, COUNT(DISTINCT IF(o.coupon_id = ?, o.id, NULL)) AS with_code
               FROM orders o JOIN users u ON u.id = o.user_id LEFT JOIN addresses a ON a.id = o.address_id
              WHERE o.id <> ? AND (o.user_id = ? OR (? <> '' AND (a.phone = ? OR u.phone = ?)) OR (? <> '' AND u.email = ?))
                AND o.order_status <> 'cancelled' AND NOT (o.order_status = 'refunded' AND o.delivered_at IS NULL)
                AND (o.payment_status IN ('paid', 'partial_refund', 'refunded') OR o.order_status <> 'pending')"
        );
        $s->execute([(int)$c['id'], $exceptOrder, $uid, $ph, $ph, $ph, $em, $em]);
        $n = $s->fetch();
        if ($first && (int)$n['total'] > 0) { return $c['code'] . ' is only for a first order.'; }
        if ($limit > 0 && (int)$n['with_code'] >= $limit) {
            return $limit === 1 ? 'You have already used ' . $c['code'] . '.' : 'You have already used ' . $c['code'] . ' ' . $limit . ' times.';
        }
    }
    if ($c['usage_limit'] !== null) {
        $s = db()->prepare(
            "SELECT COUNT(*) FROM orders o WHERE o.coupon_id = ? AND o.id <> ? AND o.user_id <> ? AND o.order_status = 'pending' AND o.payment_status = 'unpaid'
                AND EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.status = 'pending' AND p.razorpay_order_id IS NOT NULL AND p.updated_at > NOW() - INTERVAL 10 MINUTE)"
        );
        $s->execute([(int)$c['id'], $exceptOrder, $uid]);
        if ((int)$c['used_count'] + (int)$s->fetchColumn() >= (int)$c['usage_limit']) { return $c['code'] . ' has been fully redeemed.'; }
    }
    return null;
}

/**
 * Validate a coupon code against an order value (selling-price total, before shipping).
 * @return array { ok: bool, message: string, coupon: ?array, discount: float }
 */
function coupon_evaluate(string $code, float $payable): array {
    $code = strtoupper(trim($code));
    $fail = fn(string $m) => ['ok' => false, 'message' => $m, 'coupon' => null, 'discount' => 0.0];
    if ($code === '') { return $fail('Enter a promo code first.'); }

    $stmt = db()->prepare("SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1");
    $stmt->execute([$code]);
    $c = $stmt->fetch();
    if (!$c || $c['status'] !== 'active') { return $fail('This promo code is not valid.'); }

    $now = time();
    if (!empty($c['starts_at']) && strtotime($c['starts_at']) > $now) { return $fail('This offer has not started yet.'); }
    if (!empty($c['ends_at']) && strtotime($c['ends_at']) < $now)     { return $fail('This offer has expired.'); }
    if ($c['usage_limit'] !== null && (int)$c['used_count'] >= (int)$c['usage_limit']) {
        return $fail('This offer has been fully redeemed.');
    }
    $min = (float)$c['min_order_amount'];
    if ($payable < $min) {
        return $fail('Add ' . money($min - $payable) . ' more to use ' . $c['code'] . ' (minimum order ' . money($min) . ').');
    }
    $me = current_user();
    if ($why = coupon_customer_problem($c, $me ? ['user_id' => $me['id'], 'phone' => $me['phone'], 'email' => $me['email']] : [])) { return $fail($why); }

    $discount = $c['discount_type'] === 'percentage'
        ? $payable * (float)$c['discount_value'] / 100
        : (float)$c['discount_value'];
    if ($c['max_discount_amount'] !== null && (float)$c['max_discount_amount'] > 0) {
        $discount = min($discount, (float)$c['max_discount_amount']);
    }
    $discount = round(min($discount, $payable), 2);

    return ['ok' => true, 'message' => $c['code'] . ' applied — you save ' . money($discount) . '.', 'coupon' => $c, 'discount' => $discount];
}

/** Add the session's applied coupon (if any) to a compute_cart() result. Drops the coupon if it no longer qualifies. */
function cart_with_coupon(array $cart): array {
    $cart['coupon_code'] = ''; $cart['coupon_id'] = null; $cart['coupon_discount'] = 0.0; $cart['coupon_message'] = '';
    $code = $_SESSION['coupon_code'] ?? '';
    if ($code === '') { return $cart; }

    $res = coupon_evaluate($code, (float)$cart['payable']);
    if (!$res['ok']) {
        unset($_SESSION['coupon_code']);
        $cart['coupon_message'] = 'Promo code ' . $code . ' was removed: ' . $res['message'];
        return $cart;
    }
    $cart['coupon_code']     = $res['coupon']['code'];
    $cart['coupon_id']       = (int)$res['coupon']['id'];
    $cart['coupon_discount'] = $res['discount'];
    $cart['total']           = max(0, $cart['total'] - $res['discount']);
    return $cart;
}

/* ---------------------------------------------------------------------------
 * Guest ⇄ account sync
 * ------------------------------------------------------------------------- */

/** Merge a guest's browser cart + wishlist into the account right after login. Quantities are capped at stock. */
function merge_guest_into_account(int $userId, array $cartPairs, array $wishIds): void {
    if ($cartPairs) {
        $stockStmt = db()->prepare("SELECT stock_quantity FROM products WHERE id = ?");
        $upsert = db()->prepare(
            "INSERT INTO cart (user_id, product_id, quantity, status) VALUES (?, ?, ?, 'active')
             ON DUPLICATE KEY UPDATE quantity = LEAST(GREATEST(quantity, ?), ?), status = 'active'"
        );
        foreach ($cartPairs as $pid => $qty) {
            $stockStmt->execute([(int)$pid]);
            $stock = $stockStmt->fetchColumn();
            if ($stock === false) { continue; }
            $cap = max(1, (int)$stock);
            $q   = min(max(1, (int)$qty), $cap);
            $upsert->execute([$userId, (int)$pid, $q, $q, $cap]);
        }
    }
    if ($wishIds) {
        $stmt = db()->prepare("INSERT IGNORE INTO wishlist (user_id, product_id) SELECT ?, id FROM products WHERE id = ?");
        foreach ($wishIds as $pid) { $stmt->execute([$userId, (int)$pid]); }
    }
}

/** The logged-in account's cart + wishlist, mirrored into the browser so badges and hearts match the server. */
function account_mirror(): array {
    if (!is_logged_in()) { return ['cart' => [], 'wish' => []]; }
    $cart = [];
    foreach (db_cart_pairs() as $pid => $qty) { $cart[] = ['id' => (string)$pid, 'qty' => $qty]; }
    $stmt = db()->prepare("SELECT product_id FROM wishlist WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $wish = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    return ['cart' => $cart, 'wish' => $wish];
}
