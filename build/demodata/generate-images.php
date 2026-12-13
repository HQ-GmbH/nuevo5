<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

/*
 * Generates the images of the nuevo5 demo data (engine/Nuevo5/DemoData/images/).
 *
 * Every image is drawn from geometric shapes with PHP-GD: no fonts, no text, no logos, no external sources.
 * The output is deterministic (no random numbers), so a re-run produces the same pictures.
 * Shapes are drawn at twice the target size and scaled down, which smooths the edges.
 *
 * Usage: php build/demodata/generate-images.php [target directory]
 */

if (!\extension_loaded('gd')) {
    fwrite(STDERR, "The PHP extension gd is required.\n");
    exit(1);
}

$target = $argv[1] ?? __DIR__ . '/../../engine/Nuevo5/DemoData/images';
if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
    fwrite(STDERR, "Could not create {$target}\n");
    exit(1);
}

final class DemoPainter
{
    /** Supersampling factor */
    public const SS = 2;

    /** @var resource|\GdImage */
    public $img;

    public int $width;

    public int $height;

    /** Transformation: offset x, offset y, scale (applied to motif coordinates) */
    private float $ox = 0.0;

    private float $oy = 0.0;

    private float $sc = 1.0;

    public function __construct(int $width, int $height)
    {
        $this->width = $width;
        $this->height = $height;
        $img = imagecreatetruecolor($width * self::SS, $height * self::SS);
        if ($img === false) {
            throw new RuntimeException('imagecreatetruecolor failed');
        }
        imagealphablending($img, true);
        $this->img = $img;
    }

    public function setTransform(float $ox, float $oy, float $sc): void
    {
        $this->ox = $ox;
        $this->oy = $oy;
        $this->sc = $sc;
    }

    public function resetTransform(): void
    {
        $this->setTransform(0.0, 0.0, 1.0);
    }

