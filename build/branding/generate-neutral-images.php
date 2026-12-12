<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is not an official
 * product of shopware AG.
 *
 * Generates the project's own images that replace logos and other images of shopware AG and of third
 * parties (installer, updater, backend, default logos and icons of the theme "Responsive", test fixtures).
 * Logo as in the CI templates of the project: signet of build/branding/nuevo5-signet.svg (drawn with GD) and the
 * word mark "nuevo5" in Space Grotesk Bold (SIL OFL 1.1, build/branding/fonts). Other texts: Open Sans (Apache-2.0),
 * shipped with the theme "Responsive". No images of third parties are used as templates.
 * Every image keeps the size of the original, so stylesheets and templates stay unchanged.
 *
 * Usage: php build/branding/generate-neutral-images.php  (requires ext-gd with FreeType, JPEG and PNG support)
 */

declare(strict_types=1);

$root = \dirname(__DIR__, 2);
$openSans = $root . '/themes/Frontend/Responsive/frontend/_public/vendors/fonts/open-sans-fontface';
$fonts = [
    'mark' => __DIR__ . '/fonts/SpaceGrotesk-Bold.ttf',
    'bold' => $openSans . '/Bold/OpenSans-Bold.ttf',
    'regular' => $openSans . '/Regular/OpenSans-Regular.ttf',
];

const PETROL = [11, 110, 105];
const PETROL_DARK = [15, 37, 36];
const ORANGE = [211, 59, 7];
const ORANGE_LIGHT = [255, 138, 91];
const WHITE = [255, 255, 255];
const GREY = [95, 114, 133];

if (!\function_exists('imagettftext') || !\function_exists('imagejpeg')) {
    fwrite(STDERR, "ext-gd with FreeType and JPEG support is required.\n");
    exit(1);
}
foreach ($fonts as $font) {
    if (!is_file($font)) {
        fwrite(STDERR, 'Font not found: ' . $font . "\n");
        exit(1);
    }
}

/**
 * Transparent true colour image; the invisible colour avoids dark fringes when the image is scaled.
 *
 * @param array{0: int, 1: int, 2: int} $rgb
 *
 * @return GdImage
 */
function canvas(int $width, int $height, array $rgb = WHITE)
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], 127));
    imagealphablending($image, true);

    return $image;
}

/**
 * @param GdImage                       $image
 * @param array{0: int, 1: int, 2: int} $rgb
 */
function color($image, array $rgb, float $opacity = 1.0): int
{
    return imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], (int) round(127 * (1 - $opacity)));
}

/**
 * Colour sets of the signet (rounded square, arch, dot, ring around the dot) as in the CI templates:
 * "standard" = petrol square, white arch, orange dot with white ring; "inverted" = white square,
 * petrol arch, orange dot (for petrol and other coloured backgrounds).
 */
const SIGNET_STANDARD = [PETROL, WHITE, ORANGE, WHITE];
const SIGNET_INVERTED = [WHITE, PETROL, ORANGE, null];

/**
 * Draws the signet of nuevo5-signet.svg (grid 48 × 48) with GD primitives at position x/y with size s.
 *
 * @param GdImage                                                                                                                                            $image
 * @param array{0: array{0: int, 1: int, 2: int}, 1: array{0: int, 1: int, 2: int}, 2: array{0: int, 1: int, 2: int}, 3: array{0: int, 1: int, 2: int}|null} $colors
 */
function drawSignet($image, int $x, int $y, int $s, array $colors): void
{
    $k = $s / 48;
    $c = static function (float $value) use ($k): int {
        return (int) round($value * $k);
    };
    $square = color($image, $colors[0]);
    $arch = color($image, $colors[1]);
    $dot = color($image, $colors[2]);
    $r = $c(12);
    imagefilledrectangle($image, $x + $r, $y, $x + $c(48) - $r, $y + $c(48), $square);
    imagefilledrectangle($image, $x, $y + $r, $x + $c(48), $y + $c(48) - $r, $square);
    foreach ([[$r, $r], [$c(48) - $r, $r], [$r, $c(48) - $r], [$c(48) - $r, $c(48) - $r]] as [$cx, $cy]) {
        imagefilledellipse($image, $x + $cx, $y + $cy, 2 * $r, 2 * $r, $square);
    }
    // arch: centre (23, 21), radius 9, stroke width 6, round caps
    imagefilledarc($image, $x + $c(23), $y + $c(21), $c(24), $c(24), 180, 360, $arch, IMG_ARC_PIE);
    imagefilledarc($image, $x + $c(23), $y + $c(21), $c(12), $c(12), 180, 360, $square, IMG_ARC_PIE);
    imagefilledrectangle($image, $x + $c(11), $y + $c(21), $x + $c(17), $y + $c(35), $arch);
    imagefilledrectangle($image, $x + $c(29), $y + $c(21), $x + $c(35), $y + $c(35), $arch);
    imagefilledellipse($image, $x + $c(14), $y + $c(35), $c(6), $c(6), $arch);
    imagefilledellipse($image, $x + $c(32), $y + $c(35), $c(6), $c(6), $arch);
    if ($colors[3] !== null) {
        imagefilledellipse($image, $x + $c(36.5), $y + $c(12), $c(11), $c(11), color($image, $colors[3]));
    }
    imagefilledellipse($image, $x + $c(36.5), $y + $c(12), $c(8), $c(8), $dot);
}

