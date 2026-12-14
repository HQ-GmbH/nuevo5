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

namespace Nuevo5\PluginMigration\Scanner;

use Nuevo5\PluginMigration\Support\UmstiegsCheckLibrary;

/**
 * Checks the metadata files of a plugin: the Shopware versions in plugin.xml or plugin.json (as the plugin manager of
 * nuevo5 does, engine/Shopware/Components/Plugin/RequirementValidator.php) and the PHP constraint in composer.json.
 */
final class MetaAnalyzer
{
    /**
     * Checks plugin.xml or plugin.json. Returns the line and a description, or null if the plugin allows nuevo5.
     *
     * @return array{line: int, subject: string}|null
     */
    public static function compatibility(string $fileName, string $content): ?array
    {
        $meta = $fileName === 'plugin.xml'
            ? UmstiegsCheckLibrary::parsePluginXml($content)
            : UmstiegsCheckLibrary::parsePluginJson($content);
        if ($meta === null) {
            return null;
        }
        $base = UmstiegsCheckLibrary::baseVersion();
        $subject = null;
        if ($meta['maxVersion'] !== null && UmstiegsCheckLibrary::maxVersionExcludesBase($meta['maxVersion'])) {
            $subject = 'maxVersion ' . $meta['maxVersion'];
        } elseif ($meta['minVersion'] !== null && preg_match('/^\d+(\.\d+)*$/', $meta['minVersion']) && version_compare($meta['minVersion'], $base, '>')) {
            $subject = 'minVersion ' . $meta['minVersion'];
        } elseif (\in_array($base, $meta['blacklist'], true)) {
            $subject = 'blacklist ' . $base;
        }
        if ($subject === null) {
            return null;
        }

        return ['line' => self::lineOf($content, $fileName === 'plugin.xml' ? '<compatibility' : '"compatibility"'), 'subject' => $subject];
    }

    /**
     * Checks the PHP constraint of composer.json. Returns the line and the constraint if it allows none of the PHP
     * versions supported by nuevo5; null otherwise or if the constraint cannot be evaluated.
     *
     * @return array{line: int, subject: string}|null
     */
    public static function composerPhp(string $content): ?array
    {
        $constraint = UmstiegsCheckLibrary::phpConstraintFromComposerJson($content);
        if ($constraint === null) {
            return null;
        }
        $allowed = UmstiegsCheckLibrary::allowedTargetVersions($constraint);
        if ($allowed === null || $allowed !== []) {
            return null;
        }

        return ['line' => self::lineOf($content, '"php"'), 'subject' => 'php ' . $constraint];
    }

    private static function lineOf(string $content, string $needle): int
    {
        $position = strpos($content, $needle);

        return $position === false ? 1 : substr_count($content, "\n", 0, $position) + 1;
    }
}
