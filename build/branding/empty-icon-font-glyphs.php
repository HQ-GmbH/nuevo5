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
 * Empties the glyphs with logos and marks of shopware AG and of third parties in the icon font of the theme
 * "Responsive" (shopware.ttf, shopware.woff, shopware.svg). The code points stay in the font, so stylesheets of
 * themes and plugins still work; the glyphs simply draw nothing. All other glyphs stay byte-identical.
 * shopware.woff is written from shopware.ttf (WOFF 1.0, zlib), so both files always contain the same font.
 *
 * Usage: php build/branding/empty-icon-font-glyphs.php  (requires ext-zlib; can be run repeatedly)
 */

declare(strict_types=1);

$fonts = __DIR__ . '/../../themes/Frontend/Responsive/frontend/_public/src/fonts';

/**
 * Code point => glyph name (as in shopware.svg) of every glyph that shows a logo or mark.
 */
const MARK_GLYPHS = [
    0xE602 => 'shopware',
    0xE6E1 => 'cc', 0xE6E2 => 'cc-by', 0xE6E3 => 'cc-nc', 0xE6E4 => 'cc-nc-eu', 0xE6E5 => 'cc-nc-jp',
    0xE6E6 => 'cc-sa', 0xE6E7 => 'cc-nd', 0xE6E8 => 'cc-pd', 0xE6E9 => 'cc-zero', 0xE6EA => 'cc-share',
    0xE6EB => 'cc-share2',
    0xE6EC => 'danielbruce', 0xE6ED => 'danielbruce2',
    0xE6EE => 'github', 0xE6EF => 'github2', 0xE6F0 => 'flickr', 0xE6F1 => 'flickr2', 0xE6F2 => 'vimeo',
    0xE6F3 => 'vimeo2', 0xE6F4 => 'twitter', 0xE6F5 => 'twitter2', 0xE6F6 => 'facebook', 0xE6F7 => 'facebook2',
    0xE6F8 => 'facebook3', 0xE6F9 => 'googleplus', 0xE6FA => 'googleplus2', 0xE6FB => 'pinterest',
    0xE6FC => 'pinterest2', 0xE6FD => 'tumblr', 0xE6FE => 'tumblr2', 0xE6FF => 'linkedin', 0xE700 => 'linkedin2',
    0xE701 => 'dribbble', 0xE702 => 'dribbble2', 0xE703 => 'stumbleupon', 0xE704 => 'stumbleupon2',
    0xE705 => 'lastfm', 0xE706 => 'lastfm2', 0xE707 => 'rdio', 0xE708 => 'rdio2', 0xE709 => 'spotify',
    0xE70A => 'spotify2', 0xE70B => 'qq', 0xE70C => 'instagram3', 0xE70D => 'dropbox', 0xE70E => 'evernote',
    0xE70F => 'flattr', 0xE710 => 'skype', 0xE711 => 'skype2', 0xE712 => 'renren', 0xE713 => 'sina-weibo',
    0xE714 => 'paypal', 0xE715 => 'picasa', 0xE716 => 'soundcloud', 0xE717 => 'mixi', 0xE718 => 'behance',
    0xE719 => 'circles', 0xE71A => 'vk', 0xE71B => 'smashing', 0xE721 => 'delicious2',
    0xE900 => 'xing2', 0xE901 => 'xing', 0xE902 => 'instagram2', 0xE903 => 'instagram', 0xE904 => 'youtube2',
    0xE905 => 'youtube',
    0xF1A5 => 'delicious', 0xF1A6 => 'digg',
];

/**
 * @return array<int|string, mixed>
 */
function unpackAt(string $format, string $data, int $offset = 0): array
{
    $values = unpack($format, $data, $offset);
    if ($values === false) {
        throw new RuntimeException(sprintf('Cannot read "%s" at offset %d', $format, $offset));
    }

    return $values;
}

