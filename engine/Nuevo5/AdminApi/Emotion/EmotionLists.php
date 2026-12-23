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

namespace Nuevo5\AdminApi\Emotion;

/**
 * Rules for the rows of the fields that store a list: clickable areas of a banner, pictures of a banner slider and
 * manufacturers; also for the links of banners. What a stored row contains already stays valid. Without database.
 *
 * @phpstan-type Rows array<array-key, mixed>
 */
final class EmotionLists
{
    /**
     * Blanks as the new backend counts them (\s in JavaScript)
     */
    private const BLANK = '\s\x{00a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}\x{feff}';

    /**
     * Areas: links the shop can write, and numbers, because its template calculates with them.
     *
     * @param Rows $rows
     * @param Rows $before
     *
     * @return list<array{field: string, code: string}> "field": "0.link"
     */
    public static function areas(array $rows, array $before): array
    {
        $links = [];
        $numbers = [];
        $known = [];
        foreach ($before as $row) {
            $known[] = self::text(self::cell($row, 'resizerIndex'));
            $links[] = self::cell($row, 'link');
            foreach (['x', 'y', 'width', 'height'] as $name) {
                $numbers[$name][] = self::cell($row, $name);
            }
        }
        $errors = [];
        foreach ($rows as $index => $row) {
            $link = self::cell($row, 'link');
            // The number tells a copied area from the one it was made of
            if (!\in_array($link, $links, true) || !\in_array(self::text(self::cell($row, 'resizerIndex')), $known, true)) {
                $code = $link === null || \is_scalar($link) ? self::linkProblem(self::text($link)) : 'type';
                if ($code !== null) {
                    $errors[] = ['field' => $index . '.link', 'code' => $code];
                }
            }
            foreach (['x', 'y', 'width', 'height'] as $name) {
                $number = self::cell($row, $name);
                if (!is_numeric($number) && !\in_array($number, $numbers[$name] ?? [], true)) {
                    $errors[] = ['field' => $index . '.' . $name, 'code' => $number === null ? 'required' : 'type'];
                }
            }
        }

        return $errors;
    }

    /**
     * Mistake in the link of an area, null if there is none. This and the next two have the same rules as bannerAreas.ts
     * and bannerLinks.ts of the new backend; both sides are tested with admin-app/tests/fixtures/shared/emotion-links.json.
     */
    public static function linkProblem(string $link): ?string
    {
        if (preg_match('/^[' . self::BLANK . ']*$/Du', $link) === 1) {
            return 'required';
        }
        $isPage = preg_match('~^(?:/|shopware\.php)~i', $link) === 1;
        $isExternal = preg_match('~^(?:https?://|mailto:)~i', $link) === 1;
        // Browsers ignore spaces and control characters in front of and inside a scheme
        $isOther = !$isPage && !$isExternal && preg_match('~^(?:[a-z][a-z0-9+.-]*:|://)~i', (string) preg_replace('/[\x00-\x20]/', '', $link)) === 1;

        // Characters no address and no order number has
        return $isOther
            || preg_match('/["<>\\\\]|^[' . self::BLANK . ']|[' . self::BLANK . ']$/Du', $link) === 1
            || (($isPage || $isExternal) && preg_match('/[' . self::BLANK . ']/u', $link) === 1)
            || str_starts_with($link, '//')
            || preg_match('~^(?:https?://|mailto:)$~Di', $link) === 1
            ? 'format' : null;
    }

    /**
     * Whether a whole banner can have this link: as an area, but the shop knows no order numbers here. A banner needs none.
     */
    public static function isBannerLink(string $link): bool
    {
        return $link === '' || (self::linkProblem($link) === null && preg_match('~^(?:/|shopware\.php|https?://|mailto:)~i', $link) === 1);
    }

    /**
     * Whether a picture of a slider can have this link: the shop puts its address in front of everything but http(s), in
     * small letters. A picture needs none.
     */
    public static function isSlideLink(string $link): bool
    {
        return $link === '' || (self::linkProblem($link) === null && preg_match('~^(?:/|https?://)~', $link) === 1);
    }

