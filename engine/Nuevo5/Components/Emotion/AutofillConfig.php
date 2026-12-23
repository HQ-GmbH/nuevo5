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

namespace Nuevo5\Components\Emotion;

use JsonException;

/**
 * Settings "fill free areas with articles" of a shopping world ("s_emotion.autofill").
 *
 * The only place that knows the stored form. Reading is tolerant: text that cannot be read or of another version counts
 * as "off"; values outside the limits are corrected. validate() checks input strictly.
 *
 * @phpstan-type Tile array{cols: int, rows: int}
 * @phpstan-type Source array{type: 'stream', streamId: int}|array{type: 'category', categoryId: int|null, sortingId: int|null}
 */
final class AutofillConfig
{
    public const VERSION = 1;

    /**
     * Views of a shopping world; the index is the number of the device in "s_emotion.device"
     */
    public const VIEWS = ['xl', 'l', 'm', 's', 'xs'];

    public const MAX_ROWS = 50;
    public const MAX_TILE_ROWS = 12;
    public const MAX_SOURCES = 5;

    /**
     * Articles of one part (first view or "load more")
     */
    public const MAX_PER_PART = 100;

    /**
     * Articles of all parts together
     */
    public const MAX_TOTAL = 500;
    public const MAX_PAGE = 50;

    private const DEFAULT_ROWS = 8;
    private const DEFAULT_TILE_ROWS = 2;
    private const DEFAULT_COLS = ['xl' => 1, 'l' => 1, 'm' => 2, 's' => 2, 'xs' => self::ALL_COLS];

    /**
     * More columns than a shopping world has; the grid shortens the tile to its own columns
     */
    private const ALL_COLS = 100;
    private const FLAGS = ['active', 'onlyAvailable', 'imageOnly', 'noBorder', 'loadMore'];

    /**
     * @param array<string, Tile> $tiles
     * @param list<Source>        $sources
     */
    private function __construct(
        public readonly bool $active,
        public readonly int $rows,
        public readonly array $tiles,
        public readonly array $sources,
        public readonly bool $onlyAvailable,
        public readonly bool $imageOnly,
        public readonly bool $noBorder,
        public readonly bool $loadMore,
    ) {
    }

    /**
     * Null if nothing is stored, the text cannot be read or has another version.
     */
    public static function fromJson(?string $json): ?self
    {
        if ($json === null || $json === '') {
            return null;
        }
        try {
            $data = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!\is_array($data) || ($data['version'] ?? null) !== self::VERSION) {
            return null;
        }

        return self::fromArray($data);
    }

    /**
     * Missing or unusable values get their default. Input of a user has to pass validate() before.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $tiles = [];
        foreach (self::VIEWS as $view) {
            $tile = \is_array($data['tiles'] ?? null) ? ($data['tiles'][$view] ?? null) : null;
            $tiles[$view] = [
                'cols' => self::limit(\is_array($tile) ? ($tile['cols'] ?? null) : null, self::ALL_COLS, self::DEFAULT_COLS[$view]),
                'rows' => self::limit(\is_array($tile) ? ($tile['rows'] ?? null) : null, self::MAX_TILE_ROWS, self::DEFAULT_TILE_ROWS),
            ];
        }

        $sources = [];
        foreach (\is_array($data['sources'] ?? null) ? $data['sources'] : [] as $source) {
            $source = \is_array($source) ? self::source($source) : null;
            if ($source !== null && \count($sources) < self::MAX_SOURCES) {
                $sources[] = $source;
            }
        }

        return new self(
            ($data['active'] ?? false) === true,
            self::limit($data['rows'] ?? null, self::MAX_ROWS, self::DEFAULT_ROWS),
            $tiles,
            $sources,
            ($data['onlyAvailable'] ?? false) === true,
            ($data['imageOnly'] ?? false) === true,
            ($data['noBorder'] ?? false) === true,
            ($data['loadMore'] ?? false) === true
        );
    }

    /**
     * Settings of a shopping world without own ones, for its columns and grid mode.
     */
    public static function defaults(int $cols, string $mode): self
    {
        $tiles = [];
        foreach (self::DEFAULT_COLS as $view => $tileCols) {
            $tiles[$view] = ['cols' => min($tileCols, max(1, $cols)), 'rows' => $mode === 'rows' ? 1 : self::DEFAULT_TILE_ROWS];
        }

        return self::fromArray(['tiles' => $tiles, 'onlyAvailable' => true]);
    }