function uint16(string $data, int $offset): int
{
    return (int) unpackAt('n', $data, $offset)[1];
}

/**
 * @return list<int>
 */
function uint16List(string $data, int $offset, int $count): array
{
    return array_map('intval', array_values(unpackAt('n' . $count, $data, $offset)));
}

/**
 * @return array<string, string> table tag => table data
 */
function readSfnt(string $data): array
{
    if (\strlen($data) < 12 || substr($data, 0, 4) !== "\x00\x01\x00\x00") {
        throw new RuntimeException('Not a TrueType font');
    }
    $count = uint16($data, 4);
    $tables = [];
    for ($i = 0; $i < $count; ++$i) {
        $entry = unpackAt('a4tag/Nchecksum/Noffset/Nlength', $data, 12 + 16 * $i);
        $tables[(string) $entry['tag']] = substr($data, (int) $entry['offset'], (int) $entry['length']);
    }

    return $tables;
}

/**
 * Code point => glyph index from the cmap subtable format 4 (Unicode BMP).
 *
 * @return array<int, int>
 */
function readCmap(string $cmap): array
{
    $count = uint16($cmap, 2);
    for ($i = 0; $i < $count; ++$i) {
        $offset = (int) unpackAt('nplatform/nencoding/Noffset', $cmap, 4 + 8 * $i)['offset'];
        if (uint16($cmap, $offset) !== 4) {
            continue;
        }
        $segments = intdiv(uint16($cmap, $offset + 6), 2);
        $ends = uint16List($cmap, $offset + 14, $segments);
        $starts = uint16List($cmap, $offset + 16 + 2 * $segments, $segments);
        $deltas = uint16List($cmap, $offset + 16 + 4 * $segments, $segments);
        $rangeOffsetStart = $offset + 16 + 6 * $segments;
        $rangeOffsets = uint16List($cmap, $rangeOffsetStart, $segments);
        $map = [];
        for ($s = 0; $s < $segments; ++$s) {
            for ($codePoint = $starts[$s]; $codePoint <= $ends[$s] && $codePoint !== 0xFFFF; ++$codePoint) {
                if ($rangeOffsets[$s] === 0) {
                    $glyph = ($codePoint + $deltas[$s]) & 0xFFFF;
                } else {
                    $glyph = uint16($cmap, $rangeOffsetStart + 2 * $s + $rangeOffsets[$s] + 2 * ($codePoint - $starts[$s]));
                    $glyph = $glyph === 0 ? 0 : ($glyph + $deltas[$s]) & 0xFFFF;
                }
                if ($glyph !== 0) {
                    $map[$codePoint] = $glyph;
                }
            }
        }

        return $map;
    }
    throw new RuntimeException('No cmap subtable format 4');
}

function checksum(string $data): int
{
    $data .= str_repeat("\0", (4 - \strlen($data) % 4) % 4);
    $sum = 0;
    foreach (unpack('N*', $data) ?: [] as $value) {
        $sum = ($sum + $value) & 0xFFFFFFFF;
    }

    return $sum;
}

/**
 * @param array<string, string> $tables
 */
function writeSfnt(array $tables): string
{
    ksort($tables, SORT_STRING);
    $count = \count($tables);
    $power = 2 ** (int) floor(log($count, 2));
    $tables['head'] = substr_replace($tables['head'], "\0\0\0\0", 8, 4);
    $header = pack('Nnnnn', 0x00010000, $count, $power * 16, (int) log($power, 2), $count * 16 - $power * 16);
    $offset = 12 + 16 * $count;
    $directory = '';
    $body = '';
    foreach ($tables as $tag => $data) {
        $directory .= pack('a4NNN', $tag, checksum($data), $offset, \strlen($data));
        $padded = $data . str_repeat("\0", (4 - \strlen($data) % 4) % 4);
        $body .= $padded;
        $offset += \strlen($padded);
    }
    $font = $header . $directory . $body;
    $headOffset = (int) unpackAt('N', $directory, 16 * (int) array_search('head', array_keys($tables), true) + 8)[1];

    return substr_replace($font, pack('N', (0xB1B0AFBA - checksum($font)) & 0xFFFFFFFF), $headOffset + 8, 4);
}

