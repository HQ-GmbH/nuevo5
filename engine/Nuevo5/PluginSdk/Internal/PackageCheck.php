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

namespace Nuevo5\PluginSdk\Internal;

use InvalidArgumentException;
use Nuevo5\PluginSdk\Extension\ExtensionFiles;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Extension\ExtensionProblem;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;

/**
 * Checks extension.json, acl.xml and services.xml of an uploaded plugin before its files are put in place. Plugins
 * without these files get no check.
 *
 * @phpstan-type Check array{code: string, level: 'error'|'ok'|'warning', detail: string|null}
 */
final class PackageCheck
{
    private const MAX_NAMES = 10;

    public function __construct(private readonly ExtensionRegistry $extensions, private readonly AclSynchronizer $rights)
    {
    }

    /**
     * @return list<Check>
     */
    public function checks(string $directory, string $plugin): array
    {
        $checks = [];
        $manifest = ExtensionManifest::read($directory);
        if ($manifest !== null) {
            array_push($checks, ...$this->checkManifest($manifest, $directory, $plugin));
        }
        try {
            $resources = AclFile::ofPlugin($directory);
            if ($resources !== null) {
                $compared = $this->rights->compare($plugin, $resources);
                foreach ($compared['taken'] as $resource => $owner) {
                    $checks[] = self::check('rights_taken', 'error', $resource . ($owner !== null ? ' (' . $owner . ')' : ''));
                }
                if ($compared['new'] !== []) {
                    $checks[] = self::check('rights_new', 'ok', self::names($compared['new']));
                }
            }
        } catch (InvalidArgumentException $exception) {
            $checks[] = self::check('rights', 'error', mb_substr($exception->getMessage(), 0, 300));
        }
        $services = ServiceFiles::read($directory);
        if ($services->fatal !== []) {
            $checks[] = self::check('sdk_services', 'warning', self::names($services->fatal));
        }

        return $checks;
    }

    /**
     * @return list<Check>
     */
    private function checkManifest(ExtensionManifest $manifest, string $directory, string $plugin): array
    {
        $problem = $manifest->problem;
        if ($problem !== null && $problem->status === ExtensionProblem::INVALID_MANIFEST) {
            return [self::check('extension', 'error', $problem->reason('en'))];
        }
        $checks = [self::check('sdk', $problem === null ? 'ok' : 'warning', implode(', ', $manifest->sdk))];
        $owner = $manifest->prefix !== null ? $this->extensions->prefixOwner($manifest->prefix, $plugin) : null;
        $checks[] = $owner === null
            ? self::check('prefix', 'ok', $manifest->prefix)
            : self::check('prefix', 'error', $manifest->prefix . ' (' . $owner . ')');
        $files = ExtensionFiles::read($directory, $manifest)->problem;
        if ($files !== null) {
            $checks[] = self::check('extension_files', 'warning', $files->reason('en'));
        }

        return $checks;
    }

    /**
     * @param list<string> $names
     */
    private static function names(array $names): string
    {
        return implode(', ', \array_slice($names, 0, self::MAX_NAMES)) . (\count($names) > self::MAX_NAMES ? ', …' : '');
    }

    /**
     * @param 'error'|'ok'|'warning' $level
     *
     * @return Check
     */
    private static function check(string $code, string $level, ?string $detail): array
    {
        return ['code' => $code, 'level' => $level, 'detail' => $detail];
    }
}