    /**
     * Stored form, without spaces: usage checks search for texts like "streamId":12.
     */
    public function toJson(): string
    {
        return json_encode(['version' => self::VERSION] + $this->toArray(), \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{active: bool, rows: int, tiles: array<string, Tile>, sources: list<Source>, onlyAvailable: bool, imageOnly: bool, noBorder: bool, loadMore: bool}
     */
    public function toArray(): array
    {
        return [
            'active' => $this->active,
            'rows' => $this->rows,
            'tiles' => $this->tiles,
            'sources' => $this->sources,
            'onlyAvailable' => $this->onlyAvailable,
            'imageOnly' => $this->imageOnly,
            'noBorder' => $this->noBorder,
            'loadMore' => $this->loadMore,
        ];
    }

    /**
     * Whether free areas are filled at all.
     */
    public function active(): bool
    {
        return $this->active && $this->sources !== [];
    }

    /**
     * Checks a complete object (all fields except "version") against the grid of the shopping world. Whether streams,
     * categories and sortings exist is checked by AutofillReferences, after this returned no errors.
     *
     * @param list<int> $devices       numbers of the active devices
     * @param bool      $hasCategories whether categories are assigned to the shopping world (source without own category)
     *
     * @return list<array{field: string, code: string}>
     */
    public static function validate(mixed $input, int $cols, string $mode, array $devices, bool $hasCategories, string $field = 'autofill'): array
    {
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            return [['field' => $field, 'code' => 'type']];
        }
        $known = [...self::FLAGS, 'rows', 'tiles', 'sources'];
        $errors = self::fieldErrors($input, $known, $field);
        foreach (self::FLAGS as $flag) {
            if (\array_key_exists($flag, $input) && !\is_bool($input[$flag])) {
                $errors[] = ['field' => $field . '.' . $flag, 'code' => 'type'];
            }
        }
        if (\array_key_exists('rows', $input)) {
            $errors = [...$errors, ...self::numberErrors($input['rows'], self::MAX_ROWS, $field . '.rows')];
        }
        if (\array_key_exists('tiles', $input)) {
            $errors = [...$errors, ...self::tileErrors($input['tiles'], $cols, $mode, $field . '.tiles')];
        }
        if (\array_key_exists('sources', $input)) {
            $errors = [...$errors, ...self::sourceErrors($input['sources'], ($input['active'] ?? null) === true, $hasCategories, $field . '.sources')];
        }
        if (($input['active'] ?? null) === true && $mode === 'masonry') {
            $errors[] = ['field' => $field . '.active', 'code' => 'unsupported'];
        }
        if ($errors === []) {
            $config = self::fromArray($input);
            if (AutofillLayout::fromConfig($config, $cols, $mode, $devices)->countSlots() > self::MAX_PER_PART) {
                $errors[] = ['field' => $field . '.rows', 'code' => 'max'];
            }
        }

        return $errors;
    }

    /**
     * @param array<mixed> $source
     *
     * @return Source|null
     */
    private static function source(array $source): ?array
    {
        $type = $source['type'] ?? null;
        if ($type === 'stream') {
            return self::isId($source['streamId'] ?? null) ? ['type' => 'stream', 'streamId' => $source['streamId']] : null;
        }
        $categoryId = $source['categoryId'] ?? null;
        if ($type !== 'category' || ($categoryId !== null && !self::isId($categoryId))) {
            return null;
        }
        $sortingId = $source['sortingId'] ?? null;

        return ['type' => 'category', 'categoryId' => $categoryId, 'sortingId' => self::isId($sortingId) ? $sortingId : null];
    }

    /**
     * @phpstan-assert-if-true int<1, max> $value
     */
    private static function isId(mixed $value): bool
    {
        return \is_int($value) && $value > 0;
    }

    private static function limit(mixed $value, int $max, int $default): int
    {
        return \is_int($value) ? max(1, min($max, $value)) : $default;
    }

    /**
     * @param array<mixed> $input
     * @param list<string> $known
     *
     * @return list<array{field: string, code: string}>
     */
    private static function fieldErrors(array $input, array $known, string $field): array
    {
        $errors = [];
        foreach (array_keys($input) as $name) {
            if (!\in_array($name, $known, true)) {
                $errors[] = ['field' => $field . '.' . $name, 'code' => 'unknown'];
            }
        }
        foreach ($known as $name) {
            if (!\array_key_exists($name, $input)) {
                $errors[] = ['field' => $field . '.' . $name, 'code' => 'required'];
            }
        }

        return $errors;
    }

    /**
     * @return list<array{field: string, code: string}>
     */
    private static function numberErrors(mixed $value, int $max, string $field): array
    {
        if (!\is_int($value)) {
            return [['field' => $field, 'code' => 'type']];
        }
        if ($value < 1) {
            return [['field' => $field, 'code' => 'min']];
        }

        return $value > $max ? [['field' => $field, 'code' => 'max']] : [];
    }

    /**
     * @return list<array{field: string, code: string}>
     */
    private static function tileErrors(mixed $tiles, int $cols, string $mode, string $field): array
    {
        if (!\is_array($tiles)) {
            return [['field' => $field, 'code' => 'type']];
        }
        $errors = self::fieldErrors($tiles, self::VIEWS, $field);
        foreach (self::VIEWS as $view) {
            if (!\array_key_exists($view, $tiles)) {
                continue;
            }
            $name = $field . '.' . $view;
            if (!\is_array($tiles[$view])) {
                $errors[] = ['field' => $name, 'code' => 'type'];
                continue;
            }
            $errors = [...$errors, ...self::fieldErrors($tiles[$view], ['cols', 'rows'], $name)];
            if (\array_key_exists('cols', $tiles[$view])) {
                $errors = [...$errors, ...self::numberErrors($tiles[$view]['cols'], max(1, $cols), $name . '.cols')];
            }
            if (\array_key_exists('rows', $tiles[$view])) {
                $errors = [...$errors, ...self::numberErrors($tiles[$view]['rows'], $mode === 'rows' ? 1 : self::MAX_TILE_ROWS, $name . '.rows')];
            }
        }

        return $errors;
    }

    /**
     * @return list<array{field: string, code: string}>
     */
    private static function sourceErrors(mixed $sources, bool $active, bool $hasCategories, string $field): array
    {
        if (!\is_array($sources) || !array_is_list($sources)) {
            return [['field' => $field, 'code' => 'type']];
        }
        if ($sources === []) {
            return $active ? [['field' => $field, 'code' => 'required']] : [];
        }
        if (\count($sources) > self::MAX_SOURCES) {
            return [['field' => $field, 'code' => 'too_many']];
        }

        $errors = [];
        $seen = [];
        foreach ($sources as $index => $source) {
            $name = $field . '.' . $index;
            if (!\is_array($source)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
                continue;
            }
            $type = $source['type'] ?? null;
            if ($type !== 'stream' && $type !== 'category') {
                $errors[] = ['field' => $name . '.type', 'code' => $type === null ? 'required' : 'option'];
                continue;
            }
            $idField = $type === 'stream' ? 'streamId' : 'categoryId';
            $found = self::fieldErrors($source, $type === 'stream' ? ['type', 'streamId'] : ['type', 'categoryId', 'sortingId'], $name);
            foreach ($type === 'stream' ? ['streamId'] : ['categoryId', 'sortingId'] as $reference) {
                $value = $source[$reference] ?? null;
                if (\array_key_exists($reference, $source) && !self::isId($value) && ($value !== null || $reference === 'streamId')) {
                    $found[] = ['field' => $name . '.' . $reference, 'code' => 'type'];
                }
            }
            if ($found === []) {
                $key = $type . ':' . ($source[$idField] ?? '');
                if (isset($seen[$key])) {
                    $found[] = ['field' => $name . '.' . $idField, 'code' => 'duplicate'];
                }
                $seen[$key] = true;
                if ($active && $type === 'category' && $source['categoryId'] === null && !$hasCategories) {
                    $found[] = ['field' => $name . '.categoryId', 'code' => 'required'];
                }
            }
            $errors = [...$errors, ...$found];
        }

        return $errors;
    }
}