/**
 * WOFF 1.0 with the same tables as the TrueType font.
 */
function writeWoff(string $sfnt): string
{
    $tables = readSfnt($sfnt);
    ksort($tables, SORT_STRING);
    $count = \count($tables);
    $offset = 44 + 20 * $count;
    $directory = '';
    $body = '';
    $sfntSize = 12 + 16 * $count;
    foreach ($tables as $tag => $data) {
        $compressed = (string) gzcompress($data, 9);
        $stored = \strlen($compressed) < \strlen($data) ? $compressed : $data;
        $directory .= pack('a4NNNN', $tag, $offset, \strlen($stored), \strlen($data), checksum($data));
        $padded = $stored . str_repeat("\0", (4 - \strlen($stored) % 4) % 4);
        $body .= $padded;
        $offset += \strlen($padded);
        $sfntSize += \strlen($data) + (4 - \strlen($data) % 4) % 4;
    }
    $header = pack('a4NNnnNnnNNNNN', 'wOFF', 0x00010000, $offset, $count, 0, $sfntSize, 1, 0, 0, 0, 0, 0, 0);

    return $header . $directory . $body;
}

$ttfPath = $fonts . '/shopware.ttf';
$tables = readSfnt((string) file_get_contents($ttfPath));
if (uint16($tables['head'], 50) !== 0) {
    throw new RuntimeException('Only the short loca format is supported');
}
$glyphCount = uint16($tables['maxp'], 4);
$loca = array_map(static function (int $value): int {
    return $value * 2;
}, uint16List($tables['loca'], 0, $glyphCount + 1));
$cmap = readCmap($tables['cmap']);

$empty = [];
foreach (array_keys(MARK_GLYPHS) as $codePoint) {
    if (!isset($cmap[$codePoint])) {
        throw new RuntimeException(sprintf('Code point U+%04X not in shopware.ttf', $codePoint));
    }
    $empty[$cmap[$codePoint]] = true;
}

$glyf = '';
$newLoca = [];
for ($glyph = 0; $glyph < $glyphCount; ++$glyph) {
    $newLoca[] = \strlen($glyf);
    if (!isset($empty[$glyph])) {
        $outline = substr($tables['glyf'], $loca[$glyph], $loca[$glyph + 1] - $loca[$glyph]);
        $glyf .= $outline . str_repeat("\0", \strlen($outline) % 2);
    }
}
$newLoca[] = \strlen($glyf);
$tables['glyf'] = $glyf;
$tables['loca'] = pack('n*', ...array_map(static function (int $value): int {
    return intdiv($value, 2);
}, $newLoca));

$svgPath = $fonts . '/shopware.svg';
$svg = (string) file_get_contents($svgPath);
foreach (MARK_GLYPHS as $codePoint => $name) {
    $pattern = sprintf('/(<glyph unicode="&#x%x;" glyph-name="%s"[^>]*?) d="[^"]*"/', $codePoint, preg_quote($name, '/'));
    $svg = (string) preg_replace($pattern, '$1 d=""', $svg, -1, $replaced);
    if ($replaced !== 1) {
        throw new RuntimeException(sprintf('Glyph %s (U+%04X) not found in shopware.svg', $name, $codePoint));
    }
}

$ttf = writeSfnt($tables);
file_put_contents($ttfPath, $ttf);
file_put_contents($fonts . '/shopware.woff', writeWoff($ttf));
file_put_contents($svgPath, $svg);

echo sprintf("Emptied %d glyphs in shopware.ttf, shopware.woff and shopware.svg.\n", \count(MARK_GLYPHS));
