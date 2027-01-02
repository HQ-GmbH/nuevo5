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

namespace Nuevo5\AdminApi\Form;

/**
 * Checks of the ESD tab of the article page (step C3c11, docs/BACKEND-ARCHITEKTUR.md): serial numbers and file
 * names in the ESD folder of the core. Serial numbers are secrets of the merchant: the checks return field codes
 * only, never a serial number.
 */
final class ArticleEsdInput
{
    /**
     * Most serial numbers added with one request.
     */
    public const MAX_SERIALS = 5000;

    /**
     * Most serial numbers removed with one request.
     */
    public const MAX_DELETE = 500;

    /**
     * Length of the columns s_articles_esd_serials.serialnumber and s_articles_esd.file.
     */
    public const MAX_LENGTH = 255;

    /**
     * File extensions refused for uploads into the ESD folder, as Shopware_Controllers_Backend_Article::$esdFileUploadBlacklist
     * (extended by plugins through the filter event of the Ext JS controller). "" stands for a file without extension.
     */
    public const BLOCKED_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'phtml', 'pht', 'phar', 'shtml', 'cgi', 'pl', 'sh', 'com', 'bat', '', 'py', 'rb'];

    /**
     * Event of the Ext JS controller that filters the list of refused extensions.
     */
    public const BLACKLIST_EVENT = 'Shopware_Controllers_Backend_Article_UploadEsdFile_Filter_EsdFileUploadBlacklist';

    /**
     * Serial numbers of a request: a list of strings, each trimmed; empty entries are dropped and duplicates (case
     * insensitive, as the collation of the column) removed, as saveSerialsAction did.
     *
     * @return array{values: list<string>, errors: list<array{field: string, code: string}>}
     */
    public static function serials(mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            return ['values' => [], 'errors' => [['field' => 'serials', 'code' => 'type']]];
        }
        if (\count($value) > self::MAX_SERIALS) {
            return ['values' => [], 'errors' => [['field' => 'serials', 'code' => 'too_many']]];
        }
        $values = [];
        $errors = [];
        foreach ($value as $index => $serial) {
            if (!\is_string($serial)) {
                $errors[] = ['field' => 'serials.' . $index, 'code' => 'type'];
                continue;
            }
            $serial = trim($serial);
            if ($serial === '') {
                continue;
            }
            if (mb_strlen($serial) > self::MAX_LENGTH) {
                $errors[] = ['field' => 'serials.' . $index, 'code' => 'too_long'];
                continue;
            }
            if (preg_match('/[\x00-\x1F\x7F]/u', $serial) === 1) {
                $errors[] = ['field' => 'serials.' . $index, 'code' => 'invalid'];
                continue;
            }
            $values[mb_strtolower($serial)] ??= $serial;
        }
        if ($errors === [] && $values === []) {
            $errors[] = ['field' => 'serials', 'code' => 'required'];
        }

        return ['values' => array_values($values), 'errors' => $errors];
    }

    /**
     * Ids of serial numbers to remove: 1 to MAX_DELETE positive integers, duplicates removed.
     *
     * @return list<int>|null null if not valid
     */
    public static function ids(mixed $value): ?array
    {
        if (!\is_array($value) || !array_is_list($value) || $value === [] || \count($value) > self::MAX_DELETE) {
            return null;
        }
        $ids = [];
        foreach ($value as $id) {
            if (!\is_int($id) || $id < 1) {
                return null;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    /**
     * Name of a file in the ESD folder, without leading dots as uploadEsdFileAction stored it; null if the name is not
     * a plain file name (no folders, at most 255 characters, no control or format characters, which the file system
     * refuses: \League\Flysystem\WhitespacePathNormalizer).
     */
    public static function fileName(string $name): ?string
    {
        $name = ltrim(trim($name), '.');
        if ($name === '' || mb_strlen($name) > self::MAX_LENGTH || strpbrk($name, '/\\') !== false || preg_match('/\p{C}/u', $name) !== 0) {
            return null;
        }

        return $name;
    }

    /**
     * Whether the extension of a file name is refused (case insensitive, a name without extension too).
     *
     * @param list<string> $blocked
     */
    public static function isBlocked(string $name, array $blocked): bool
    {
        return \in_array(strtolower(pathinfo($name, \PATHINFO_EXTENSION)), $blocked, true);
    }

    /**
     * Name for "rename" when a file exists, as uploadEsdFileAction: "name-1.ext", "name-2.ext" ...
     */
    public static function numbered(string $name, int $counter): string
    {
        $extension = pathinfo($name, \PATHINFO_EXTENSION);

        return pathinfo($name, \PATHINFO_FILENAME) . '-' . $counter . ($extension !== '' ? '.' . $extension : '');
    }
}