/**
 * Signet as square image, drawn at four times the size and scaled down (anti-aliasing).
 *
 * Options: colors (SIGNET_STANDARD or SIGNET_INVERTED), mono (only the white parts, as white with the given
 * opacity, e.g. for watermarks), opacity (0..1, only with mono).
 *
 * @param array{colors?: array<int, array{0: int, 1: int, 2: int}|null>, mono?: bool, opacity?: float} $options
 *
 * @return GdImage
 */
function signet(int $size, array $options = [])
{
    $large = canvas($size * 4, $size * 4);
    drawSignet($large, 0, 0, $size * 4, $options['colors'] ?? SIGNET_STANDARD);
    $image = downscale($large, $size, $size);
    if (!($options['mono'] ?? false)) {
        return $image;
    }

    // monochrome variant derived from the signet: white parts stay (as white), everything else is transparent
    $opacity = $options['opacity'] ?? 1.0;
    $mono = canvas($size, $size);
    imagealphablending($mono, false);
    for ($py = 0; $py < $size; ++$py) {
        for ($px = 0; $px < $size; ++$px) {
            $rgba = imagecolorat($image, $px, $py);
            $coverage = 1 - (($rgba >> 24) & 0x7F) / 127;
            $whiteness = max(0.0, min(1.0, (min(($rgba >> 16) & 0xFF, ($rgba >> 8) & 0xFF, $rgba & 0xFF) - 150) / 105));
            $alpha = $coverage * $whiteness * $opacity;
            if ($alpha > 0) {
                imagesetpixel($mono, $px, $py, imagecolorallocatealpha($mono, 255, 255, 255, (int) round(127 * (1 - $alpha))));
            }
        }
    }

    return $mono;
}

/**
 * Font size (points for GD) at which the lowercase "x" of the font has the given height in pixels.
 */
function sizeForXHeight(string $font, float $xHeight): float
{
    $box = imagettfbbox(100, 0, $font, 'x');

    return 100 * $xHeight / abs($box[7] - $box[1]);
}

/**
 * Logo "signet + nuevo5" as in the CI templates, rendered at a height of 384 px on a transparent background.
 * Variants: "hell" (light backgrounds: word mark petrol dark, "5" HQ orange), "dunkel" (petrol dark background:
 * word mark white, "5" light HQ orange), "petrol" (petrol and other coloured backgrounds: inverted signet,
 * word mark and "5" white).
 *
 * @return GdImage
 */
function logoMaster(string $font, string $variant)
{
    $variants = [
        'hell' => [SIGNET_STANDARD, PETROL_DARK, ORANGE],
        'dunkel' => [SIGNET_STANDARD, WHITE, ORANGE_LIGHT],
        'petrol' => [SIGNET_INVERTED, WHITE, WHITE],
    ];
    [$signetColors, $wordRgb, $fiveRgb] = $variants[$variant];
    $scale = 4;
    $height = 96;
    $points = 0.83 * $height * $scale * 0.75;
    $digit = imagettfbbox($points, 0, $font, '5');
    $word = imagettfbbox($points, 0, $font, 'nuevo5');
    // position of the "5" from the advance of the whole word (kerning of "o5" included)
    $fiveX = $word[2] - $digit[2];
    $signetSize = $height * $scale;
    $gap = (int) (0.25 * $height * $scale);
    $width = $signetSize + $gap + $word[2] + (int) (0.08 * $height * $scale);
    $image = canvas($width, $height * $scale, $wordRgb);
    drawSignet($image, 0, 0, $signetSize, $signetColors);
    $baseline = (int) ($height * $scale / 2 - ($word[1] + $word[7]) / 2);
    imagettftext($image, $points, 0, $signetSize + $gap, $baseline, color($image, $wordRgb), $font, 'nuevo');
    imagettftext($image, $points, 0, (int) ($signetSize + $gap + $fiveX), $baseline, color($image, $fiveRgb), $font, '5');

    return $image;
}

/**
 * Logo fitted into width × height (transparent background), optionally followed by a suffix in Open Sans
 * (e.g. "INSTALLER"); $fill is the share of the height used by the logo.
 *
 * @param array<string, string> $fonts
 *
 * @return GdImage
 */
