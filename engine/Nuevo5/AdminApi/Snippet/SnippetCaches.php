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

namespace Nuevo5\AdminApi\Snippet;

use Nuevo5\AdminApi\Cache\CacheCleaner;

/**
 * Renews the caches that hold texts: they are part of the compiled templates and of the pages in the HTTP cache.
 */
class SnippetCaches
{
    /**
     * Texts with these first parts of the namespace are never on a page of the HTTP cache
     */
    private const NOT_ON_PAGES = ['backend', 'documents', 'newsletter'];

    public function __construct(private readonly CacheCleaner $cacheCleaner)
    {
    }

    /**
     * @param list<string> $namespaces of the changed texts
     *
     * @return bool false if a cache could not be cleared; the texts are saved, but appear later
     */
    public function refresh(array $namespaces): bool
    {
        $result = $this->cacheCleaner->clear(self::needed($namespaces));

        return $result !== null && $result['failed'] === [];
    }

    /**
     * @param list<string> $namespaces
     *
     * @return non-empty-list<string>
     */
    public static function needed(array $namespaces): array
    {
        foreach ($namespaces as $namespace) {
            if (!\in_array(strtolower(explode('/', $namespace)[0]), self::NOT_ON_PAGES, true)) {
                return [CacheCleaner::TEMPLATE, CacheCleaner::HTTP];
            }
        }

        return [CacheCleaner::TEMPLATE];
    }
}
