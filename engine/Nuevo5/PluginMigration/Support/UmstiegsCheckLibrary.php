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

namespace Nuevo5\PluginMigration\Support;

use Nuevo5\UmstiegsCheck\Constraint;
use Nuevo5\UmstiegsCheck\EncoderDetector;
use Nuevo5\UmstiegsCheck\PluginMetaParser;
use RuntimeException;

/**
 * Shares the detection of the migration check (tools/umstiegs-check/nuevo5-umstiegs-check.php) with the rule engine:
 * encoded files, plugin.xml/plugin.json and the PHP constraint of composer.json. The check stays a single file
 * without Composer (PHP 7.4); loading it only defines classes and functions, its main() runs only when the file is
 * executed directly.
 */
final class UmstiegsCheckLibrary
{
    public const FILE = 'tools/umstiegs-check/nuevo5-umstiegs-check.php';

    private function __construct()
    {
    }

    public static function load(): void
    {
        if (class_exists(EncoderDetector::class, false)) {
            return;
        }
        $file = __DIR__ . '/../../../../' . self::FILE;
        if (!is_file($file)) {
            throw new RuntimeException('Migration check not found: ' . self::FILE);
        }
        require_once $file;
    }

    /**
     * Name of the encoder (ionCube, SourceGuardian, Zend Guard, phpBolt) if the start of a PHP file is encoded.
     */
    public static function detectEncoder(string $head): ?string
    {
        self::load();

        return EncoderDetector::detect($head);
    }

    /**
     * @return positive-int
     */
    public static function headBytes(): int
    {
        self::load();

        return EncoderDetector::HEAD_BYTES;
    }

    /**
     * @return array{version: ?string, label: ?string, author: ?string, minVersion: ?string, maxVersion: ?string, blacklist: list<string>, license: ?string}|null
     */
    public static function parsePluginXml(string $xml): ?array
    {
        self::load();

        return PluginMetaParser::parsePluginXml($xml);
    }

    /**
     * @return array{version: ?string, label: ?string, author: ?string, minVersion: ?string, maxVersion: ?string, blacklist: list<string>, license: ?string}|null
     */
    public static function parsePluginJson(string $json): ?array
    {
        self::load();

        return PluginMetaParser::parsePluginJson($json);
    }

    public static function maxVersionExcludesBase(string $maxVersion): bool
    {
        self::load();

        return PluginMetaParser::maxVersionExcludesBase($maxVersion);
    }

    public static function baseVersion(): string
    {
        self::load();

        return \Nuevo5\UmstiegsCheck\BASE_VERSION;
    }

    public static function phpConstraintFromComposerJson(string $json): ?string
    {
        self::load();

        return PluginMetaParser::phpConstraintFromComposerJson($json);
    }

    /**
     * Target PHP versions of nuevo5 allowed by a Composer constraint; null if the constraint cannot be evaluated.
     *
     * @return list<string>|null
     */
    public static function allowedTargetVersions(string $constraint): ?array
    {
        self::load();

        return Constraint::allowedTargetVersions($constraint);
    }
}
