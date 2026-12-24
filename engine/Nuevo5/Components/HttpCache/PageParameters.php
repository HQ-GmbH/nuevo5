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

namespace Nuevo5\Components\HttpCache;

/**
 * The page cache stores one page for all addresses that only differ in parameters of advertising ("httpcache" >
 * "ignored_url_parameters"). Links and other parts of a page must therefore not depend on them.
 */
final class PageParameters
{
    /**
     * @param list<string> $ignored
     */
    public function __construct(private readonly array $ignored)
    {
    }

    /**
     * @param array<array-key, mixed> $parameters of the request
     *
     * @return array<array-key, mixed>
     */
    public function withoutIgnored(array $parameters): array
    {
        return array_diff_key($parameters, array_flip($this->ignored));
    }
}