function lockup(array $fonts, int $width, int $height, string $variant, string $suffix = '', string $align = 'left', float $fill = 1.0)
{
    $scale = 4;
    $master = logoMaster($fonts['mark'], $variant);
    $textRgb = $variant === 'hell' ? PETROL_DARK : WHITE;
    $logoHeight = $height * $scale * $fill;
    $suffixSize = 0.0;
    for ($attempt = 0; $attempt < 6; ++$attempt) {
        $logoWidth = $logoHeight * imagesx($master) / imagesy($master);
        $suffixWidth = 0.0;
        if ($suffix !== '') {
            $suffixSize = sizeForXHeight($fonts['regular'], 0.3 * $logoHeight);
            $box = imagettfbbox($suffixSize, 0, $fonts['regular'], $suffix);
            $suffixWidth = 0.12 * $logoHeight + ($box[2] - $box[0]);
        }
        $total = $logoWidth + $suffixWidth;
        if ($total <= $width * $scale * 0.99) {
            break;
        }
        $logoHeight *= $width * $scale * 0.99 / $total;
    }

    $image = canvas($width * $scale, $height * $scale, $textRgb);
    $x = $align === 'center' ? ($width * $scale - $total) / 2 : 0.0;
    $y = ($height * $scale - $logoHeight) / 2;
    imagecopyresampled($image, $master, (int) round($x), (int) round($y), 0, 0, (int) round($logoWidth), (int) round($logoHeight), imagesx($master), imagesy($master));
    if ($suffix !== '') {
        $box = imagettfbbox($suffixSize, 0, $fonts['regular'], $suffix);
        $baseline = $height * $scale / 2 + abs($box[7] - $box[1]) / 2;
        imagettftext($image, $suffixSize, 0, (int) round($x + $logoWidth + 0.12 * $logoHeight - $box[0]), (int) round($baseline), color($image, $textRgb, 0.85), $fonts['regular'], $suffix);
    }

    return downscale($image, $width, $height, $textRgb);
}

/**
 * @param GdImage                       $source
 * @param array{0: int, 1: int, 2: int} $rgb
 *
 * @return GdImage
 */
function downscale($source, int $width, int $height, array $rgb = WHITE)
{
    $target = canvas($width, $height, $rgb);
    imagealphablending($target, false);
    imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

    return $target;
}

/**
 * Centred text line.
 *
 * @param GdImage $image
 */
function centeredText($image, float $size, string $font, string $text, float $centerX, float $baseline, int $color): void
{
    $box = imagettfbbox($size, 0, $font, $text);
    imagettftext($image, $size, 0, (int) round($centerX - ($box[2] - $box[0]) / 2 - $box[0]), (int) round($baseline), $color, $font, $text);
}

/**
 * Filled rectangle with rounded corners.
 *
 * @param GdImage $image
 */
