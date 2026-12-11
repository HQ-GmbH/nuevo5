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
 * Generates neutral replacements for the logo images of shopware AG (installer, updater, backend,
 * default favicons of the theme "Responsive"), so that the modified version is not presented with
 * trademarks of shopware AG.
 * Every image keeps the size of the original, so stylesheets and templates stay unchanged.
 * Font: Open Sans (Apache-2.0), shipped with the theme "Responsive".
 *
 * Usage: php build/branding/generate-neutral-images.php  (requires ext-gd with FreeType)
 */

declare(strict_types=1);

$root = \dirname(__DIR__, 2);
$fontDir = $root . '/themes/Frontend/Responsive/frontend/_public/vendors/fonts/open-sans-fontface';
$bold = $fontDir . '/Bold/OpenSans-Bold.ttf';
$regular = $fontDir . '/Regular/OpenSans-Regular.ttf';

const NAME = 'nuevo5';
const MONOGRAM = 'n5';
const BRAND_RGB = [51, 65, 85];

if (!\function_exists('imagettftext')) {
    fwrite(STDERR, "ext-gd with FreeType support is required.\n");
    exit(1);
}

/**
 * @return GdImage
 */
function canvas(int $width, int $height)
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagealphablending($image, true);

    return $image;
}

/**
 * @param GdImage $image
 *
 * @return array{0: int, 1: int}
 */
function textBox($image, float $size, string $font, string $text): array
{
    $box = imagettfbbox($size, 0, $font, $text);

    return [(int) abs($box[2] - $box[0]), (int) abs($box[7] - $box[1])];
}

/**
 * Writes one line of text, vertically centred; returns the x position after the text.
 *
 * @param GdImage $image
 */
function line($image, float $size, string $font, string $text, int $x, int $color, ?int $height = null): int
{
    $box = imagettfbbox($size, 0, $font, $text);
    $height ??= imagesy($image);
    $textHeight = abs($box[7] - $box[1]);
    $y = (int) round(($height + $textHeight) / 2 - $box[1]);
    imagettftext($image, $size, 0, $x, $y, $color, $font, $text);

    return $x + (int) abs($box[2] - $box[0]);
}

/**
 * Largest font size at which the text fits into the given width and height.
 */
function fit(string $font, string $text, int $width, int $height, float $max): float
{
    for ($size = $max; $size > 4; $size -= 0.5) {
        $box = imagettfbbox($size, 0, $font, $text);
        if (abs($box[2] - $box[0]) <= $width && abs($box[7] - $box[1]) <= $height) {
            return $size;
        }
    }

    return 4;
}

/**
 * Rounded square with the monogram; $light = white symbol on transparent background.
 *
 * @return GdImage
 */
function monogram(int $size, string $font, bool $light = false)
{
    $image = canvas($size, $size);
    $white = imagecolorallocate($image, 255, 255, 255);
    if (!$light) {
        $brand = imagecolorallocate($image, ...BRAND_RGB);
        $radius = (int) round($size * 0.18);
        imagefilledrectangle($image, $radius, 0, $size - 1 - $radius, $size - 1, $brand);
        imagefilledrectangle($image, 0, $radius, $size - 1, $size - 1 - $radius, $brand);
        foreach ([[$radius, $radius], [$size - 1 - $radius, $radius], [$radius, $size - 1 - $radius], [$size - 1 - $radius, $size - 1 - $radius]] as [$cx, $cy]) {
            imagefilledellipse($image, $cx, $cy, $radius * 2, $radius * 2, $brand);
        }
    }
    $fontSize = fit($font, MONOGRAM, (int) ($size * 0.7), (int) ($size * 0.5), $size);
    [$textWidth] = textBox($image, $fontSize, $font, MONOGRAM);
    line($image, $fontSize, $font, MONOGRAM, (int) round(($size - $textWidth) / 2), $white);

    return $image;
}

/**
 * @param GdImage $image
 */
function save($image, string $path): void
{
    imagesavealpha($image, true);
    if (!imagepng($image, $path, 9)) {
        throw new RuntimeException('Cannot write ' . $path);
    }
    echo 'written: ' . $path . PHP_EOL;
}

/**
 * Windows icon with PNG payloads (supported by all current browsers).
 *
 * @param list<int> $sizes
 */
