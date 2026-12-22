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

namespace Nuevo5\AdminApi\ProductExport;

use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Shopware_Controllers_Backend_MediaManager;

/**
 * Checks the fields of a product export that a client changes. Fields that are not sent and values that stay as they
 * are stored are left alone, so an incomplete request never clears a filter and old exports stay savable.
 *
 * @phpstan-type Values array{name?: string, active?: bool, fileName?: string, formatId?: int, encodingId?: int, interval?: int, shopId?: int|null, categoryId?: int|null, customerGroupId?: int|null, currencyId?: int|null, partnerId?: string, allVariants?: bool, activeOnly?: bool, withImageOnly?: bool, aboveMinStock?: bool, minStock?: int|null, minPrice?: float|null, limit?: int|null, ownFilter?: string|null, header?: string, body?: string, footer?: string, blockedCategoryIds?: list<int>, blockedManufacturerIds?: list<int>, blockedArticleIds?: list<int>}
 */
final class ExportInput
{
    /**
     * Intervals besides a number of seconds: the shop generates with every request, or only the cron job generates
     */
    public const LIVE = 0;
    public const CRON_ONLY = -1;

    private const MIN_SECONDS = 60;

    private const MAX_SECONDS = 31536000;

    private const MAX_SQL = 65535;

    private const MAX_TEMPLATE = 500000;

    private const MAX_RECORDS = 50000;

    /**
     * The shop puts a key of up to 32 characters in front of it
     */
    private const MAX_FILE_NAME = 200;

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $stored    null for a new product export
     * @param bool                      $mayUseSql privilege "sqli"
     *
     * @return array{values: Values, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, ?array $stored, bool $mayUseSql): array
    {
        foreach ($stored ?? [] as $name => $value) {
            // The stored filter is not in the answer without the privilege, so nothing may tell whether a guess is right
            if (\array_key_exists($name, $body) && $body[$name] === $value && ($mayUseSql || $name !== 'ownFilter')) {
                unset($body[$name]);
            }
        }
        if ($stored === null) {
            $body += ['name' => null, 'fileName' => null];
        }
        $fields = new BodyFields($body, [...array_keys(ExportDetails::FIELDS), ...array_keys(ExportDetails::LISTS)]);
        $values = [];
        foreach (array_keys($body) as $name) {
            switch ($name) {
                case 'name':
                    $values[$name] = $fields->text($name, 255);
                    break;
                case 'partnerId':
                    $values[$name] = $fields->optionalText($name, 255);
                    break;
                case 'fileName':
                    $values[$name] = $fields->text($name, self::MAX_FILE_NAME);
                    if ($values[$name] !== '' && !self::isFileName($values[$name])) {
                        $fields->error($name, 'file_name');
                    }
                    break;
                case 'header':
                case 'body':
                case 'footer':
                    // Spaces, tabs and line breaks are part of the file, so nothing is trimmed
                    $values[$name] = \is_string($body[$name]) ? $body[$name] : '';
                    if (!\is_string($body[$name])) {
                        $fields->error($name, $body[$name] === null ? 'required' : 'type');
                    } elseif (\strlen($body[$name]) > self::MAX_TEMPLATE) {
                        $fields->error($name, 'length');
                    }
                    break;
                case 'ownFilter':
                    if (!$mayUseSql) {
                        $fields->error($name, 'sql_privilege');
                        break;
                    }
                    $values[$name] = $fields->optionalText($name, self::MAX_SQL) ?: null;
                    break;
                case 'active':
                case 'allVariants':
                case 'activeOnly':
                case 'withImageOnly':
                case 'aboveMinStock':
                    $values[$name] = $fields->flag($name);
                    break;
                case 'formatId':
                case 'encodingId':
                    $values[$name] = \is_int($body[$name]) ? $body[$name] : 0;
                    if (!\in_array($body[$name], $name === 'formatId' ? [1, 2, 3, 4] : [1, 2], true)) {
                        $fields->error($name, 'option');
                    }
                    break;
                case 'interval':
                    $values[$name] = \in_array($body[$name], [self::LIVE, self::CRON_ONLY], true) ? $body[$name] : $fields->integer($name, self::MIN_SECONDS, self::MAX_SECONDS);
                    break;
                case 'shopId':
                case 'categoryId':
                case 'customerGroupId':
                case 'currencyId':
                    $values[$name] = $fields->id($name);
                    break;
                case 'minStock':
                case 'limit':
                    $values[$name] = $body[$name] === null ? null : $fields->integer($name, 1, 999999999);
                    break;
                case 'minPrice':
                    $values[$name] = $body[$name] === null ? null : $fields->decimal($name, 0.01, 99999999.0);
                    break;
                case 'blockedCategoryIds':
                case 'blockedManufacturerIds':
                case 'blockedArticleIds':
                    $values[$name] = self::ids($fields, $name, $body[$name]);
                    break;
            }
        }
        foreach ($values as $name => $value) {
            if (\is_string($value) && (!TranslationStore::isStorable($value) || str_contains($value, "\0"))) {
                $fields->error($name, 'characters');
            }
        }

        /** @var Values $checked the cases above set each field with its type */
        $checked = $values;

        return ['values' => $checked, 'errors' => $fields->errors()];
    }

    /**
     * The file is created in a directory of the shop and its name is the last part of an address.
     */
    private static function isFileName(string $name): bool
    {
        if (preg_match('~[/\\\\?#%\x00-\x1F\x7F]|^\.|\.\.~', $name) === 1 || preg_match('/\.(php\d*|phtml|phar|htaccess)(\.|$)/i', $name) === 1) {
            return false;
        }
        $extension = strtolower(pathinfo($name, \PATHINFO_EXTENSION));

        // The model would rename the file
        return $extension === '' || !\in_array($extension, Shopware_Controllers_Backend_MediaManager::$fileUploadBlacklist, true);
    }

    /**
     * @return list<int> sorted, without duplicates
     */
    private static function ids(BodyFields $fields, string $name, mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            $fields->error($name, $value === null ? 'required' : 'type');

            return [];
        }
        if (\count($value) > self::MAX_RECORDS) {
            $fields->error($name, 'too_many');

            return [];
        }
        /** @var list<int> $ids */
        $ids = array_values(array_unique($value));
        sort($ids);

        return $ids;
    }
}