function roundedBox($image, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
{
    imagefilledrectangle($image, $x1 + $radius, $y1, $x2 - $radius, $y2, $color);
    imagefilledrectangle($image, $x1, $y1 + $radius, $x2, $y2 - $radius, $color);
    foreach ([[$x1 + $radius, $y1 + $radius], [$x2 - $radius, $y1 + $radius], [$x1 + $radius, $y2 - $radius], [$x2 - $radius, $y2 - $radius]] as [$cx, $cy]) {
        imagefilledellipse($image, $cx, $cy, $radius * 2, $radius * 2, $color);
    }
}

/**
 * @param GdImage $image
 */
function save($image, string $path): void
{
    imagealphablending($image, false);
    imagesavealpha($image, true);
    if (!imagepng($image, $path, 9)) {
        throw new RuntimeException('Cannot write ' . $path);
    }
    echo 'written: ' . $path . PHP_EOL;
}

/**
 * @param GdImage $image
 */
function saveJpeg($image, string $path, int $quality = 85): void
{
    if (!imagejpeg($image, $path, $quality)) {
        throw new RuntimeException('Cannot write ' . $path);
    }
    echo 'written: ' . $path . PHP_EOL;
}

/**
 * Windows icon with PNG payloads (supported by all current browsers).
 *
 * @param list<int> $sizes
 */
function saveIco(array $sizes, string $path): void
{
    $payloads = [];
    foreach ($sizes as $size) {
        ob_start();
        imagepng(signet($size), null, 9);
        $payloads[$size] = (string) ob_get_clean();
    }
    $data = pack('vvv', 0, 1, \count($payloads));
    $offset = 6 + 16 * \count($payloads);
    $body = '';
    foreach ($payloads as $size => $png) {
        $data .= pack('CCCCvvVV', $size >= 256 ? 0 : $size, $size >= 256 ? 0 : $size, 0, 0, 1, 32, \strlen($png), $offset);
        $offset += \strlen($png);
        $body .= $png;
    }
    if (file_put_contents($path, $data . $body) === false) {
        throw new RuntimeException('Cannot write ' . $path);
    }
    echo 'written: ' . $path . PHP_EOL;
}

/**
 * Signet centred on a transparent canvas of the given size.
 *
 * @param array<string, mixed> $options
 *
 * @return GdImage
 */
function signetOn(int $width, int $height, int $size, array $options = [], ?int $x = null, ?int $y = null)
{
    $image = canvas($width, $height);
    imagecopy($image, signet($size, $options), $x ?? intdiv($width - $size, 2), $y ?? intdiv($height - $size, 2), 0, 0, $size, $size);

    return $image;
}

/**
 * Replaces one 16 × 16 cell of an icon sprite with the signet.
 */
function replaceSpriteCell(string $path, int $x, int $y): void
{
    $sprite = imagecreatefrompng($path);
    if ($sprite === false) {
        throw new RuntimeException('Cannot read ' . $path);
    }
    imagealphablending($sprite, false);
    imagesavealpha($sprite, true);
    imagefilledrectangle($sprite, $x, $y, $x + 15, $y + 15, imagecolorallocatealpha($sprite, 255, 255, 255, 127));
    imagecopy($sprite, signet(16), $x, $y, 0, 0, 16, 16);
    save($sprite, $path);
}

/**
 * Neutral round icon with a character (replaces logos of third parties).
 *
 * @param array<string, string>         $fonts
 * @param array{0: int, 1: int, 2: int} $rgb
 *
 * @return GdImage
 */
function letterIcon(array $fonts, int $size, string $letter, array $rgb, bool $round = true)
{
    $scale = 8;
    $s = $size * $scale;
    $image = canvas($s, $s, $rgb);
    $fill = color($image, $rgb);
    if ($round) {
        imagefilledellipse($image, intdiv($s, 2), intdiv($s, 2), $s - 2 * $scale, $s - 2 * $scale, $fill);
    } else {
        roundedBox($image, $scale, $scale, $s - 1 - $scale, $s - 1 - $scale, (int) ($s * 0.18), $fill);
    }
    $font = $fonts['bold'];
    $textSize = sizeForXHeight($font, $s * (\strlen($letter) > 1 ? 0.3 : 0.42));
    $box = imagettfbbox($textSize, 0, $font, $letter);
    $baseline = $s / 2 + abs($box[7] - $box[1]) / 2 - $box[1];
    centeredText($image, $textSize, $font, $letter, $s / 2, $baseline, color($image, WHITE));

    return downscale($image, $size, $size, $rgb);
}

/**
 * GIF without transparency (placeholders of the TinyMCE theme "advanced").
 *
 * @param GdImage $image
 */
function saveGif($image, string $path): void
{
    if (!imagegif($image, $path)) {
        throw new RuntimeException('Cannot write ' . $path);
    }
    echo 'written: ' . $path . PHP_EOL;
}

/**
 * Positions of sprite cells by CSS class, read from the stylesheet of the sprite (backend icon sets).
 *
 * @param list<string> $classes
 *
 * @return list<array{0: int, 1: int}>
 */
function spriteCells(string $stylesheet, array $classes): array
{
    $css = (string) file_get_contents($stylesheet);
    $cells = [];
    foreach ($classes as $class) {
        if (!preg_match('/\.' . preg_quote($class, '/') . '\s*\{\s*background-position:\s*(-?\d+)(?:px)?\s+(-?\d+)(?:px)?/', $css, $match)) {
            throw new RuntimeException(sprintf('Class %s not found in %s', $class, $stylesheet));
        }
        $cells[-(int) $match[1] . ',' . -(int) $match[2]] = [-(int) $match[1], -(int) $match[2]];
    }

    return array_values($cells);
}

/**
 * Replaces 16 × 16 cells of an icon sprite: with a neutral document icon (colour of the label) or, without
 * colour, with a transparent cell.
 *
 * @param list<array{0: int, 1: int}>        $cells
 * @param array{0: int, 1: int, 2: int}|null $label
 */
function replaceSpriteCells(string $path, array $cells, ?array $label): void
{
    $sprite = imagecreatefrompng($path);
    if ($sprite === false) {
        throw new RuntimeException('Cannot read ' . $path);
    }
    imagepalettetotruecolor($sprite);
    imagealphablending($sprite, false);
    imagesavealpha($sprite, true);
    $icon = $label === null ? null : documentIcon($label);
    foreach ($cells as [$x, $y]) {
        imagefilledrectangle($sprite, $x, $y, $x + 15, $y + 15, imagecolorallocatealpha($sprite, 255, 255, 255, 127));
        if ($icon !== null) {
            imagecopy($sprite, $icon, $x, $y, 0, 0, 16, 16);
        }
    }
    save($sprite, $path);
}

/**
 * Neutral document icon 16 × 16: sheet with folded corner and a coloured label without letters.
 *
 * @param array{0: int, 1: int, 2: int} $label
 *
 * @return GdImage
 */
function documentIcon(array $label)
{
    $k = 8;
    $image = canvas(16 * $k, 16 * $k);
    $outline = color($image, [122, 138, 150]);
    $paper = color($image, WHITE);
    imagefilledpolygon($image, [2 * $k, 0, 10 * $k, 0, 14 * $k, 4 * $k, 14 * $k, 16 * $k - 1, 2 * $k, 16 * $k - 1], $outline);
    imagefilledpolygon($image, [3 * $k, $k, 9 * $k + $k / 2, $k, 13 * $k, 4 * $k + $k / 2, 13 * $k, 15 * $k - 1, 3 * $k, 15 * $k - 1], $paper);
    imagefilledpolygon($image, [9 * $k, 0, 9 * $k, 5 * $k, 14 * $k, 5 * $k], $outline);
    imagefilledrectangle($image, 0, 8 * $k, 9 * $k - 1, 14 * $k - 1, color($image, $label));

    return downscale($image, 16, 16);
}

$backend = $root . '/themes/Backend/ExtJs/backend/_resources';
$ui = $backend . '/resources/themes/images/shopware-ui';
$icons = $backend . '/resources/themes/images/icons';
$responsive = $root . '/themes/Frontend/Responsive/frontend/_public/src/img';

// Installer and updater (variant for coloured backgrounds on the petrol header)
save(lockup($fonts, 288, 35, 'petrol', 'INSTALLER'), $root . '/recovery/install/assets/images/logo.png');
save(lockup($fonts, 283, 35, 'petrol', 'INSTALLER'), $root . '/recovery/install/assets/images/logo-small.png');
save(lockup($fonts, 278, 37, 'petrol', 'UPDATER'), $root . '/recovery/update/assets/images/logo.png');
save(signetOn(35, 43, 35), $root . '/recovery/common/assets/images/logo-sw5.png');
saveIco([16, 32, 48], $root . '/recovery/common/assets/images/favicon.ico');

// Backend: first run wizard, "About nuevo5", toolbar, login, favicon
save(lockup($fonts, 369, 36, 'petrol', 'FIRST RUN WIZARD'), $ui . '/frw-logo.png');

$about = canvas(402, 127);
imagealphablending($about, false);
imagefilledrectangle($about, 0, 0, 401, 126, color($about, PETROL_DARK));
imagealphablending($about, true);
imagecopy($about, lockup($fonts, 300, 56, 'dunkel', '', 'center'), 51, 36, 0, 0, 300, 56);
save($about, $ui . '/shopware_about.png');

save(signet(75), $ui . '/logo_shopware-blend.png');
save(signetOn(70, 25, 25, [], 0, 0), $ui . '/sw4_logo-shine.png');

// Logo in the main menu (formerly a data URI in widgets/_viewport.scss and ext-all.css)
save(signetOn(38, 40, 38), $ui . '/nuevo5-menu-logo.png');

// Watermark of the backend desktop (formerly a data URI in variables/_viewport.scss and ext-all.css)
save(signet(420, ['mono' => true, 'opacity' => 0.6]), $ui . '/nuevo5-desktop-watermark.png');

// Desktop background for IE 9: background of the login screen plus watermark
$desktop = imagecreatefromjpeg($ui . '/background-compressed-login.jpg');
if ($desktop === false) {
    throw new RuntimeException('Cannot read background-compressed-login.jpg');
}
imagealphablending($desktop, true);
imagecopy($desktop, signet(420, ['mono' => true, 'opacity' => 0.6]), intdiv(imagesx($desktop) - 420, 2), intdiv(imagesy($desktop) - 420, 2), 0, 0, 420, 420);
saveJpeg($desktop, $ui . '/background-compressed.jpg');

// Login panel: keep the panel of the image, replace only the emblem on top.
$login = imagecreatefrompng($ui . '/login_background.png');
if ($login === false) {
    throw new RuntimeException('Cannot read login_background.png');
}
imagealphablending($login, false);
imagesavealpha($login, true);
$panelTop = 0;
for ($y = 0; $y < imagesy($login); ++$y) {
    // first row in which the panel edge (left border) is opaque
    if ((imagecolorat($login, 10, $y) >> 24 & 0x7F) < 64) {
        $panelTop = $y;
        break;
    }
}
imagefilledrectangle($login, 0, 0, imagesx($login) - 1, max(0, $panelTop - 1), imagecolorallocatealpha($login, 255, 255, 255, 127));
// the panel is uniform from left to right: restore the area below the emblem from column 60
for ($y = $panelTop; $y < min(imagesy($login), 125); ++$y) {
    $clean = imagecolorat($login, 60, $y);
    for ($x = 110; $x < 250; ++$x) {
        imagesetpixel($login, $x, $y, $clean);
    }
}
imagealphablending($login, true);
roundedBox($login, 127, 1, 232, 106, 27, color($login, WHITE));
imagecopy($login, signet(100), 130, 4, 0, 0, 100, 100);
save($login, $ui . '/login_background.png');

saveIco([16, 32, 48], $backend . '/images/index/favicon.ico');

// Icon of the menu entry "About nuevo5" in both icon sprites (formerly the signet of shopware AG)
replaceSpriteCell($icons . '/core-icon-set.png', 64, 558);
replaceSpriteCell($icons . '/core-icon-set-new.png', 0, 1584);

// Logos of third parties in the backend (login: browser hints; plugin manager: certificate badge)
save(letterIcon($fonts, 24, 'i', GREY), $ui . '/logo-chrome.png');
foreach (['32-chrome.png' => 'C', '32-firefox.png' => 'F', '32-ie.png' => 'IE', '32-safari.png' => 'S'] as $file => $letter) {
    save(letterIcon($fonts, 32, $letter, GREY, false), $ui . '/' . $file);
}
$badge = canvas(200, 200, PETROL);
imagefilledellipse($badge, 100, 100, 184, 184, color($badge, PETROL));
imagesetthickness($badge, 22);
$white = color($badge, WHITE);
imageline($badge, 55, 104, 86, 135, $white);
imageline($badge, 86, 135, 146, 70, $white);
save(downscale($badge, 25, 25, PETROL), $ui . '/plugin_manager/certified_only.png');

// Teaser for shopping world presets (formerly screenshots with stock photos and the demo shop of shopware AG)
foreach (['emotion_preset_teaser_de.png' => ['Weitere Einkaufswelten-Vorlagen', 'Erweiterungen im Plugin-Manager'], 'emotion_preset_teaser_en.png' => ['More shopping world presets', 'Extensions in the Plugin Manager']] as $file => [$headline, $subline]) {
    $teaser = canvas(800, 200);
    imagealphablending($teaser, false);
    imagefilledrectangle($teaser, 0, 0, 799, 199, color($teaser, PETROL));
    imagealphablending($teaser, true);
    // opaque mixes of petrol and white (overlapping translucent shapes would add up)
    $block = color($teaser, [57, 142, 138]);
    $strong = color($teaser, [101, 171, 168]);
    roundedBox($teaser, 60, 30, 330, 170, 10, $block);
    roundedBox($teaser, 76, 46, 314, 96, 6, $strong);
    roundedBox($teaser, 76, 108, 156, 154, 6, $strong);
    roundedBox($teaser, 156 + 3, 108, 235, 154, 6, $strong);
    roundedBox($teaser, 238, 108, 314, 154, 6, $strong);
    centeredText($teaser, 17, $fonts['bold'], $headline, 580, 92, color($teaser, WHITE));
    centeredText($teaser, 13, $fonts['regular'], $subline, 580, 126, color($teaser, WHITE, 0.9));
    save($teaser, $ui . '/' . $file);
}

// Default logos and icons of the theme "Responsive" (shops normally configure their own)
save(lockup($fonts, 186, 50, 'hell', '', 'left', 0.84), $responsive . '/logos/logo--tablet.png');
save(lockup($fonts, 129, 28, 'hell', '', 'left', 0.9), $responsive . '/logos/logo--mobile.png');
saveIco([16, 32, 48], $responsive . '/favicon.ico');
save(signet(180), $responsive . '/apple-touch-icon-precomposed.png');
save(signet(150), $responsive . '/win-tile-image.png');

// Preview of the theme "Responsive" in the theme manager (formerly a screenshot of the demo shop of shopware AG)
$preview = canvas(133 * 4, 98 * 4);
imagealphablending($preview, false);
imagefilledrectangle($preview, 0, 0, 133 * 4 - 1, 98 * 4 - 1, color($preview, WHITE));
imagealphablending($preview, true);
imagecopy($preview, lockup($fonts, 240, 43, 'hell'), 24, 24, 0, 0, 240, 43);
$light = color($preview, [226, 232, 236]);
$accent = color($preview, PETROL);
roundedBox($preview, 24, 92, 507, 128, 8, $light);
imagefilledrectangle($preview, 24, 140, 507, 146, $accent);
for ($i = 0; $i < 3; ++$i) {
    $x = 24 + $i * 164;
    roundedBox($preview, $x, 164, $x + 155, 300, 8, $light);
    imagefilledrectangle($preview, $x, 312, $x + 120, 324, $light);
    imagefilledrectangle($preview, $x, 336, $x + 70, 348, color($preview, ORANGE));
}
save(downscale($preview, 133, 98), $root . '/themes/Frontend/Responsive/preview.png');

// Test fixtures (formerly the logo of shopware AG and product photos with brands of third parties)
save(signet(500), $root . '/tests/Functional/Components/Api/fixtures/shopware_logo.png');
save(signetOn(774, 768, 768), $root . '/tests/Functional/Components/Thumbnail/fixtures/sw_icon.png');
save(signet(32), $root . '/tests/Unit/Bundle/MediaBundle/fixtures/sw-icon.png');
foreach (['tests/Functional/Bundle/StoreFrontBundle/fixtures/bienen_teaser.jpg' => [242, 175, [233, 196, 106]], 'tests/Functional/Bundle/StoreFrontBundle/fixtures/sasse-korn.jpg' => [734, 550, [200, 214, 222]], 'tests/Functional/Bundle/StoreFrontBundle/fixtures/test-spachtelmasse.jpg' => [380, 276, [222, 218, 206]]] as $path => [$width, $height, $rgb]) {
    $photo = imagecreatetruecolor($width, $height);
    imagefilledrectangle($photo, 0, 0, $width - 1, $height - 1, color($photo, $rgb));
    $shape = color($photo, PETROL);
    imagefilledellipse($photo, (int) ($width * 0.35), (int) ($height * 0.55), (int) ($height * 0.5), (int) ($height * 0.5), $shape);
    imagefilledrectangle($photo, (int) ($width * 0.55), (int) ($height * 0.3), (int) ($width * 0.8), (int) ($height * 0.8), color($photo, ORANGE));
    centeredText($photo, max(8.0, $height / 18), $fonts['regular'], 'nuevo5 test image', $width / 2, $height * 0.94, color($photo, PETROL_DARK));
    saveJpeg($photo, $root . '/' . $path);
}

// Icons with logos of third parties in the backend icon sprites (Fugue Icons, CC BY 3.0, see THIRD-PARTY-NOTICES.md):
// application logos on documents become neutral document icons, logos of services and operating systems become empty.
$css = $backend . '/resources/css';
$documentIcons = [
    'core-icon-set' => [[196, 45, 45], ['sprite-blue-document-pdf-text', 'sprite-document-pdf']],
    'core-icon-set-new' => [[196, 45, 45], ['sprite-blue-document-pdf-text']],
    'extra-icon-set-01' => [[33, 115, 70], ['sprite-blue-document-excel-csv', 'sprite-blue-document-excel-table', 'sprite-blue-document-excel'], [196, 45, 45], ['sprite-blue-document-flash-movie', 'sprite-blue-document-flash'], ORANGE, ['sprite-blue-document-illustrator']],
    'extra-icon-set-02' => [GREY, ['sprite-blue-document-office-text', 'sprite-blue-document-office', 'sprite-blue-document-outlook'], [196, 45, 45], ['sprite-blue-document-pdf'], [43, 87, 154], ['sprite-blue-document-photoshop-image', 'sprite-blue-document-photoshop', 'sprite-blue-document-word-text', 'sprite-blue-document-word-tick', 'sprite-blue-document-word', 'sprite-clipboard-paste-word'], [119, 123, 180], ['sprite-blue-document-php', 'sprite-blue-document-visual-studio'], ORANGE, ['sprite-blue-document-powerpoint']],
    'extra-icon-set-03' => [[33, 115, 70], ['sprite-document-excel-csv', 'sprite-document-excel-table', 'sprite-document-excel'], [196, 45, 45], ['sprite-document-flash-movie', 'sprite-document-flash', 'sprite-document-pdf-text'], ORANGE, ['sprite-document-illustrator', 'sprite-document-powerpoint'], GREY, ['sprite-document-office-text', 'sprite-document-office', 'sprite-document-outlook'], [43, 87, 154], ['sprite-document-photoshop-image', 'sprite-document-photoshop', 'sprite-document-word-text', 'sprite-document-word-tick', 'sprite-document-word'], [119, 123, 180], ['sprite-document-php', 'sprite-document-visual-studio']],
    'extra-icon-set-07' => [[33, 115, 70], ['sprite-script-excel', 'sprite-table-excel'], [196, 45, 45], ['sprite-script-flash'], GREY, ['sprite-script-office'], [119, 123, 180], ['sprite-script-php', 'sprite-script-visual-studio'], [43, 87, 154], ['sprite-script-word'], ORANGE, ['sprite-slide-powerpoint']],
];
foreach ($documentIcons as $set => $groups) {
    for ($i = 0; $i < \count($groups); $i += 2) {
        replaceSpriteCells($icons . '/' . $set . '.png', spriteCells($css . '/' . $set . '.css', $groups[$i + 1]), $groups[$i]);
    }
}
$emptyIcons = [
    'extra-icon-set-01' => ['sprite-android', 'sprite-balloon-facebook-left', 'sprite-balloon-facebook', 'sprite-balloon-twitter-left', 'sprite-balloon-twitter-retweet', 'sprite-balloon-twitter', 'sprite-balloons-facebook-box', 'sprite-balloons-facebook', 'sprite-balloons-twitter-box', 'sprite-balloons-twitter', 'sprite-blog-tumblr'],
    'extra-icon-set-02' => ['sprite-bluetooth'],
    'extra-icon-set-03' => ['sprite-creative-commons', 'sprite-download-linux', 'sprite-download-mac-os'],
    'extra-icon-set-04' => ['sprite-film-youtube', 'sprite-image-instagram-frame', 'sprite-image-instagram', 'sprite-images-flickr'],
    'extra-icon-set-05' => ['sprite-mac-os'],
    'extra-icon-set-06' => ['sprite-mac-os'],
    'extra-icon-set-08' => ['sprite-upload-linux', 'sprite-upload-mac-os', 'sprite-usb-flash-drive-logo', 'sprite-windows'],
];
foreach ($emptyIcons as $set => $classes) {
    replaceSpriteCells($icons . '/' . $set . '.png', spriteCells($css . '/' . $set . '.css', $classes), null);
}

// Key "apple" of the keyboard sprite (formerly the logo of Apple): same key as "cmd"
$keys = imagecreatefrompng($icons . '/extra-icon-set-keys.png');
if ($keys === false) {
    throw new RuntimeException('Cannot read extra-icon-set-keys.png');
}
imagepalettetotruecolor($keys);
imagealphablending($keys, false);
imagesavealpha($keys, true);
[[$appleX, $appleY]] = spriteCells($css . '/extra-icon-set-keys.css', ['sprite-key_apple']);
[[$cmdX, $cmdY]] = spriteCells($css . '/extra-icon-set-keys.css', ['sprite-key_cmd']);
imagecopy($keys, $keys, $appleX, $appleY, $cmdX, $cmdY, 98, 98);
save($keys, $icons . '/extra-icon-set-keys.png');

// Device icons of the shopping worlds (formerly product shapes of a manufacturer): screen, tablet and phone
$devices = canvas(16, 280);
foreach ([[0, 16, 11, true], [66, 16, 12, false], [132, 12, 16, false], [198, 16, 9, false], [264, 9, 16, false]] as [$top, $width, $height, $stand]) {
    $k = 8;
    $device = canvas(16 * $k, 16 * $k);
    $x1 = intdiv(16 - $width, 2) * $k;
    $y1 = ($stand ? 0 : intdiv(16 - $height, 2)) * $k;
    roundedBox($device, $x1, $y1, $x1 + $width * $k - 1, $y1 + $height * $k - 1, 2 * $k, color($device, PETROL));
    imagefilledrectangle($device, $x1 + 2 * $k, $y1 + 2 * $k, $x1 + ($width - 2) * $k - 1, $y1 + ($height - 2) * $k - 1, color($device, [226, 240, 239]));
    if ($stand) {
        imagefilledrectangle($device, 7 * $k, 11 * $k, 9 * $k - 1, 14 * $k - 1, color($device, PETROL));
        imagefilledrectangle($device, 4 * $k, 14 * $k, 12 * $k - 1, 16 * $k - 1, color($device, PETROL));
    }
    imagealphablending($devices, false);
    imagecopy($devices, downscale($device, 16, 16), 0, $top, 0, 0, 16, 16);
}
save($devices, $icons . '/extra-icon-set-devices.png');

// Icons of the default plugins in the plugin manager (formerly icons of unclear origin)
foreach (['Backend/SwagUpdate' => 'U', 'Core/Cron' => 'C', 'Core/CronBirthday' => 'B', 'Core/CronProductExport' => 'E', 'Core/CronRating' => 'R', 'Core/CronStock' => 'S', 'Core/HttpCache' => 'H', 'Core/RestApi' => 'A', 'Frontend/AdvancedMenu' => 'M', 'Frontend/CronRefresh' => 'R', 'Frontend/InputFilter' => 'F', 'Frontend/Notification' => 'N', 'Frontend/RouterRewrite' => 'R', 'Frontend/Seo' => 'S', 'Frontend/Statistics' => 'S', 'Frontend/TagCloud' => 'T'] as $plugin => $letter) {
    save(letterIcon($fonts, 16, $letter, PETROL, false), $root . '/engine/Shopware/Plugins/Default/' . $plugin . '/plugin.png');
}

// Plugin manager teasers for import/export and migration (formerly product icons of shopware AG)
foreach (['importexport_plugin.png' => 'I/E', 'migration_plugin.png' => 'M'] as $file => $letter) {
    save(letterIcon($fonts, 128, $letter, PETROL, false), $ui . '/' . $file);
}

// Feature images of the update wizard (formerly screenshots with photos of unclear origin)
foreach (['responsive.jpg', 'ekw.jpg', 'filter.jpg'] as $index => $file) {
    $feature = imagecreatetruecolor(278, 195);
    imagefilledrectangle($feature, 0, 0, 277, 194, color($feature, [226, 240, 239]));
    $block = color($feature, [180, 214, 212]);
    $accent = color($feature, PETROL);
    roundedBox($feature, 24, 20, 253, 174, 8, color($feature, WHITE));
    imagefilledrectangle($feature, 40, 36, 237, 52, $accent);
    if ($index === 0) {
        roundedBox($feature, 40, 66, 150, 158, 6, $block);
        roundedBox($feature, 166, 66, 237, 158, 6, $block);
        roundedBox($feature, 196, 110, 226, 150, 4, $accent);
    } elseif ($index === 1) {
        roundedBox($feature, 40, 66, 237, 108, 6, $block);
        roundedBox($feature, 40, 118, 132, 158, 6, $block);
        roundedBox($feature, 145, 118, 237, 158, 6, color($feature, ORANGE));
    } else {
        for ($row = 0; $row < 4; ++$row) {
            imagefilledrectangle($feature, 40, 70 + 22 * $row, 52, 82 + 22 * $row, $row === 1 ? $accent : $block);
            imagefilledrectangle($feature, 62, 72 + 22 * $row, 180 - 20 * $row, 80 + 22 * $row, $block);
        }
    }
    saveJpeg($feature, $ui . '/update_wizard/' . $file);
}

// TinyMCE: icon of the media selection and placeholder for images in the editor (formerly icons of unclear origin)
$tinyMce = $root . '/engine/Library/TinyMce';
$picture = static function (int $size, array $background, array $foreground) {
    $k = 8;
    $s = $size * $k;
    $image = canvas($s, $s, $background);
    roundedBox($image, 0, 0, $s - 1, $s - 1, (int) ($s * 0.12), color($image, $background));
    $frame = (int) ($s * 0.2);
    imagesetthickness($image, max(1, (int) ($s * 0.06)));
    imagerectangle($image, $frame, $frame, $s - $frame, $s - $frame, color($image, $foreground));
    imagefilledpolygon($image, [$frame, $s - $frame, (int) ($s * 0.42), (int) ($s * 0.45), (int) ($s * 0.6), (int) ($s * 0.65), (int) ($s * 0.68), (int) ($s * 0.55), $s - $frame, $s - $frame], color($image, $foreground));
    imagefilledellipse($image, (int) ($s * 0.66), (int) ($s * 0.34), (int) ($s * 0.12), (int) ($s * 0.12), color($image, $foreground));

    return downscale($image, $size, $size, $background);
};
save($picture(20, PETROL, WHITE), $tinyMce . '/plugins/media_selection/assets/inbox-image.png');
save($picture(259, [190, 196, 200], [233, 236, 238]), $tinyMce . '/plugins/media_selection/assets/placeholder-image.png');

// TinyMCE theme "advanced": placeholders for embedded media (formerly logos of media players and plugins)
foreach (['flash.gif' => [20, 20], 'quicktime.gif' => [16, 16], 'realmedia.gif' => [37, 18], 'shockwave.gif' => [21, 16], 'windowsmedia.gif' => [15, 15]] as $file => [$width, $height]) {
    $media = imagecreatetruecolor($width, $height);
    imagefilledrectangle($media, 0, 0, $width - 1, $height - 1, color($media, [220, 224, 227]));
    imagerectangle($media, 0, 0, $width - 1, $height - 1, color($media, GREY));
    $h = (int) round(min($width, $height) * 0.5);
    $x = intdiv($width - $h, 2) + 1;
    $y = intdiv($height - $h, 2);
    imagefilledpolygon($media, [$x, $y, $x + $h, $y + intdiv($h, 2), $x, $y + $h], color($media, GREY));
    saveGif($media, $tinyMce . '/themes/advanced/img/' . $file);
}