function saveIco(string $font, array $sizes, string $path): void
{
    $payloads = [];
    foreach ($sizes as $size) {
        ob_start();
        imagepng(monogram($size, $font), null, 9);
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
 * White wordmark "nuevo5 SUFFIX" on transparent background.
 */
function wordmark(string $bold, string $regular, int $width, int $height, string $suffix, string $path): void
{
    $image = canvas($width, $height);
    $white = imagecolorallocate($image, 255, 255, 255);
    $full = NAME . '  ' . $suffix;
    $size = fit($bold, $full, $width - 2, (int) ($height * 0.62), 20);
    $x = line($image, $size, $bold, NAME, 0, $white);
    if ($suffix !== '') {
        line($image, $size * 0.8, $regular, $suffix, $x + (int) round($size * 0.6), $white);
    }
    save($image, $path);
}

$backend = $root . '/themes/Backend/ExtJs/backend/_resources';
$ui = $backend . '/resources/themes/images/shopware-ui';
$responsive = $root . '/themes/Frontend/Responsive/frontend/_public/src/img';

// Installer and updater (white on the blue header)
wordmark($bold, $regular, 288, 35, 'INSTALLER', $root . '/recovery/install/assets/images/logo.png');
wordmark($bold, $regular, 283, 35, 'INSTALLER', $root . '/recovery/install/assets/images/logo-small.png');
wordmark($bold, $regular, 278, 37, 'UPDATER', $root . '/recovery/update/assets/images/logo.png');
$small = canvas(35, 43);
imagecopy($small, monogram(35, $bold, true), 0, 4, 0, 0, 35, 35);
save($small, $root . '/recovery/common/assets/images/logo-sw5.png');
saveIco($bold, [16, 32], $root . '/recovery/common/assets/images/favicon.ico');

// Backend
wordmark($bold, $regular, 369, 36, 'FIRST RUN WIZARD', $ui . '/frw-logo.png');

$about = canvas(402, 127);
imagefill($about, 0, 0, imagecolorallocate($about, ...BRAND_RGB));
$white = imagecolorallocate($about, 255, 255, 255);
$size = fit($bold, NAME, 340, 40, 30);
[$textWidth] = textBox($about, $size, $bold, NAME);
line($about, $size, $bold, NAME, (int) round((402 - $textWidth) / 2), $white);
save($about, $ui . '/shopware_about.png');

save(monogram(75, $bold), $ui . '/logo_shopware-blend.png');

$toolbar = canvas(70, 25);
imagecopy($toolbar, monogram(25, $bold), 0, 0, 0, 0, 25, 25);
save($toolbar, $ui . '/sw4_logo-shine.png');

// Login panel: keep the panel of the original image, replace only the round emblem on top.
$login = imagecreatefrompng($ui . '/login_background.png');
if ($login === false) {
    throw new RuntimeException('Cannot read login_background.png');
}
imagealphablending($login, false);
imagesavealpha($login, true);
$transparent = imagecolorallocatealpha($login, 0, 0, 0, 127);
$panelTop = 0;
for ($y = 0; $y < imagesy($login); ++$y) {
    // first row in which the panel edge (left border) is opaque
    if ((imagecolorat($login, 10, $y) >> 24 & 0x7F) < 64) {
        $panelTop = $y;
        break;
    }
}
imagefilledrectangle($login, 0, 0, imagesx($login) - 1, max(0, $panelTop - 1), $transparent);
imagealphablending($login, true);
$border = imagecolorallocate($login, 120, 128, 140);
imagefilledellipse($login, 180, 54, 112, 112, $border);
imagefilledellipse($login, 180, 54, 106, 106, imagecolorallocate($login, ...BRAND_RGB));
$white = imagecolorallocate($login, 255, 255, 255);
$size = fit($bold, MONOGRAM, 60, 40, 40);
[$textWidth] = textBox($login, $size, $bold, MONOGRAM);
$emblem = canvas(106, 106);
line($emblem, $size, $bold, MONOGRAM, (int) round((106 - $textWidth) / 2), imagecolorallocate($emblem, 255, 255, 255));
imagecopy($login, $emblem, 127, 1, 0, 0, 106, 106);
save($login, $ui . '/login_background.png');

saveIco($bold, [16, 32], $backend . '/images/index/favicon.ico');

// Default icons of the theme "Responsive" (shops normally configure their own)
saveIco($bold, [16, 32], $responsive . '/favicon.ico');
save(monogram(180, $bold), $responsive . '/apple-touch-icon-precomposed.png');
save(monogram(150, $bold, true), $responsive . '/win-tile-image.png');
