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

namespace Nuevo5\PluginSdk\Extension;

use Zend_Cache_Core;

/**
 * Hash of the files of an extension. The backend appends it to their addresses, so that the browser loads changed files
 * at once and keeps the others.
 *
 * It is made from the contents, so that several servers get the same value. As long as path, size and time of all files
 * stay the same, it comes from the cache and no file is read.
 */
final class ExtensionHash
{
    public const LENGTH = 16;

    private const CACHE_ID = 'nuevo5_extension_';

    private const CACHE_SECONDS = 86400;

    public function __construct(private readonly Zend_Cache_Core $cache)
    {
    }

    /**
     * Null if a file cannot be read any more.
     */
    public function of(ExtensionFiles $files): ?string
    {
        $id = self::CACHE_ID . hash('xxh128', serialize([$files->directory, $files->files]));
        $known = $this->cache->load($id);
        if (\is_string($known) && preg_match('/^[0-9a-f]{' . self::LENGTH . '}$/D', $known) === 1) {
            return $known;
        }

        $hash = self::calculate($files);
        if ($hash !== null) {
            $this->cache->save($hash, $id, [], self::CACHE_SECONDS);
        }

        return $hash;
    }

    public static function calculate(ExtensionFiles $files): ?string
    {
        $context = hash_init('xxh128');
        foreach ($files->files as $path => ['size' => $size]) {
            // The length keeps contents and names of neighbouring files apart
            hash_update($context, $path . "\0" . $size . "\0");
            if (!@hash_update_file($context, $files->directory . '/' . $path)) {
                return null;
            }
        }

        return substr(hash_final($context), 0, self::LENGTH);
    }
}
