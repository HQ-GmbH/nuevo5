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

namespace Nuevo5\Components\Emotion;

use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;

/**
 * Articles of one part of an automatically filled shopping world
 */
final class AutofillResult
{
    public const STATE_OK = 'ok';

    /**
     * No article found
     */
    public const STATE_EMPTY = 'empty';

    /**
     * Stream or category does not exist (any more), or no category is assigned to the shopping world
     */
    public const STATE_MISSING = 'missing';

    /**
     * The sources before were enough
     */
    public const STATE_UNUSED = 'unused';

    /**
     * @param list<ListProduct> $products
     * @param bool              $hasMore  whether further articles follow after this part
     * @param list<string>      $states   one STATE_* per source, in the order of the sources
     */
    public function __construct(
        public readonly array $products,
        public readonly bool $hasMore,
        public readonly array $states,
    ) {
    }
}
