<?php
/**
 * AngResham — On-the-fly SVG product placeholder.
 * Usage: placeholder.php?c=2&name=Kanjivaram+Silk
 * Renders an elegant boutique card themed from the palette so the
 * storefront looks complete before real photographs are uploaded.
 */

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=604800');

$name = isset($_GET['name']) ? trim($_GET['name']) : 'AngResham';
$name = preg_replace('/[^\p{L}\p{M}\p{N}\s&\-]/u', '', $name);          // \p{M}: the vowel signs of Hindi names
if (mb_strlen($name) > 56) {                                  // cut between words, never inside one
    $name = preg_replace('/\s+\S*$/u', '', mb_substr($name, 0, 56)) ?: mb_substr($name, 0, 56);
}
if ($name === '') {
    $name = 'AngResham';
}
$seed = isset($_GET['c']) ? (int)$_GET['c'] : 0;

// Palette pairs [top, bottom] drawn from the AngResham theme.
$pairs = [
    ['#F7E0E3', '#EFC7CD'], // soft pink
    ['#F5ECDD', '#E9DCC6'], // beige
    ['#EAD7D0', '#D9B7AE'], // rose
    ['#F3E7D4', '#E7CFA6'], // gold cream
    ['#EFD9DD', '#C98A8F'], // blush rose-gold
    ['#F0E6DA', '#D8C7AE'], // sand
];
[$top, $bottom] = $pairs[(($seed % count($pairs)) + count($pairs)) % count($pairs)];

$maroon = '#6E1124';
$gold   = '#C2A05A';

// Initials for the monogram.
$words = preg_split('/\s+/', $name);
$initials = '';
foreach ($words as $w) {
    if ($w !== '' && mb_strlen($initials) < 2 && preg_match('/\p{L}/u', $w)) {
        $initials .= mb_strtoupper(mb_substr($w, 0, 1));
    }
}
if ($initials === '') {
    $initials = 'A';
}

// A long name goes on two even lines, so it stays inside the frame.
$lines = [$name];
if (mb_strlen($name) > 22) {
    $best = PHP_INT_MAX;
    for ($i = 1; $i < count($words); $i++) {
        $two  = [implode(' ', array_slice($words, 0, $i)), implode(' ', array_slice($words, $i))];
        $long = max(array_map('mb_strlen', $two));
        if ($long < $best) { $best = $long; $lines = $two; }
    }
}
$size = min(34, (int)floor(470 / (max(array_map('mb_strlen', $lines)) * 0.54)));
$y    = count($lines) === 2 ? 580 : 592;
$nameSvg = '';
foreach ($lines as $line) {
    $nameSvg .= '<tspan x="300" y="' . $y . '">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</tspan>';
    $y += $size + 8;
}

$nameEsc = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
$initEsc = htmlspecialchars($initials, ENT_QUOTES, 'UTF-8');

echo <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="600" height="800" viewBox="0 0 600 800" role="img" aria-label="{$nameEsc}">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="{$top}"/>
      <stop offset="1" stop-color="{$bottom}"/>
    </linearGradient>
  </defs>
  <rect width="600" height="800" fill="url(#bg)"/>

  <!-- zari frame -->
  <rect x="34" y="34" width="532" height="732" fill="none" stroke="{$gold}" stroke-width="1.5" opacity="0.7"/>
  <rect x="44" y="44" width="512" height="712" fill="none" stroke="{$gold}" stroke-width="0.8" opacity="0.5"/>

  <!-- eyebrow -->
  <text x="300" y="118" text-anchor="middle" fill="{$maroon}" opacity="0.65"
        font-family="Georgia, 'Times New Roman', serif" font-size="20" letter-spacing="7">ANGRESHAM</text>

  <!-- center monogram -->
  <circle cx="300" cy="380" r="92" fill="none" stroke="{$gold}" stroke-width="1.5" opacity="0.8"/>
  <circle cx="300" cy="380" r="78" fill="#ffffff" opacity="0.35"/>
  <text x="300" y="412" text-anchor="middle" fill="{$maroon}"
        font-family="Georgia, 'Times New Roman', serif" font-style="italic" font-size="92">{$initEsc}</text>

  <!-- zari divider -->
  <line x1="210" y1="520" x2="282" y2="520" stroke="{$gold}" stroke-width="1.2"/>
  <line x1="318" y1="520" x2="390" y2="520" stroke="{$gold}" stroke-width="1.2"/>
  <rect x="293" y="513" width="14" height="14" fill="{$gold}" transform="rotate(45 300 520)"/>

  <!-- name -->
  <text text-anchor="middle" fill="{$maroon}"
        font-family="Georgia, 'Times New Roman', serif" font-size="{$size}">{$nameSvg}</text>
  <text x="300" y="{$y}" text-anchor="middle" fill="{$maroon}" opacity="0.6"
        font-family="Georgia, serif" font-style="italic" font-size="20">Premium Saree</text>
</svg>
SVG;
