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

use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\Components\Emotion\AutofillConfig;
use Nuevo5\Components\Emotion\AutofillLayout;

/**
 * Request of the preview of automatically filled areas: a shopping world as the editor holds it, saved or not. Checks
 * without the database.
 *
 * @phpstan-import-type Area from \Nuevo5\Components\Emotion\AutofillLayout
 */
final class AutofillPreviewInput
{
    /**
     * As for saving a shopping world
     */
    public const MAX_ELEMENTS = 1000;
    public const MAX_NUMBERS = 1000;
    public const MAX_ROW = 1000;
    public const MAX_COLS = 12;
    public const MAX_CATEGORIES = 1000;

    private const MAX_NUMBER_LENGTH = 255;
    private const MAX_ID = 2147483647;

    private const FIELDS = ['cols', 'mode', 'devices', 'categoryIds', 'autofill', 'elements', 'articleNumbers', 'shopId', 'currencyId', 'customerGroupKey'];

    /**
     * Also the mode of old shopping worlds, which AutofillConfig rejects by itself
     */
    private const MODES = [...EmotionFormOptions::MODES, 'masonry'];

    private const AREA = ['startRow', 'startCol', 'endRow', 'endCol'];

    /**
     * @param list<int>                 $devices
     * @param list<int>                 $categoryIds
     * @param list<array<string, Area>> $elements       area per view in which the element is visible
     * @param list<string>              $articleNumbers articles of the elements
     */
    private function __construct(
        public readonly int $cols,
        public readonly string $mode,
        public readonly array $devices,
        public readonly array $categoryIds,
        public readonly AutofillConfig $config,
        public readonly array $elements,
        public readonly array $articleNumbers,
        public readonly mixed $shopId,
        public readonly mixed $currencyId,
        public readonly mixed $customerGroupKey,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function fromBody(array $body): self
    {
        $fields = new BodyFields($body, self::FIELDS);
        $cols = $fields->integer('cols', 1, self::MAX_COLS);
        $mode = $body['mode'] ?? null;
        if (!\in_array($mode, self::MODES, true)) {
            $fields->error('mode', $mode === null ? 'required' : 'option');
            $mode = EmotionFormOptions::MODES[0];
        }
        $devices = self::integers($fields, $body, 'devices', 0, \count(AutofillConfig::VIEWS) - 1, \count(AutofillConfig::VIEWS));
        if (($body['devices'] ?? null) === []) {
            $fields->error('devices', 'required');
        }
        $categoryIds = self::integers($fields, $body, 'categoryIds', 1, self::MAX_ID, self::MAX_CATEGORIES);
        $elements = [];
        foreach (self::entries($fields, $body, 'elements', self::MAX_ELEMENTS) as $index => $element) {
            $elements[] = self::areas($fields, $element, 'elements.' . $index);
        }
        $numbers = [];
        foreach (self::entries($fields, $body, 'articleNumbers', self::MAX_NUMBERS) as $index => $number) {
            if (!\is_string($number)) {
                $fields->error('articleNumbers.' . $index, 'type');
            } elseif (mb_strlen($number) > self::MAX_NUMBER_LENGTH) {
                $fields->error('articleNumbers.' . $index, 'length');
            } else {
                $numbers[$number] = $number;
            }
        }
        // The settings depend on the grid, so they are checked once the grid is right
        $settings = $body['autofill'] ?? null;
        $errors = match (true) {
            $settings === null => [['field' => 'autofill', 'code' => 'required']],
            $fields->errors() !== [] => [],
            default => AutofillConfig::validate($settings, $cols, $mode, $devices, $categoryIds !== []),
        };
        $fields->assertValid($errors);

        return new self($cols, $mode, $devices, $categoryIds, AutofillConfig::fromArray(\is_array($settings) ? $settings : []), $elements, array_values(array_map(strval(...), $numbers)), $body['shopId'] ?? null, $body['currencyId'] ?? null, $body['customerGroupKey'] ?? null);
    }

    public function namesStream(): bool
    {
        return \in_array('stream', array_column($this->config->sources, 'type'), true);
    }

    /**
     * A list that may be missing.
     *
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private static function entries(BodyFields $fields, array $body, string $field, int $max): array
    {
        $value = $body[$field] ?? [];
        if (!\is_array($value) || !array_is_list($value)) {
            $fields->error($field, 'type');

            return [];
        }
        if (\count($value) > $max) {
            $fields->error($field, 'too_many');

            return [];
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<int>
     */
    private static function integers(BodyFields $fields, array $body, string $field, int $min, int $maxValue, int $max): array
    {
        if (!\array_key_exists($field, $body)) {
            $fields->error($field, 'required');
        }
        $numbers = [];
        foreach (self::entries($fields, $body, $field, $max) as $index => $number) {
            $code = match (true) {
                !\is_int($number) => 'type',
                $number < $min || $number > $maxValue => 'option',
                isset($numbers[$number]) => 'duplicate',
                default => null,
            };
            if ($code !== null) {
                $fields->error($field . '.' . $index, $code);
            } elseif (\is_int($number)) {
                $numbers[$number] = $number;
            }
        }

        return array_values($numbers);
    }

    /**
     * Area per view in which the element is visible. A view that is not named is like the next narrower one, as in the
     * shop; without a narrower one the area is "position", and without "position" the element is not there.
     *
     * @return array<string, Area>
     */
    private static function areas(BodyFields $fields, mixed $element, string $field): array
    {
        if (!\is_array($element)) {
            $fields->error($field, 'type');

            return [];
        }
        foreach (array_diff(array_map(strval(...), array_keys($element)), ['position', 'viewports']) as $name) {
            $fields->error($field . '.' . $name, 'unknown');
        }
        $position = isset($element['position']) ? self::area($fields, $element['position'], $field . '.position', false) : null;
        $areas = [];
        $viewports = $element['viewports'] ?? [];
        if (!\is_array($viewports)) {
            $fields->error($field . '.viewports', 'type');

            return [];
        }
        foreach ($viewports as $view => $viewport) {
            $view = (string) $view;
            if (!\in_array($view, AutofillConfig::VIEWS, true)) {
                $fields->error($field . '.viewports.' . $view, 'unknown');
                continue;
            }
            $hidden = \is_array($viewport) && ($viewport['visible'] ?? null) === false;
            $areas[$view] = $hidden ? null : self::area($fields, $viewport, $field . '.viewports.' . $view, true);
        }

        return array_filter(AutofillLayout::allViews($areas, $position), static fn (?array $area): bool => $area !== null);
    }

    /**
     * Columns outside the grid are no error: old shopping worlds have such elements, and the shop cuts them off.
     *
     * @return Area|null null: not usable, the error is noted
     */
    private static function area(BodyFields $fields, mixed $value, string $field, bool $viewport): ?array
    {
        if (!\is_array($value)) {
            $fields->error($field, 'type');

            return null;
        }
        $names = $viewport ? [...self::AREA, 'visible'] : self::AREA;
        $row = new BodyFields($value, $names, $field . '.');
        $area = [
            'startRow' => $row->integer('startRow', 1, self::MAX_ROW),
            'startCol' => $row->integer('startCol', 1, self::MAX_ROW),
            'endRow' => $row->integer('endRow', 1, self::MAX_ROW),
            'endCol' => $row->integer('endCol', 1, self::MAX_ROW),
        ];
        if ($viewport) {
            $row->flag('visible');
        }
        foreach ($row->errors() as $error) {
            $fields->error($error['field'], $error['code']);
        }

        return $row->errors() === [] ? $area : null;
    }
}