    /**
     * @param float $alpha 0 = opaque, 1 = transparent
     */
    public function c(string $hex, float $alpha = 0.0): int
    {
        $hex = ltrim($hex, '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $color = imagecolorallocatealpha($this->img, (int) $r, (int) $g, (int) $b, (int) round(max(0.0, min(1.0, $alpha)) * 127));

        return $color === false ? 0 : $color;
    }

    /**
     * Mixes a colour with white (factor > 0) or black (factor < 0).
     */
    public static function tint(string $hex, float $factor): string
    {
        $hex = ltrim($hex, '#');
        $out = '';
        for ($i = 0; $i < 3; ++$i) {
            $v = hexdec(substr($hex, $i * 2, 2));
            $v = $factor >= 0 ? $v + (255 - $v) * $factor : $v * (1 + $factor);
            $out .= str_pad(dechex((int) round(max(0, min(255, $v)))), 2, '0', STR_PAD_LEFT);
        }

        return $out;
    }

    private function x(float $x): int
    {
        return (int) round(($this->ox + $x * $this->sc) * self::SS);
    }

    private function y(float $y): int
    {
        return (int) round(($this->oy + $y * $this->sc) * self::SS);
    }

    private function d(float $v): int
    {
        return max(1, (int) round($v * $this->sc * self::SS));
    }

    public function verticalGradient(string $top, string $bottom): void
    {
        $h = $this->height * self::SS;
        $w = $this->width * self::SS;
        $t = [hexdec(substr($top, 0, 2)), hexdec(substr($top, 2, 2)), hexdec(substr($top, 4, 2))];
        $b = [hexdec(substr($bottom, 0, 2)), hexdec(substr($bottom, 2, 2)), hexdec(substr($bottom, 4, 2))];
        for ($y = 0; $y < $h; ++$y) {
            $f = $y / max(1, $h - 1);
            $col = imagecolorallocate(
                $this->img,
                (int) round($t[0] + ($b[0] - $t[0]) * $f),
                (int) round($t[1] + ($b[1] - $t[1]) * $f),
                (int) round($t[2] + ($b[2] - $t[2]) * $f)
            );
            imageline($this->img, 0, $y, $w, $y, $col === false ? 0 : $col);
        }
    }

    public function rect(float $x1, float $y1, float $x2, float $y2, string $hex, float $alpha = 0.0): void
    {
        imagefilledrectangle($this->img, $this->x($x1), $this->y($y1), $this->x($x2) - 1, $this->y($y2) - 1, $this->c($hex, $alpha));
    }

    public function ellipse(float $cx, float $cy, float $w, float $h, string $hex, float $alpha = 0.0): void
    {
        imagefilledellipse($this->img, $this->x($cx), $this->y($cy), $this->d($w), $this->d($h), $this->c($hex, $alpha));
    }

    public function circle(float $cx, float $cy, float $r, string $hex, float $alpha = 0.0): void
    {
        $this->ellipse($cx, $cy, $r * 2, $r * 2, $hex, $alpha);
    }

    public function roundRect(float $x1, float $y1, float $x2, float $y2, float $r, string $hex, float $alpha = 0.0): void
    {
        $r = min($r, ($x2 - $x1) / 2, ($y2 - $y1) / 2);
        if ($alpha > 0.0) {
            // Overlapping parts would add up the transparency, so draw a polygon instead.
            $this->poly($this->roundRectPoints($x1, $y1, $x2, $y2, $r), $hex, $alpha);

            return;
        }
        $this->rect($x1 + $r, $y1, $x2 - $r, $y2, $hex);
        $this->rect($x1, $y1 + $r, $x2, $y2 - $r, $hex);
        $this->circle($x1 + $r, $y1 + $r, $r, $hex);
        $this->circle($x2 - $r, $y1 + $r, $r, $hex);
        $this->circle($x1 + $r, $y2 - $r, $r, $hex);
        $this->circle($x2 - $r, $y2 - $r, $r, $hex);
    }

    /**
     * @return list<array{0: float, 1: float}>
     */
    public function roundRectPoints(float $x1, float $y1, float $x2, float $y2, float $r): array
    {
        $pts = [];
        $corners = [[$x2 - $r, $y1 + $r, -90], [$x2 - $r, $y2 - $r, 0], [$x1 + $r, $y2 - $r, 90], [$x1 + $r, $y1 + $r, 180]];
        foreach ($corners as [$cx, $cy, $start]) {
            for ($a = 0; $a <= 90; $a += 10) {
                $rad = deg2rad($start + $a);
                $pts[] = [$cx + cos($rad) * $r, $cy + sin($rad) * $r];
            }
        }

        return $pts;
    }

    /**
     * @param list<array{0: float, 1: float}> $points
     */
    public function poly(array $points, string $hex, float $alpha = 0.0): void
    {
        $flat = [];
        foreach ($points as [$px, $py]) {
            $flat[] = $this->x($px);
            $flat[] = $this->y($py);
        }
        if (PHP_VERSION_ID >= 80000) {
            imagefilledpolygon($this->img, $flat, $this->c($hex, $alpha));
        } else {
            imagefilledpolygon($this->img, $flat, \count($points), $this->c($hex, $alpha));
        }
    }

    /**
     * Thick line with round caps.
     */
    public function line(float $x1, float $y1, float $x2, float $y2, float $thick, string $hex, float $alpha = 0.0): void
    {
        $len = sqrt(($x2 - $x1) ** 2 + ($y2 - $y1) ** 2);
        if ($len <= 0.0) {
            return;
        }
        $nx = -($y2 - $y1) / $len * $thick / 2;
        $ny = ($x2 - $x1) / $len * $thick / 2;
        $this->poly([[$x1 + $nx, $y1 + $ny], [$x2 + $nx, $y2 + $ny], [$x2 - $nx, $y2 - $ny], [$x1 - $nx, $y1 - $ny]], $hex, $alpha);
        if ($alpha <= 0.0) {
            $this->circle($x1, $y1, $thick / 2, $hex);
            $this->circle($x2, $y2, $thick / 2, $hex);
        }
    }

    /**
     * Elliptic arc as a ring segment (angles in degrees, 0 = right, clockwise).
     */
    public function arc(float $cx, float $cy, float $rx, float $ry, float $from, float $to, float $thick, string $hex, float $alpha = 0.0): void
    {
        $outer = [];
        $inner = [];
        $steps = max(8, (int) abs($to - $from) / 4);
        for ($i = 0; $i <= $steps; ++$i) {
            $a = deg2rad($from + ($to - $from) * $i / $steps);
            $outer[] = [$cx + cos($a) * ($rx + $thick / 2), $cy + sin($a) * ($ry + $thick / 2)];
            $inner[] = [$cx + cos($a) * ($rx - $thick / 2), $cy + sin($a) * ($ry - $thick / 2)];
        }
        $this->poly(array_merge($outer, array_reverse($inner)), $hex, $alpha);
        if ($alpha <= 0.0) {
            $a1 = deg2rad($from);
            $a2 = deg2rad($to);
            $this->circle($cx + cos($a1) * $rx, $cy + sin($a1) * $ry, $thick / 2, $hex);
            $this->circle($cx + cos($a2) * $rx, $cy + sin($a2) * $ry, $thick / 2, $hex);
        }
    }

    /**
     * Pointed leaf (lens shape) from a base point in a direction (degrees, 0 = right, -90 = up).
     */
    public function leaf(float $bx, float $by, float $length, float $width, float $angle, string $hex, bool $vein = true): void
    {
        $a = deg2rad($angle);
        $dx = cos($a);
        $dy = sin($a);
        $px = -$dy;
        $py = $dx;
        $left = [];
        $right = [];
        $steps = 24;
        for ($i = 0; $i <= $steps; ++$i) {
            $t = $i / $steps;
            $w = sin($t * M_PI) * $width / 2;
            $cx = $bx + $dx * $length * $t;
            $cy = $by + $dy * $length * $t;
            $left[] = [$cx + $px * $w, $cy + $py * $w];
            $right[] = [$cx - $px * $w, $cy - $py * $w];
        }
        $this->poly(array_merge($left, array_reverse($right)), $hex);
        // darker half for depth
        $this->poly(array_merge([[$bx, $by]], array_reverse($right), [[$bx + $dx * $length, $by + $dy * $length]]), self::tint($hex, -0.12));
        if ($vein) {
            $this->line($bx, $by, $bx + $dx * $length * 0.85, $by + $dy * $length * 0.85, max(2.0, $width * 0.05), self::tint($hex, 0.25));
        }
    }

    /**
     * Polygon rotated around a centre (angle in degrees).
     *
     * @param list<array{0: float, 1: float}> $points
     */
    public function rotPoly(array $points, float $cx, float $cy, float $angle, string $hex, float $alpha = 0.0): void
    {
        $this->poly(self::rotate($points, $cx, $cy, $angle), $hex, $alpha);
    }

    /**
     * @param list<array{0: float, 1: float}> $points
     *
     * @return list<array{0: float, 1: float}>
     */
    public static function rotate(array $points, float $cx, float $cy, float $angle): array
    {
        $a = deg2rad($angle);
        $out = [];
        foreach ($points as [$px, $py]) {
            $dx = $px - $cx;
            $dy = $py - $cy;
            $out[] = [$cx + $dx * cos($a) - $dy * sin($a), $cy + $dx * sin($a) + $dy * cos($a)];
        }

        return $out;
    }

    /**
     * Soft shadow on the floor.
     */
    public function shadow(float $cx, float $cy, float $w, float $h, float $strength = 1.0): void
    {
        for ($i = 0; $i < 28; ++$i) {
            $f = 1.0 - $i / 28;
            $this->ellipse($cx, $cy, $w * (0.5 + 0.5 * $f), $h * (0.5 + 0.5 * $f), '000000', 1.0 - 0.011 * $strength);
        }
    }

    /**
     * Soft glow (light source).
     */
    public function glow(float $cx, float $cy, float $r, string $hex, float $strength = 1.0): void
    {
        for ($i = 0; $i < 16; ++$i) {
            $f = 1.0 - $i / 16;
            $this->circle($cx, $cy, $r * $f, $hex, 1.0 - 0.05 * $strength);
        }
    }

    /**
     * Product card background: gradient, light backdrop circle and floor line.
     */
    public function productBackground(string $top, string $bottom, string $backdrop): void
    {
        $this->verticalGradient($top, $bottom);
        for ($i = 0; $i < 12; ++$i) {
            $this->circle(600, 580, 470 - $i * 14, $backdrop, 0.93);
        }
    }

    /**
     * @param int<0, 100> $quality
     */
    public function save(string $file, int $quality = 84): void
    {
        $out = imagecreatetruecolor($this->width, $this->height);
        if ($out === false) {
            throw new RuntimeException('imagecreatetruecolor failed');
        }
        imagecopyresampled($out, $this->img, 0, 0, 0, 0, $this->width, $this->height, $this->width * self::SS, $this->height * self::SS);
        imageinterlace($out, true);
        if (!imagejpeg($out, $file, $quality)) {
            throw new RuntimeException('Could not write ' . $file);
        }
        imagedestroy($out);
        imagedestroy($this->img);
    }
}

/*
 * Palette
 */
const TERRACOTTA = 'D9785B';
const MUSTARD = 'E3B04B';
const TEAL = '3E8C84';
const NAVY = '2F4858';
const SAGE = '8FAE8B';
const CREAM = 'F4EEE4';
const CHARCOAL = '3B3F45';
const WOOD = 'C49A6C';
const ROSE = 'D8A7A0';
const SLATE = '6C8EAD';
const STEEL = 'B8C0C8';
const LEAF = '5E9A62';

/**
 * Backgrounds per category: top, bottom, backdrop circle
 */
const BACKGROUNDS = [
    'kitchen' => ['F8EDE3', 'EFDCCB', 'FFFFFF'],
    'living' => ['EEF1EA', 'DEE5D9', 'FFFFFF'],
    'office' => ['ECEFF4', 'DCE2EA', 'FFFFFF'],
    'garden' => ['EAF3EA', 'D7E8D8', 'FFFFFF'],
    'leisure' => ['F6F0E4', 'E9DFCB', 'FFFFFF'],
];

/*
 * Motifs. Coordinates refer to a 1200 x 1200 canvas, the floor is at about y = 930.
 */

function kettle(DemoPainter $p): void
{
    $p->shadow(600, 935, 620, 90);
    $body = MUSTARD;
    // handle
    $p->arc(600, 640, 190, 220, 200, 340, 34, CHARCOAL);
    // spout
    $p->poly([[770, 690], [910, 560], [950, 585], [800, 800]], DemoPainter::tint($body, -0.08));
    $p->ellipse(930, 572, 52, 30, DemoPainter::tint($body, -0.3));
    // body
    $p->poly([[380, 900], [420, 560], [780, 560], [820, 900]], $body);
    $p->ellipse(600, 560, 360, 70, $body);
    // shading
    $p->poly([[700, 900], [730, 570], [780, 560], [820, 900]], DemoPainter::tint($body, -0.1));
    $p->poly([[450, 860], [478, 600], [505, 600], [480, 860]], DemoPainter::tint($body, 0.35));
    $p->roundRect(370, 870, 830, 925, 20, DemoPainter::tint($body, -0.18));
    // lid
    $p->ellipse(600, 556, 300, 52, DemoPainter::tint($body, -0.15));
    $p->ellipse(600, 548, 250, 40, DemoPainter::tint($body, 0.1));
    $p->roundRect(570, 490, 630, 545, 14, CHARCOAL);
}

function mug(DemoPainter $p, float $cx, float $base, float $scale, string $col): void
{
    $w = 260 * $scale;
    $h = 300 * $scale;
    $top = $base - $h;
    // handle
    $p->arc($cx + $w / 2 + 10 * $scale, $top + $h * 0.48, 70 * $scale, 85 * $scale, -80, 80, 30 * $scale, DemoPainter::tint($col, -0.12));
    $p->rect($cx - $w / 2, $top, $cx + $w / 2, $base, $col);
    $p->ellipse($cx, $base, $w, 50 * $scale, $col);
    $p->rect($cx + $w * 0.22, $top, $cx + $w / 2, $base, DemoPainter::tint($col, -0.1));
    $p->ellipse($cx + $w * 0.36, $base, $w * 0.28, 50 * $scale * 0.9, DemoPainter::tint($col, -0.1));
    $p->rect($cx - $w * 0.36, $top + 30 * $scale, $cx - $w * 0.28, $base - 20 * $scale, DemoPainter::tint($col, 0.3));
    // glaze band
    $p->rect($cx - $w / 2, $top, $cx + $w / 2, $top + 46 * $scale, DemoPainter::tint($col, 0.55));
    $p->ellipse($cx, $top, $w, 56 * $scale, DemoPainter::tint($col, 0.55));
    $p->ellipse($cx, $top, $w - 26 * $scale, 40 * $scale, '5A3B2A');
    $p->ellipse($cx, $top + 4 * $scale, $w - 60 * $scale, 24 * $scale, '6E4A35');
}

function mugs(DemoPainter $p): void
{
    $p->shadow(470, 925, 380, 70);
    $p->shadow(760, 935, 360, 66);
    mug($p, 450, 900, 1.15, TEAL);
    mug($p, 760, 920, 0.95, ROSE);
}

function cuttingBoard(DemoPainter $p): void
{
    $p->shadow(600, 930, 760, 80);
    $wood = WOOD;
    // board, slightly tilted, standing
    $board = DemoPainter::rotate($p->roundRectPoints(330, 330, 870, 910, 70), 600, 620, -6);
    $p->poly($board, $wood);
    $handle = DemoPainter::rotate($p->roundRectPoints(520, 210, 680, 360, 40), 600, 620, -6);
    $p->poly($handle, $wood);
    [$hx, $hy] = DemoPainter::rotate([[600, 270]], 600, 620, -6)[0];
    $p->ellipse($hx, $hy, 70, 46, BACKGROUNDS['kitchen'][0]);
    // grain
    for ($i = 0; $i < 6; ++$i) {
        $x = 400 + $i * 80;
        $pts = DemoPainter::rotate([[$x, 420], [$x + 12, 420], [$x + 30 + ($i % 2) * 20, 860], [$x + 18 + ($i % 2) * 20, 860]], 600, 620, -6);
        $p->poly($pts, DemoPainter::tint($wood, $i % 2 ? -0.08 : 0.12));
    }
    // edge
    $edge = DemoPainter::rotate([[860, 360], [878, 360], [878, 880], [860, 900]], 600, 620, -6);
    $p->poly($edge, DemoPainter::tint($wood, -0.22));
    // lemon and herbs in front
    $p->shadow(820, 935, 230, 40);
    $p->circle(820, 860, 85, 'F2D35B');
    $p->circle(820, 860, 70, 'F8E79A');
    for ($i = 0; $i < 8; ++$i) {
        $a = deg2rad($i * 45 + 22);
        $p->line(820, 860, 820 + cos($a) * 62, 860 + sin($a) * 62, 5, 'F2D35B');
    }
    $p->leaf(380, 910, 170, 60, -60, LEAF);
    $p->leaf(390, 912, 150, 54, -100, DemoPainter::tint(LEAF, 0.1));
}

function pan(DemoPainter $p): void
{
    $p->shadow(560, 900, 760, 160);
    // handle
    $p->poly([[820, 690], [1110, 600], [1130, 650], [840, 745]], CHARCOAL);
    $p->ellipse(1110, 625, 70, 56, CHARCOAL);
    $p->ellipse(1110, 624, 28, 20, BACKGROUNDS['kitchen'][1]);
    // body (seen from above at an angle)
    $p->ellipse(540, 740, 640, 330, DemoPainter::tint(CHARCOAL, -0.2));
    $p->ellipse(540, 720, 640, 320, CHARCOAL);
    $p->ellipse(540, 728, 560, 260, DemoPainter::tint(CHARCOAL, 0.12));
    $p->ellipse(540, 740, 520, 228, DemoPainter::tint(CHARCOAL, 0.2));
    // vegetables
    $p->circle(470, 720, 58, 'E06A4E');
    $p->circle(470, 720, 44, 'EA8B71');
    $p->circle(600, 770, 52, 'E06A4E');
    $p->circle(600, 770, 38, 'EA8B71');
    $p->leaf(560, 700, 110, 46, -20, LEAF);
    $p->leaf(640, 690, 90, 40, 30, DemoPainter::tint(LEAF, 0.1));
    $p->ellipse(420, 650, 140, 22, 'FFFFFF', 0.75);
}

function jar(DemoPainter $p): void
{
    $p->shadow(600, 930, 520, 80);
    // contents: layered pasta / lentils
    $p->roundRect(400, 440, 800, 910, 50, 'E9F1F2', 0.35);
    $p->rect(420, 640, 780, 900, MUSTARD);
    $p->rect(420, 760, 780, 900, TERRACOTTA);
    $p->rect(420, 840, 780, 900, '9C6B4B');
    for ($i = 0; $i < 9; ++$i) {
        $p->ellipse(450 + $i * 40, 650 + ($i % 2) * 14, 40, 20, DemoPainter::tint(MUSTARD, -0.1));
        $p->circle(445 + $i * 40, 772 + ($i % 3) * 10, 12, DemoPainter::tint(TERRACOTTA, -0.12));
    }
    // glass
    $p->roundRect(400, 440, 800, 910, 50, 'FFFFFF', 0.82);
    $p->rect(440, 480, 470, 870, 'FFFFFF', 0.45);
    $p->rect(740, 500, 760, 880, 'FFFFFF', 0.7);
    // lid
    $p->roundRect(390, 370, 810, 450, 18, WOOD);
    $p->rect(390, 425, 810, 450, DemoPainter::tint(WOOD, -0.15));
    $p->rect(430, 385, 770, 395, DemoPainter::tint(WOOD, 0.2));
}

function cushion(DemoPainter $p, string $col): void
{
    $p->shadow(600, 930, 780, 90);
    $pts = [];
    // puffy square: slightly concave edges, round corners
    $n = 40;
    $edges = [[[300, 330], [900, 330]], [[900, 330], [900, 900]], [[900, 900], [300, 900]], [[300, 900], [300, 330]]];
    foreach ($edges as [[$x1, $y1], [$x2, $y2]]) {
        for ($i = 0; $i < $n; ++$i) {
            $t = $i / $n;
            $x = $x1 + ($x2 - $x1) * $t;
            $y = $y1 + ($y2 - $y1) * $t;
            $bulge = sin($t * M_PI) * 28;
            $mx = (600 - $x);
            $my = (615 - $y);
            $len = sqrt($mx * $mx + $my * $my) ?: 1.0;
            $pts[] = [$x + $mx / $len * $bulge, $y + $my / $len * $bulge];
        }
    }
    // puffy look: inset copies of the outline, lighter towards the upper left
    $p->poly($pts, DemoPainter::tint($col, -0.18));
    for ($k = 0; $k < 12; ++$k) {
        $f = 0.97 - $k * 0.075;
        $cx = 600 - $k * 6;
        $cy = 615 - $k * 7;
        $layer = [];
        foreach ($pts as [$x, $y]) {
            $layer[] = [$cx + ($x - 600) * $f, $cy + ($y - 615) * $f];
        }
        $p->poly($layer, DemoPainter::tint($col, -0.06 + $k * 0.018));
    }
    $inner = [];
    foreach ($pts as [$x, $y]) {
        $inner[] = [600 + ($x - 600) * 0.97, 615 + ($y - 615) * 0.97];
    }
    $p->circle(560, 565, 22, DemoPainter::tint($col, -0.12));
    $p->circle(557, 561, 13, DemoPainter::tint($col, 0.1));
    // stitched border
    for ($i = 0; $i < \count($inner); $i += 2) {
        [$x, $y] = $inner[$i];
        $p->circle(600 + ($x - 600) * 0.93, 615 + ($y - 615) * 0.93, 3.5, DemoPainter::tint($col, 0.35));
    }
}

function floorLamp(DemoPainter $p): void
{
    $p->shadow(600, 935, 520, 70);
    $p->glow(600, 360, 330, 'FFE7A8', 0.8);
    // tripod
    $p->line(600, 560, 430, 930, 18, WOOD);
    $p->line(600, 560, 770, 930, 18, WOOD);
    $p->line(600, 560, 610, 930, 18, DemoPainter::tint(WOOD, -0.15));
    $p->line(600, 330, 600, 600, 16, CHARCOAL);
    // shade
    $p->poly([[470, 200], [730, 200], [820, 420], [380, 420]], CREAM);
    $p->poly([[640, 200], [730, 200], [820, 420], [700, 420]], DemoPainter::tint(CREAM, -0.08));
    $p->ellipse(600, 420, 440, 46, DemoPainter::tint(CREAM, -0.15));
    $p->ellipse(600, 424, 380, 30, 'FFF3C4');
    $p->rect(380, 410, 820, 418, TERRACOTTA);
}

function vase(DemoPainter $p): void
{
    $p->shadow(600, 930, 440, 70);
    // stems and leaves
    $p->line(600, 520, 520, 190, 8, LEAF);
    $p->line(600, 520, 690, 230, 8, LEAF);
    $p->line(600, 520, 600, 150, 8, LEAF);
    $p->leaf(560, 360, 150, 54, -150, LEAF);
    $p->leaf(650, 330, 160, 54, -30, DemoPainter::tint(LEAF, 0.1));
    $p->leaf(600, 260, 130, 46, -120, DemoPainter::tint(LEAF, -0.05));
    // blossoms
    foreach ([[520, 190, ROSE], [690, 230, MUSTARD], [600, 150, 'F2F0EB']] as [$x, $y, $col]) {
        for ($i = 0; $i < 6; ++$i) {
            $a = deg2rad($i * 60);
            $p->circle($x + cos($a) * 30, $y + sin($a) * 30, 28, $col);
        }
        $p->circle($x, $y, 22, DemoPainter::tint($col, -0.3));
    }
    // vase body
    $col = SLATE;
    $p->rect(545, 470, 655, 560, $col);
    $p->ellipse(600, 470, 150, 34, DemoPainter::tint($col, -0.2));
    $p->ellipse(600, 470, 120, 22, DemoPainter::tint($col, -0.45));
    $p->ellipse(600, 740, 380, 380, $col);
    $p->rect(470, 760, 730, 905, $col);
    $p->ellipse(600, 905, 260, 40, $col);
    $p->ellipse(680, 760, 200, 330, DemoPainter::tint($col, -0.1));
    $p->rect(680, 760, 730, 900, DemoPainter::tint($col, -0.1));
    $p->ellipse(530, 690, 70, 180, DemoPainter::tint($col, 0.3));
    // band
    $p->rect(420, 760, 780, 790, DemoPainter::tint($col, 0.45));
}

function wallClock(DemoPainter $p): void
{
    $p->shadow(615, 640, 720, 720, 0.6);
    $p->circle(600, 600, 340, WOOD);
    $p->circle(600, 600, 300, CREAM);
    $p->circle(600, 600, 300, 'FFFFFF', 0.6);
    for ($i = 0; $i < 12; ++$i) {
        $a = deg2rad($i * 30 - 90);
        $len = $i % 3 === 0 ? 50 : 26;
        $p->line(600 + cos($a) * 270, 600 + sin($a) * 270, 600 + cos($a) * (270 - $len), 600 + sin($a) * (270 - $len), $i % 3 === 0 ? 14 : 8, CHARCOAL);
    }
    // hands at 10:10
    $p->line(600, 600, 600 + cos(deg2rad(-150)) * 150, 600 + sin(deg2rad(-150)) * 150, 18, CHARCOAL);
    $p->line(600, 600, 600 + cos(deg2rad(-30)) * 220, 600 + sin(deg2rad(-30)) * 220, 12, CHARCOAL);
    $p->line(600, 600, 600 + cos(deg2rad(110)) * 240, 600 + sin(deg2rad(110)) * 240, 5, TERRACOTTA);
    $p->circle(600, 600, 20, TERRACOTTA);
    $p->arc(600, 600, 320, 320, 200, 250, 10, DemoPainter::tint(WOOD, 0.3));
}

function blanket(DemoPainter $p): void
{
    $p->shadow(600, 930, 820, 90);
    $cols = [TEAL, MUSTARD, ROSE];
    $y = 900;
    foreach ($cols as $i => $col) {
        $h = 150;
        $x1 = 300 + $i * 25;
        $x2 = 900 - $i * 15;
        $p->roundRect($x1, $y - $h, $x2, $y, 60, $col);
        $p->rect($x1 + 60, $y - 34, $x2 - 40, $y - 22, DemoPainter::tint($col, -0.15));
        // check pattern
        for ($k = 0; $k < 6; ++$k) {
            $p->rect($x1 + 70 + $k * 90, $y - $h + 8, $x1 + 88 + $k * 90, $y - 8, DemoPainter::tint($col, 0.2));
        }
        $p->rect($x1 + 30, $y - $h * 0.55, $x2 - 20, $y - $h * 0.55 + 16, DemoPainter::tint($col, 0.2));
        $p->ellipse($x2 - 30, $y - $h / 2, 70, $h, DemoPainter::tint($col, -0.12));
        // fringe
        for ($k = 0; $k < 6; ++$k) {
            $p->line($x1 + 4, $y - $h + 30 + $k * 18, $x1 - 26, $y - $h + 36 + $k * 18, 5, DemoPainter::tint($col, -0.05));
        }
        $y -= $h + 4;
    }
}

function notebook(DemoPainter $p): void
{
    $p->shadow(615, 930, 720, 80);
    // book lying at a slight angle (front view standing)
    $p->roundRect(380, 250, 840, 910, 22, 'F2EEE6');
    $p->rect(820, 270, 846, 890, 'E4DED2');
    $p->roundRect(360, 240, 820, 900, 22, NAVY);
    $p->rect(360, 240, 400, 900, DemoPainter::tint(NAVY, -0.2));
    // elastic band
    $p->rect(730, 240, 752, 900, CHARCOAL);
    // ribbon
    $p->poly([[560, 900], [590, 900], [590, 990], [575, 970], [560, 990]], TERRACOTTA);
    // embossed shape (abstract, no text)
    $p->circle(580, 500, 70, DemoPainter::tint(NAVY, 0.12));
    $p->circle(580, 500, 46, NAVY);
    // pencil
    $p->line(880, 380, 1000, 840, 30, MUSTARD);
    $p->poly([[985, 845], [1015, 837], [1010, 900]], 'E8C9A0');
    $p->poly([[1000, 880], [1010, 878], [1010, 900]], CHARCOAL);
    $p->line(868, 335, 880, 380, 30, ROSE);
}

function deskLamp(DemoPainter $p): void
{
    $p->shadow(560, 935, 480, 70);
    $p->glow(800, 520, 280, 'FFE7A8', 0.9);
    $col = TERRACOTTA;
    $p->ellipse(520, 905, 320, 70, DemoPainter::tint($col, -0.2));
    $p->ellipse(520, 892, 320, 70, $col);
    $p->line(520, 880, 420, 540, 22, CHARCOAL);
    $p->line(420, 540, 700, 330, 22, CHARCOAL);
    $p->circle(420, 540, 26, DemoPainter::tint($col, -0.1));
    $p->circle(520, 880, 24, DemoPainter::tint($col, -0.1));
    // shade (rotated cone)
    $shade = [[640, 300], [740, 300], [840, 470], [560, 470]];
    $p->rotPoly($shade, 700, 380, 35, $col);
    $p->rotPoly([[560, 470], [840, 470], [840, 490], [560, 490]], 700, 380, 35, DemoPainter::tint($col, -0.2));
    $p->rotPoly([[580, 480], [820, 480], [800, 505], [600, 505]], 700, 380, 35, 'FFF3C4');
    $p->circle(700, 330, 28, DemoPainter::tint($col, -0.1));
}

function penHolder(DemoPainter $p): void
{
    $p->shadow(600, 930, 520, 80);
    $pencils = [[-30, MUSTARD], [-12, TEAL], [5, ROSE], [20, SLATE], [34, LEAF]];
    foreach ($pencils as $i => [$ang, $col]) {
        $bx = 520 + $i * 40;
        $len = 420 + ($i % 2) * 60;
        $a = deg2rad($ang - 90);
        $tx = $bx + cos($a) * $len;
        $ty = 700 + sin($a) * $len;
        $p->line($bx, 700, $tx, $ty, 30, $col);
        $tip = [[$tx - 15 * cos($a + M_PI / 2), $ty - 15 * sin($a + M_PI / 2)], [$tx + 15 * cos($a + M_PI / 2), $ty + 15 * sin($a + M_PI / 2)], [$tx + cos($a) * 55, $ty + sin($a) * 55]];
        $p->poly($tip, 'E8C9A0');
        $p->circle($tx + cos($a) * 48, $ty + sin($a) * 48, 7, DemoPainter::tint($col, -0.3));
    }
    $col = 'E7E2D8';
    $p->rect(420, 560, 780, 905, $col);
    $p->ellipse(600, 905, 360, 60, $col);
    $p->ellipse(600, 560, 360, 60, DemoPainter::tint($col, -0.25));
    $p->ellipse(600, 560, 330, 44, DemoPainter::tint($col, -0.4));
    $p->rect(690, 560, 780, 905, DemoPainter::tint($col, -0.08));
    $p->rect(450, 600, 475, 880, 'FFFFFF', 0.4);
    $p->rect(420, 760, 780, 790, WOOD);
}

function tray(DemoPainter $p): void
{
    $p->shadow(600, 930, 820, 90);
    foreach ([[880, SLATE], [640, DemoPainter::tint(SLATE, 0.2)]] as [$base, $col]) {
        // papers
        $p->poly([[360, $base - 150], [800, $base - 175], [820, $base - 20], [380, $base - 20]], 'FBFAF7');
        $p->poly([[380, $base - 135], [830, $base - 140], [840, $base - 20], [390, $base - 20]], 'F1EEE7');
        for ($k = 0; $k < 3; ++$k) {
            $p->rect(430, $base - 110 + $k * 26, 700 - $k * 60, $base - 100 + $k * 26, 'D9D4CA');
        }
        // tray
        $p->poly([[300, $base - 110], [900, $base - 110], [870, $base], [330, $base]], $col);
        $p->poly([[300, $base - 110], [900, $base - 110], [895, $base - 92], [305, $base - 92]], DemoPainter::tint($col, 0.25));
        $p->roundRect(560, $base - 80, 640, $base - 58, 10, DemoPainter::tint($col, -0.3));
    }
    $p->line(340, 880, 340, 640, 14, CHARCOAL);
    $p->line(860, 880, 860, 640, 14, CHARCOAL);
}

function laptopStand(DemoPainter $p): void
{
    $p->shadow(600, 935, 820, 80);
    // stand
    $p->poly([[330, 920], [380, 920], [600, 700], [560, 700]], STEEL);
    $p->poly([[820, 920], [870, 920], [650, 700], [610, 700]], DemoPainter::tint(STEEL, -0.15));
    // laptop base on the stand (inclined)
    $p->poly([[300, 720], [900, 640], [910, 660], [310, 742]], DemoPainter::tint(CHARCOAL, 0.3));
    // screen
    $p->poly([[310, 722], [380, 260], [960, 200], [900, 642]], CHARCOAL);
    $p->poly([[340, 700], [404, 290], [928, 236], [874, 628]], '6FA3B5');
    $p->poly([[340, 700], [404, 290], [700, 260], [560, 670]], DemoPainter::tint('6FA3B5', 0.15));
    // abstract window shapes on the screen (no text)
    $p->poly([[440, 360], [640, 340], [630, 420], [430, 440]], 'FFFFFF', 0.35);
    $p->poly([[660, 338], [880, 316], [866, 420], [650, 440]], 'FFFFFF', 0.55);
    $p->poly([[420, 470], [860, 430], [840, 590], [400, 630]], 'FFFFFF', 0.7);
    // plant
    $p->roundRect(860, 820, 980, 925, 20, TERRACOTTA);
    $p->leaf(920, 820, 130, 50, -110, LEAF);
    $p->leaf(920, 820, 120, 46, -60, DemoPainter::tint(LEAF, 0.1));
}

function wateringCan(DemoPainter $p): void
{
    $p->shadow(600, 930, 760, 90);
    $col = TEAL;
    // spout
    $p->poly([[740, 760], [1000, 420], [1030, 440], [770, 820]], DemoPainter::tint($col, -0.12));
    $p->rotPoly([[985, 380], [1065, 380], [1055, 450], [995, 450]], 1025, 415, 35, DemoPainter::tint($col, -0.25));
    // handle
    $p->arc(560, 520, 200, 140, 180, 360, 34, DemoPainter::tint($col, -0.18));
    // body
    $p->roundRect(340, 520, 790, 910, 60, $col);
    $p->rect(650, 540, 790, 890, DemoPainter::tint($col, -0.1));
    $p->rect(390, 560, 420, 870, DemoPainter::tint($col, 0.3));
    $p->ellipse(565, 522, 450, 60, DemoPainter::tint($col, -0.25));
    $p->rect(340, 830, 790, 850, DemoPainter::tint($col, 0.15));
    // drops
    foreach ([[1080, 520], [1110, 580], [1060, 600]] as [$x, $y]) {
        $p->ellipse($x, $y, 18, 30, '9FD0E0');
    }
}

function plantPot(DemoPainter $p): void
{
    $p->shadow(600, 930, 560, 80);
    // leaves
    $leaves = [[-120, 330, 120], [-95, 300, 110], [-70, 320, 120], [-45, 280, 100], [-150, 260, 100], [-30, 230, 90], [-160, 220, 90], [-105, 240, 100]];
    foreach ($leaves as $i => [$ang, $len, $w]) {
        $p->leaf(600, 560, $len, $w, $ang, $i % 2 ? LEAF : DemoPainter::tint(LEAF, 0.15));
    }
    // pot
    $col = TERRACOTTA;
    $p->poly([[440, 600], [760, 600], [720, 910], [480, 910]], $col);
    $p->poly([[640, 600], [760, 600], [720, 910], [640, 910]], DemoPainter::tint($col, -0.12));
    $p->roundRect(410, 540, 790, 620, 12, DemoPainter::tint($col, 0.1));
    $p->rect(410, 600, 790, 620, DemoPainter::tint($col, -0.18));
    $p->rect(470, 640, 495, 890, DemoPainter::tint($col, 0.25));
}

function trowel(DemoPainter $p): void
{
    $p->shadow(600, 920, 760, 80);
    $ang = -35;
    // blade
    $blade = [];
    for ($i = 0; $i <= 24; ++$i) {
        $t = $i / 24;
        $blade[] = [600 + 360 * $t, 600 - sin($t * M_PI * 0.95 + 0.15) * 120];
    }
    for ($i = 24; $i >= 0; --$i) {
        $t = $i / 24;
        $blade[] = [600 + 360 * $t, 600 + sin($t * M_PI * 0.95 + 0.15) * 120];
    }
    $p->rotPoly($blade, 600, 600, $ang, STEEL);
    $half = array_slice($blade, 25);
    $half[] = [600, 600];
    $p->rotPoly(array_merge([[600, 600], [960, 600]], array_reverse($half)), 600, 600, $ang, DemoPainter::tint(STEEL, -0.15));
    $p->rotPoly([[620, 596], [920, 596], [920, 604], [620, 604]], 600, 600, $ang, DemoPainter::tint(STEEL, 0.4));
    // shaft and handle
    $p->rotPoly([[520, 590], [610, 590], [610, 610], [520, 610]], 600, 600, $ang, CHARCOAL);
    $p->rotPoly($p->roundRectPoints(220, 560, 540, 640, 40), 600, 600, $ang, WOOD);
    $p->rotPoly([[260, 585], [500, 585], [500, 595], [260, 595]], 600, 600, $ang, DemoPainter::tint(WOOD, 0.25));
    [$hx, $hy] = DemoPainter::rotate([[262, 600]], 600, 600, $ang)[0];
    $p->circle($hx, $hy, 14, DemoPainter::tint(WOOD, -0.3));
}

function birdhouse(DemoPainter $p): void
{
    $p->shadow(600, 935, 360, 60);
    $p->rect(580, 760, 620, 930, DemoPainter::tint(WOOD, -0.2));
    $col = SAGE;
    $p->poly([[420, 420], [600, 250], [780, 420], [780, 780], [420, 780]], $col);
    $p->poly([[600, 250], [780, 420], [780, 780], [680, 780], [680, 330]], DemoPainter::tint($col, -0.12));
    // roof
    $p->poly([[370, 450], [600, 220], [620, 250], [400, 470]], TERRACOTTA);
    $p->poly([[600, 220], [830, 450], [800, 470], [580, 250]], DemoPainter::tint(TERRACOTTA, -0.15));
    $p->circle(600, 520, 62, CHARCOAL);
    $p->circle(600, 520, 50, '2A2D31');
    $p->line(600, 640, 600, 690, 16, WOOD);
    $p->rect(420, 760, 780, 790, DemoPainter::tint($col, -0.25));
    // leaves around the post
    $p->leaf(600, 900, 120, 46, -140, LEAF);
    $p->leaf(600, 900, 120, 46, -40, DemoPainter::tint(LEAF, 0.12));
}

function lantern(DemoPainter $p): void
{
    $p->shadow(600, 935, 420, 60);
    $p->glow(600, 640, 300, 'FFE3A0', 1.0);
    $col = CHARCOAL;
    // handle
    $p->arc(600, 300, 90, 90, 180, 360, 16, $col);
    // cap with solar panel
    $p->poly([[440, 380], [760, 380], [700, 300], [500, 300]], $col);
    $p->poly([[480, 368], [720, 368], [676, 312], [524, 312]], '2D4A72');
    for ($k = 1; $k < 4; ++$k) {
        $p->line(480 + $k * 60, 368, 524 + $k * 38, 312, 3, '5378A8');
    }
    $p->rect(430, 380, 770, 410, DemoPainter::tint($col, 0.15));
    // glass with light
    $p->rect(470, 410, 730, 860, 'FFF1C9');
    $p->ellipse(600, 640, 150, 260, 'FFFFFF', 0.25);
    $p->rect(470, 410, 492, 860, $col);
    $p->rect(708, 410, 730, 860, $col);
    $p->rect(589, 410, 611, 860, $col, 0.3);
    $p->rect(430, 860, 770, 920, $col);
}

function bottle(DemoPainter $p): void
{
    $p->shadow(600, 935, 360, 60);
    $col = TEAL;
    $p->roundRect(470, 380, 730, 925, 70, $col);
    $p->rect(640, 420, 730, 890, DemoPainter::tint($col, -0.12));
    $p->rect(500, 440, 530, 860, DemoPainter::tint($col, 0.3));
    $p->roundRect(520, 300, 680, 400, 20, STEEL);
    $p->roundRect(530, 220, 670, 310, 30, CHARCOAL);
    $p->arc(600, 230, 40, 40, 180, 360, 14, CHARCOAL);
    $p->rect(470, 600, 730, 680, DemoPainter::tint($col, 0.45));
    // second bottle
    $p->shadow(820, 935, 250, 44);
    $p->roundRect(750, 560, 890, 925, 46, MUSTARD);
    $p->rect(840, 580, 890, 900, DemoPainter::tint(MUSTARD, -0.12));
    $p->roundRect(770, 500, 870, 570, 16, CHARCOAL);
}

function backpack(DemoPainter $p): void
{
    $p->shadow(600, 935, 600, 80);
    $col = TERRACOTTA;
    $p->arc(600, 300, 90, 70, 180, 360, 26, CHARCOAL);
    $p->roundRect(380, 290, 820, 920, 110, $col);
    $p->rect(720, 330, 820, 880, DemoPainter::tint($col, -0.1));
    // flap
    $p->roundRect(380, 290, 820, 520, 110, DemoPainter::tint($col, -0.12));
    $p->rect(380, 400, 820, 520, DemoPainter::tint($col, -0.12));
    $p->rect(560, 480, 640, 600, CHARCOAL);
    $p->roundRect(572, 560, 628, 610, 8, STEEL);
    // front pocket
    $p->roundRect(440, 660, 760, 880, 50, DemoPainter::tint($col, 0.12));
    $p->rect(460, 700, 740, 712, DemoPainter::tint($col, -0.1));
    // side straps
    $p->rect(350, 560, 382, 860, CHARCOAL);
    $p->rect(818, 560, 850, 860, CHARCOAL);
}

function yogaMat(DemoPainter $p): void
{
    $p->shadow(600, 935, 820, 90);
    $col = SAGE;
    // rolled mat lying, seen from the side
    $p->rect(330, 560, 830, 900, $col);
    $p->rect(330, 560, 830, 600, DemoPainter::tint($col, 0.2));
    $p->rect(330, 840, 830, 900, DemoPainter::tint($col, -0.15));
    $p->circle(830, 730, 170, DemoPainter::tint($col, -0.1));
    for ($r = 150; $r > 10; $r -= 24) {
        $p->circle(830, 730, $r, $r % 48 === 6 ? DemoPainter::tint($col, 0.15) : DemoPainter::tint($col, -0.05));
    }
    $p->circle(330, 730, 170, $col);
    // straps
    foreach ([450, 700] as $x) {
        $p->rect($x, 556, $x + 40, 904, CHARCOAL);
    }
}

function binoculars(DemoPainter $p): void
{
    $p->shadow(600, 930, 700, 80);
    $col = CHARCOAL;
    foreach ([420, 780] as $x) {
        $p->roundRect($x - 130, 420, $x + 130, 860, 60, $col);
        $p->rect($x - 110, 520, $x + 110, 760, DemoPainter::tint($col, 0.15));
        for ($k = 0; $k < 6; ++$k) {
            $p->rect($x - 110, 530 + $k * 40, $x + 110, 542 + $k * 40, DemoPainter::tint($col, -0.1));
        }
        $p->circle($x, 860, 130, DemoPainter::tint($col, -0.2));
        $p->circle($x, 860, 105, '4F7F99');
        $p->circle($x, 860, 80, '6FA3B5');
        $p->circle($x - 30, 830, 26, 'FFFFFF', 0.4);
    }
    $p->roundRect(520, 470, 680, 560, 30, DemoPainter::tint($col, 0.25));
    $p->circle(600, 515, 36, MUSTARD);
    $p->arc(600, 360, 300, 110, 180, 360, 12, TERRACOTTA);
}

/*
 * Premium articles (free gifts from a basket value)
 */

function coasters(DemoPainter $p): void
{
    $cork = 'C8A27A';
    // stack of three coasters on the left
    $p->shadow(470, 925, 520, 80);
    for ($k = 0; $k < 3; ++$k) {
        $y = 880 - $k * 46;
        $p->ellipse(470, $y + 22, 440, 150, DemoPainter::tint($cork, -0.25));
        $p->rect(250, $y - 2, 690, $y + 22, DemoPainter::tint($cork, -0.18));
        $p->ellipse(470, $y, 440, 150, $cork);
    }
    // cork grain on the top coaster (fixed pattern, no random numbers)
    for ($i = 0; $i < 36; ++$i) {
        $a = deg2rad($i * 47);
        $r = 30 + ($i * 37) % 170;
        $p->ellipse(470 + cos($a) * $r, 788 + sin($a) * $r * 0.32, 10 + ($i % 3) * 4, 6 + ($i % 2) * 3, DemoPainter::tint($cork, $i % 2 ? -0.2 : 0.18));
    }
    $p->ellipse(470, 788, 300, 96, DemoPainter::tint($cork, 0.08), 0.6);
    // fourth coaster standing on its edge on the right, with a glass on the stack
    $p->shadow(860, 935, 300, 60);
    $p->ellipse(860, 700, 300, 440, DemoPainter::tint($cork, -0.22));
    $p->ellipse(845, 700, 300, 440, $cork);
    for ($i = 0; $i < 24; ++$i) {
        $a = deg2rad($i * 61);
        $r = 20 + ($i * 29) % 120;
        $p->ellipse(845 + cos($a) * $r * 0.68, 700 + sin($a) * $r, 8 + ($i % 3) * 3, 10 + ($i % 2) * 4, DemoPainter::tint($cork, $i % 2 ? -0.2 : 0.18));
    }
    $p->ellipse(845, 700, 230, 350, DemoPainter::tint($cork, -0.08), 0.7);
    // glass with water on the stack
    $p->rect(390, 560, 550, 790, 'E9F1F2', 0.35);
    $p->rect(395, 640, 545, 785, '9FD0E0', 0.45);
    $p->ellipse(470, 790, 160, 34, 'E9F1F2', 0.35);
    $p->ellipse(470, 560, 160, 34, 'FFFFFF', 0.5);
    $p->rect(410, 580, 428, 770, 'FFFFFF', 0.4);
}

function toteBag(DemoPainter $p): void
{
    $p->shadow(600, 935, 640, 80);
    $col = 'EDE4D3';
    // handles
    $p->arc(510, 400, 80, 190, 180, 360, 26, DemoPainter::tint($col, -0.2));
    $p->arc(690, 400, 80, 190, 180, 360, 26, DemoPainter::tint($col, -0.12));
    // bag body, slightly wider at the bottom
    $p->poly([[360, 400], [840, 400], [870, 920], [330, 920]], $col);
    $p->poly([[700, 400], [840, 400], [870, 920], [740, 920]], DemoPainter::tint($col, -0.07));
    $p->rect(360, 400, 840, 430, DemoPainter::tint($col, -0.12));
    // woven band and seams
    $p->poly([[346, 640], [854, 640], [858, 700], [342, 700]], SAGE);
    $p->poly([[344, 660], [856, 660], [857, 676], [343, 676]], DemoPainter::tint(SAGE, 0.25));
    for ($k = 0; $k < 14; ++$k) {
        $p->rect(375 + $k * 34, 892, 393 + $k * 34, 898, DemoPainter::tint($col, -0.22));
    }
    // fold
    $p->poly([[560, 430], [580, 430], [600, 920], [575, 920]], DemoPainter::tint($col, -0.05));
    // leaves peeking out
    $p->leaf(470, 410, 150, 54, -110, LEAF);
    $p->leaf(500, 410, 130, 48, -70, DemoPainter::tint(LEAF, 0.12));
    $p->circle(650, 380, 52, MUSTARD);
    $p->circle(650, 380, 38, DemoPainter::tint(MUSTARD, 0.25));
}

function picnicBlanket(DemoPainter $p): void
{
    $p->shadow(600, 935, 860, 90);
    $col = TERRACOTTA;
    // rolled blanket lying, seen from the side
    $p->circle(300, 730, 170, DemoPainter::tint($col, -0.08));
    $p->rect(300, 560, 820, 900, $col);
    for ($k = 0; $k < 6; ++$k) {
        $p->rect(320 + $k * 86, 560, 362 + $k * 86, 900, CREAM, 0.35);
    }
    foreach ([600, 680, 760, 840] as $y) {
        $p->rect(300, $y, 820, $y + 34, CREAM, 0.35);
    }
    $p->rect(300, 860, 820, 900, DemoPainter::tint($col, -0.3), 0.6);
    // end face with the rolled-up layers, each layer slightly off centre
    $p->circle(820, 730, 170, DemoPainter::tint($col, -0.12));
    for ($k = 0; $k < 7; ++$k) {
        $r = 152 - $k * 21;
        $p->circle(820 - $k * 3, 730 + $k * 2, $r, $k % 2 ? DemoPainter::tint($col, -0.04) : DemoPainter::tint(CREAM, -0.05));
    }
    // carrying strap with handle
    foreach ([420, 660] as $x) {
        $p->rect($x, 556, $x + 44, 904, CHARCOAL);
        $p->roundRect($x - 6, 720, $x + 50, 760, 8, STEEL);
    }
    $p->arc(564, 556, 142, 140, 180, 360, 24, CHARCOAL);
}

/*
 * Banners 1920 x 640 (shopping world, blog)
 */
function bannerHome(DemoPainter $p): void
{
    $p->verticalGradient('F6E9DB', 'EAD3BE');
    $p->setTransform(0, 0, 1);
    $p->circle(1500, 120, 420, 'F3C9A9', 0.3);
    $p->circle(260, 640, 380, 'D9E3D4', 0.2);
    $p->circle(980, -60, 260, 'FFFFFF', 0.5);
    // shelf
    $p->rect(560, 520, 1800, 548, WOOD);
    $p->rect(560, 548, 1800, 560, DemoPainter::tint(WOOD, -0.25));
    $p->resetTransform();
    $p->setTransform(560, 215, 0.33);
    plantPot($p);
    $p->setTransform(830, 210, 0.33);
    vase($p);
    $p->setTransform(1110, 215, 0.33);
    mugs($p);
    $p->setTransform(1380, 210, 0.33);
    kettle($p);
    $p->setTransform(1530, 70, 0.28);
    wallClock($p);
    $p->resetTransform();
    // leaves growing in from the bottom left corner
    foreach ([[-80, 520, 150], [-60, 480, 140], [-40, 430, 130], [-100, 380, 120], [-20, 360, 110], [-120, 300, 100]] as $i => [$ang, $len, $w]) {
        $p->leaf(180 + $i * 30, 680, $len, $w, $ang, $i % 2 ? LEAF : DemoPainter::tint(LEAF, 0.15));
    }
}

function bannerGarden(DemoPainter $p): void
{
    $p->verticalGradient('E3EFF2', 'F4F0E6');
    $p->circle(1560, 150, 90, 'F7D774');
    $p->glow(1560, 150, 220, 'FFF0B8', 0.6);
    $p->ellipse(420, 640, 1400, 560, 'C9DDC4');
    $p->ellipse(1560, 660, 1300, 520, 'BBD5B6');
    $p->ellipse(960, 960, 2800, 900, '9EC499');
    $p->setTransform(380, 150, 0.4);
    plantPot($p);
    $p->setTransform(760, 150, 0.4);
    wateringCan($p);
    $p->setTransform(1180, 150, 0.4);
    birdhouse($p);
    $p->resetTransform();
}

/*
 * Image list: file name => [background, motif]
 *
 * @var array<string, array{0: string, 1: callable(DemoPainter): void}>
 */
$products = [
    'nuevo5-demo-wasserkessel' => ['kitchen', 'kettle'],
    'nuevo5-demo-keramikbecher' => ['kitchen', 'mugs'],
    'nuevo5-demo-schneidebrett' => ['kitchen', 'cuttingBoard'],
    'nuevo5-demo-pfanne' => ['kitchen', 'pan'],
    'nuevo5-demo-vorratsglas' => ['kitchen', 'jar'],
    'nuevo5-demo-kissen-sand' => ['living', static function (DemoPainter $p): void { cushion($p, 'D9C7A7'); }],
    'nuevo5-demo-kissen-salbei' => ['living', static function (DemoPainter $p): void { cushion($p, '9DB49A'); }],
    'nuevo5-demo-kissen-taubenblau' => ['living', static function (DemoPainter $p): void { cushion($p, '7E98B8'); }],
    'nuevo5-demo-stehleuchte' => ['living', 'floorLamp'],
    'nuevo5-demo-vase' => ['living', 'vase'],
    'nuevo5-demo-wanduhr' => ['living', 'wallClock'],
    'nuevo5-demo-wolldecke' => ['living', 'blanket'],
    'nuevo5-demo-notizbuch' => ['office', 'notebook'],
    'nuevo5-demo-schreibtischleuchte' => ['office', 'deskLamp'],
    'nuevo5-demo-stiftehalter' => ['office', 'penHolder'],
    'nuevo5-demo-ablage' => ['office', 'tray'],
    'nuevo5-demo-laptopstaender' => ['office', 'laptopStand'],
    'nuevo5-demo-giesskanne' => ['garden', 'wateringCan'],
    'nuevo5-demo-pflanztopf' => ['garden', 'plantPot'],
    'nuevo5-demo-pflanzschaufel' => ['garden', 'trowel'],
    'nuevo5-demo-vogelhaus' => ['garden', 'birdhouse'],
    'nuevo5-demo-solarlaterne' => ['garden', 'lantern'],
    'nuevo5-demo-trinkflasche' => ['leisure', 'bottle'],
    'nuevo5-demo-rucksack' => ['leisure', 'backpack'],
    'nuevo5-demo-yogamatte' => ['leisure', 'yogaMat'],
    'nuevo5-demo-fernglas' => ['leisure', 'binoculars'],
    'nuevo5-demo-praemie-untersetzer' => ['kitchen', 'coasters'],
    'nuevo5-demo-praemie-baumwollbeutel' => ['leisure', 'toteBag'],
    'nuevo5-demo-praemie-picknickdecke' => ['garden', 'picnicBlanket'],
];

$only = $argv[2] ?? null;
$total = 0;
foreach ($products as $name => [$bg, $motif]) {
    if ($only !== null && strpos($name, $only) === false) {
        continue;
    }
    $p = new DemoPainter(1200, 1200);
    [$top, $bottom, $backdrop] = BACKGROUNDS[$bg];
    $p->productBackground($top, $bottom, $backdrop);
    $motif($p);
    $file = $target . '/' . $name . '.jpg';
    $p->save($file);
    $total += (int) filesize($file);
    echo $file, PHP_EOL;
}

$banners = [
    'nuevo5-demo-banner-startseite' => 'bannerHome',
    'nuevo5-demo-banner-garten' => 'bannerGarden',
];
foreach ($banners as $name => $motif) {
    if ($only !== null && strpos($name, $only) === false) {
        continue;
    }
    $p = new DemoPainter(1920, 640);
    $motif($p);
    $file = $target . '/' . $name . '.jpg';
    $p->save($file, 82);
    $total += (int) filesize($file);
    echo $file, PHP_EOL;
}

printf("%.2f MB written\n", $total / 1048576);
