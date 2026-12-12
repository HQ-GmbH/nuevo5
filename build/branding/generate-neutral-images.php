<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * This program is free software: you can redistribute it and/or modify it under the terms of the
 * GNU Affero General Public License, version 3, including the additional permission under
 * section 7 described in license.txt.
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
 * @param GdImage                     $image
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
 * @param GdImage                                                                                          $image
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
 * @param GdImage                     $source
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

$backend = $root . '/themes/Backend/ExtJs/backend/_resources';
$ui = $backend . '/resources/themes/images/shopware-ui';
$icons = $backend . '/resources/themes/images/icons';
$responsive = $root . '/themes/Frontend/Responsive/frontend/_public/src/img';

// Installer and updater (variant for coloured backgrounds on the blue header)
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
