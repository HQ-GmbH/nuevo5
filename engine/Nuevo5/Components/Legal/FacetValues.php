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

namespace Nuevo5\Components\Legal;

use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use Shopware\Bundle\SearchBundle\FacetResultInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;

/**
 * The filters of a listing carry the free text fields of the manufacturers, also in the answer to the browser. The product
 * safety data in them (names and addresses) is of no use there and makes the answer large with many manufacturers.
 */
final class FacetValues
{
    private const PREFIX = 'nuevo5_gpsr_';

    /**
     * @param array<FacetResultInterface> $facets
     */
    public static function withoutProductSafetyData(array $facets): void
    {
        foreach ($facets as $facet) {
            if (!$facet instanceof ValueListFacetResult) {
                continue;
            }
            foreach ($facet->getValues() as $value) {
                $fields = $value->getAttribute('core')?->toArray() ?? [];
                $left = array_filter($fields, static fn (int|string $name): bool => !str_starts_with((string) $name, self::PREFIX), ARRAY_FILTER_USE_KEY);
                if (\count($left) !== \count($fields)) {
                    $value->addAttribute('core', new Attribute($left));
                }
            }
        }
    }
}
