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

namespace Nuevo5\PluginMigration\Plugin;

/**
 * Classifies licence statements of a plugin. Deliberately conservative: only licences from the list below count as
 * open source; anything else, including unknown or missing statements, requires the vendor's consent.
 *
 * This is no legal assessment. It only decides whether the tool asks for the vendor's consent before adapting a plugin
 * (docs/ROADMAP.md, plugin migration tool).
 */
final class LicenseClassifier
{
    /**
     * SPDX identifiers that count as open source (all approved by the Open Source Initiative).
     */
    public const OPEN_SOURCE = [
        'MIT', 'MIT-0', 'Apache-2.0', 'BSD-2-Clause', 'BSD-3-Clause', 'ISC', '0BSD', 'Zlib', 'MPL-2.0',
        'GPL-2.0-only', 'GPL-2.0-or-later', 'GPL-3.0-only', 'GPL-3.0-or-later',
        'LGPL-2.1-only', 'LGPL-2.1-or-later', 'LGPL-3.0-only', 'LGPL-3.0-or-later',
        'AGPL-3.0-only', 'AGPL-3.0-or-later', 'EUPL-1.2', 'Unlicense',
    ];

    /**
     * Common spellings (lower case) and deprecated SPDX identifiers.
     */
    private const ALIASES = [
        'mit license' => 'MIT',
        'the mit license' => 'MIT',
        'apache 2.0' => 'Apache-2.0',
        'apache-2' => 'Apache-2.0',
        'apache license 2.0' => 'Apache-2.0',
        'gpl-2.0' => 'GPL-2.0-only',
        'gpl-2.0+' => 'GPL-2.0-or-later',
        'gpl-3.0' => 'GPL-3.0-only',
        'gpl-3.0+' => 'GPL-3.0-or-later',
        'gplv3' => 'GPL-3.0-only',
        'lgpl-2.1' => 'LGPL-2.1-only',
        'lgpl-3.0' => 'LGPL-3.0-only',
        'agpl-3.0' => 'AGPL-3.0-only',
        'agplv3' => 'AGPL-3.0-only',
        // nuevo5: AGPL-3.0-only with an additional permission under AGPLv3 section 7 (plugin exception)
        'licenseref-nuevo5-agpl-3.0-only-with-plugin-exception' => 'AGPL-3.0-only',
        'bsd-3' => 'BSD-3-Clause',
        'bsd-2' => 'BSD-2-Clause',
    ];

    /**
     * Normalised SPDX identifier, or null if the statement is not a known open-source licence.
     */
    public static function normalize(string $statement): ?string
    {
        $value = trim($statement);
        foreach (self::OPEN_SOURCE as $id) {
            if (strcasecmp($value, $id) === 0) {
                return $id;
            }
        }

        return self::ALIASES[strtolower($value)] ?? null;
    }

    /**
     * True if the statement is a known open-source licence or an SPDX expression of them ("A OR B": one is enough,
     * "A AND B": all are needed).
     */
    public static function isOpenSource(string $statement): bool
    {
        $value = trim($statement, " \t\n\r\0\x0B()");
        if ($value === '') {
            return false;
        }
        if (preg_match('/\s+OR\s+/i', $value)) {
            foreach (preg_split('/\s+OR\s+/i', $value) ?: [] as $part) {
                if (self::isOpenSource($part)) {
                    return true;
                }
            }

            return false;
        }
        if (preg_match('/\s+AND\s+/i', $value)) {
            foreach (preg_split('/\s+AND\s+/i', $value) ?: [] as $part) {
                if (!self::isOpenSource($part)) {
                    return false;
                }
            }

            return true;
        }

        return self::normalize($value) !== null;
    }

    /**
     * Recognises the licence of a licence file from its first lines; null if unknown.
     */
    public static function fromLicenseText(string $text): ?string
    {
        $head = preg_replace('/\s+/', ' ', substr($text, 0, 4096)) ?? '';
        if (stripos($head, 'GNU AFFERO GENERAL PUBLIC LICENSE') !== false && stripos($head, 'Version 3') !== false) {
            return 'AGPL-3.0-only';
        }
        if (stripos($head, 'GNU LESSER GENERAL PUBLIC LICENSE') !== false) {
            if (stripos($head, 'Version 3') !== false) {
                return 'LGPL-3.0-only';
            }
            if (stripos($head, 'Version 2.1') !== false) {
                return 'LGPL-2.1-only';
            }

            return null;
        }
        if (stripos($head, 'GNU GENERAL PUBLIC LICENSE') !== false) {
            if (stripos($head, 'Version 3') !== false) {
                return 'GPL-3.0-only';
            }
            if (stripos($head, 'Version 2') !== false) {
                return 'GPL-2.0-only';
            }

            return null;
        }
        if (stripos($head, 'Apache License') !== false && stripos($head, 'Version 2.0') !== false) {
            return 'Apache-2.0';
        }
        if (stripos($head, 'Mozilla Public License Version 2.0') !== false) {
            return 'MPL-2.0';
        }
        if (stripos($head, 'Permission is hereby granted, free of charge') !== false) {
            return 'MIT';
        }
        if (stripos($head, 'Redistribution and use in source and binary forms') !== false) {
            return stripos($head, 'Neither the name') !== false ? 'BSD-3-Clause' : 'BSD-2-Clause';
        }

        return null;
    }
}
