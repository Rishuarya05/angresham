<?php
/**
 * AngResham — homepage sections the admin can curate (Admin → Marketing → Homepage sections).
 * Each section is either "auto" (the built-in rule, exactly as before) or "manual" (the admin's own
 * picks, in their order). Stored in `settings` as JSON: home_occasion / home_best / home_bridal =
 * {"mode":"auto|manual","ids":[…]}. The picks are kept while "auto" is on, so switching back is one click.
 * Used by home/index.php and admin/homepage/index.php.
 */

const HOME_SECTIONS = [
    'occasion' => ['title' => 'Dressed for the Occasion',          'kind' => 'category', 'max' => 5],
    'best'     => ['title' => 'Best Sellers',                      'kind' => 'product',  'max' => 8],
    'bridal'   => ['title' => 'For moments that become heirlooms', 'kind' => 'product',  'max' => 3],
];

/** ['mode' => 'auto'|'manual', 'ids' => [int, …]] for a section. */
function home_section(string $key): array {
    $v   = json_decode((string)get_setting('home_' . $key, ''), true);
    $v   = is_array($v) ? $v : [];
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($v['ids'] ?? [])))));
    return [
        'mode' => ($v['mode'] ?? '') === 'manual' ? 'manual' : 'auto',
        'ids'  => array_slice($ids, 0, HOME_SECTIONS[$key]['max'] ?? 8),
    ];
}

function save_home_section(string $key, string $mode, array $ids): void {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $ids = array_slice($ids, 0, HOME_SECTIONS[$key]['max'] ?? 8);
    set_setting('home_' . $key, json_encode(['mode' => $mode === 'manual' ? 'manual' : 'auto', 'ids' => $ids]), 'json', 'homepage');
}

/** Hand-picked products that are live on the store, in the admin's order. */
function home_live_picks(array $ids): array {
    return array_values(array_filter(products_by_ids($ids), fn($p) => ($p['status'] ?? '') === 'active'));
}

/* ---- Best Sellers ---- */

/** Automatic: sarees marked Featured (latest change first); with fewer than 4 Featured, the 8 highest-priced. */
function home_best_auto(): array {
    $best = fetch_products("WHERE p.status='active' AND p.is_featured=1 ORDER BY p.updated_at DESC", [], 8);
    if (count($best) < 4) {
        $best = fetch_products("WHERE p.status='active' ORDER BY p.selling_price DESC", [], 8);
    }
    return $best;
}

/** What the homepage shows: the admin's live picks, or the automatic list. */
function home_best_products(): array {
    $s = home_section('best');
    if ($s['mode'] === 'manual' && ($picks = home_live_picks($s['ids']))) {
        return $picks;
    }
    return home_best_auto();
}

/* ---- For moments that become heirlooms (bridal collage, 3 frames) ---- */

/** Automatic: Featured sarees first, then Wedding Sarees, newest first ($skip = product ids already shown). */
function home_bridal_auto(int $limit = 3, array $skip = []): array {
    if ($limit < 1) { return []; }
    $skip = array_values(array_filter(array_map('intval', $skip)));
    $not  = $skip ? ' AND p.id NOT IN (' . implode(',', array_fill(0, count($skip), '?')) . ')' : '';
    try {
        return fetch_products("WHERE p.status='active' AND (c.slug = 'wedding-sarees' OR p.is_featured = 1)$not ORDER BY p.is_featured DESC, p.created_at DESC", $skip, $limit);
    } catch (Throwable $e) {
        return [];
    }
}

/** The admin's live picks first; any empty frames are filled automatically so the collage stays whole. */
function home_bridal_products(): array {
    $s     = home_section('bridal');
    $picks = $s['mode'] === 'manual' ? array_slice(home_live_picks($s['ids']), 0, 3) : [];
    return array_merge($picks, home_bridal_auto(3 - count($picks), array_column($picks, 'id')));
}

/* ---- Dressed for the Occasion (up to 5 tiles; the first is the big one) ---- */

/** The built-in tiles: [title, small line, category slug, colour]. Each shows that category's photo. */
function home_occasion_default(): array {
    return [
        ['Bridal',         'For the bride & her family',        'wedding-sarees',  'maroon'],
        ['Banarasi',       'Festive & wedding favourites',      'banarasi-sarees', 'gold'],
        ['Soirée',         'Cocktail & party evenings',         'party-wear',      'plum'],
        ['Heirloom Silks', 'Pure silks to pass down',           'silk-sarees',     'rose'],
        ['Everyday Grace', 'Breathable cottons for daily wear', 'daily-wear',      'sage'],
    ];
}

/**
 * Tiles to show. $cats = the live top-level categories (with product_count), as the homepage loads them.
 * Hand-picked tiles use the category's name, its short description (or how many sarees it has) and its photo.
 */