    /**
     * Pictures: each needs a medium. The shop shows the one with "mediaId", the backend the one with "path", so both must
     * mean the same.
     *
     * @param Rows               $rows
     * @param Rows               $before
     * @param array<int, string> $paths  stored paths of the media that exist, by id
     *
     * @return list<array{field: string, code: string}>
     */
    public static function slides(array $rows, array $before, array $paths): array
    {
        $errors = [];
        $newLinks = self::newSlideLinks($rows, $before);
        foreach ($rows as $index => $row) {
            $link = $newLinks[$index] ?? '';
            if (!\is_scalar($link) || !self::isSlideLink((string) $link)) {
                $errors[] = ['field' => $index . '.link', 'code' => \is_scalar($link) ? 'format' : 'type'];
            }
            $path = self::cell($row, 'path');
            $id = self::cell($row, 'mediaId');
            if (self::isStoredSlide($row, $before)) {
                continue;
            }
            [$field, $code] = match (true) {
                $path === null, $path === '' => ['path', 'required'],
                !\is_string($path) => ['path', 'type'],
                $id === null, $id === '' => ['mediaId', 'required'],
                self::id($id) === null => ['mediaId', 'type'],
                ($paths[self::id($id)] ?? null) !== $path => ['path', 'not_found'],
                default => [null, ''],
            };
            if ($field !== null) {
                $errors[] = ['field' => $index . '.' . $field, 'code' => $code];
            }
        }

        return $errors;
    }

    /**
     * Whether a row before has the picture of this one, whatever else changed.
     *
     * @param Rows $before
     */
    public static function isStoredSlide(mixed $row, array $before): bool
    {
        foreach ($before as $stored) {
            if (self::cell($stored, 'path') === self::cell($row, 'path') && self::cell($stored, 'mediaId') === self::cell($row, 'mediaId')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ids in a column of the rows that no row before has. Rows without a valid one are errors.
     *
     * @param Rows $rows
     * @param Rows $before
     *
     * @return array{ids: array<array-key, int>, errors: list<array{field: string, code: string}>} "ids" by index of the row
     */
    public static function newIds(array $rows, array $before, string $name): array
    {
        $known = array_map(static fn (mixed $row): mixed => self::cell($row, $name), $before);
        $ids = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $value = self::cell($row, $name);
            if (\in_array($value, $known, true)) {
                continue;
            }
            $id = self::id($value);
            if ($id !== null) {
                $ids[$index] = $id;
            } else {
                $errors[] = ['field' => $index . '.' . $name, 'code' => $value === null || $value === '' ? 'required' : 'type'];
            }
        }

        return ['ids' => $ids, 'errors' => $errors];
    }

    /**
     * Positive whole number; old rows and other clients have it as text.
     */
    public static function id(mixed $value): ?int
    {
        return (\is_int($value) || \is_string($value)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) === 1 ? (int) $value : null;
    }

    /**
     * Links of the pictures that were not stored before, by index of the row. Rows have no number of their own: each stored
     * link counts for one row, first for the one with the same picture, then for any other, as pictures can be exchanged.
     *
     * @param Rows $rows
     * @param Rows $before
     *
     * @return array<array-key, mixed>
     */
    private static function newSlideLinks(array $rows, array $before): array
    {
        $links = array_filter(array_map(static fn (mixed $row): mixed => self::cell($row, 'link'), $rows), static fn (mixed $link): bool => $link !== null && $link !== '');
        foreach ([true, false] as $samePicture) {
            foreach ($links as $index => $link) {
                foreach ($before as $key => $stored) {
                    if (self::cell($stored, 'link') === $link && (!$samePicture || self::isStoredSlide($rows[$index], [$stored]))) {
                        unset($links[$index], $before[$key]);
                        break;
                    }
                }
            }
        }

        return $links;
    }

    private static function cell(mixed $row, string $name): mixed
    {
        return \is_array($row) ? $row[$name] ?? null : null;
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) || \is_int($value) || \is_float($value) ? (string) $value : '';
    }
}