function home_occasion_tiles(array $cats): array {
    $s = home_section('occasion');
    if ($s['mode'] === 'manual') {
        $byId = [];
        foreach ($cats as $c) { $byId[(int)$c['id']] = $c; }
        $tones = ['maroon', 'gold', 'plum', 'rose', 'sage'];
        $tiles = [];
        foreach ($s['ids'] as $id) {
            if (!isset($byId[$id])) { continue; }                        // hidden or deleted since
            $c    = $byId[$id];
            $desc = trim((string)($c['description'] ?? ''));
            $n    = (int)($c['product_count'] ?? 0);
            $line = $desc !== '' ? mb_strimwidth($desc, 0, 60, '…') : ($n > 0 ? $n . ' saree' . ($n === 1 ? '' : 's') : 'Explore the collection');
            $tiles[] = [$c['name'], $line, $c['slug'], $tones[count($tiles) % count($tones)]];
        }
        if ($tiles) { return $tiles; }
    }
    return home_occasion_default();
}

/* ---- The Art of the Loom (weave cards: photo, name, line above it, short text, link) ---- */

const LOOM_MAX       = 8;     // two rows of four on a computer
const LOOM_PHOTO_MAX = 900;   // cards are ~275 px wide on screen
const LOOM_TONES     = ['maroon' => 'Maroon', 'plum' => 'Plum', 'rose' => 'Rose', 'gold' => 'Gold'];

/** The original four cards (used until the admin changes anything). */
function loom_default_cards(): array {
    $card = fn($id, $name, $region, $tone, $text) => ['id' => $id, 'name' => $name, 'region' => $region, 'text' => $text, 'tone' => $tone, 'image' => '', 'link' => 'search', 'word' => $name, 'cat' => 0];
    return [
        $card('banarasi',    'Banarasi',    'Varanasi · Uttar Pradesh',  'maroon', 'Mughal-inspired brocades woven with shimmering zari — the heirloom of North Indian weddings.'),
        $card('kanjeevaram', 'Kanjeevaram', 'Kanchipuram · Tamil Nadu',  'plum',   'Rich mulberry silk with bold contrast borders, interlocked by hand to last a lifetime.'),
        $card('chanderi',    'Chanderi',    'Chanderi · Madhya Pradesh', 'rose',   'Sheer, feather-light weaves scattered with delicate buttis for graceful daytime elegance.'),
        $card('paithani',    'Paithani',    'Paithan · Maharashtra',     'gold',   'Peacock and lotus motifs in lustrous silk, with a pallu that glows as it catches the light.'),
    ];
}

/** One card with every field present and sane. */
function loom_card_clean(array $c): array {
    $name = trim((string)($c['name'] ?? ''));
    return [
        'id'     => preg_replace('/[^a-z0-9]/', '', strtolower((string)($c['id'] ?? ''))) ?: bin2hex(random_bytes(4)),
        'name'   => $name,
        'region' => trim((string)($c['region'] ?? '')),
        'text'   => trim((string)($c['text'] ?? '')),
        'tone'   => isset(LOOM_TONES[$c['tone'] ?? '']) ? $c['tone'] : 'maroon',
        'image'  => trim((string)($c['image'] ?? '')),
        'link'   => ($c['link'] ?? '') === 'category' ? 'category' : 'search',
        'word'   => trim((string)($c['word'] ?? '')) ?: $name,
        'cat'    => (int)($c['cat'] ?? 0),
    ];
}

/** true once the admin has saved their own set of cards (an empty set hides the section). */
function loom_is_custom(): bool {
    $v = json_decode((string)get_setting('home_loom', ''), true);
    return is_array($v) && isset($v['cards']) && is_array($v['cards']);
}

/** The cards to show, in order. */
function loom_cards(): array {
    $v = json_decode((string)get_setting('home_loom', ''), true);
    if (is_array($v) && isset($v['cards']) && is_array($v['cards'])) {
        return array_values(array_filter(array_map('loom_card_clean', $v['cards']), fn($c) => $c['name'] !== ''));
    }
    return loom_default_cards();
}

function save_loom_cards(array $cards): void {
    $cards = array_slice(array_values(array_map('loom_card_clean', $cards)), 0, LOOM_MAX);
    set_setting('home_loom', json_encode(['cards' => $cards], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'json', 'homepage');
}

/** Where a card goes: its category page (while that category is on the store), else a search for its word. */
function loom_card_href(array $c): string {
    static $cats = null;
    if ($cats === null) {
        $cats = [];
        foreach (db()->query("SELECT id, slug FROM categories WHERE status = 'active'") as $r) { $cats[(int)$r['id']] = $r['slug']; }
    }
    if ($c['link'] === 'category' && isset($cats[$c['cat']])) {
        return url('products/?category=' . rawurlencode($cats[$c['cat']]));
    }
    return url('search/?q=' . rawurlencode($c['word'] ?: $c['name']));
}
