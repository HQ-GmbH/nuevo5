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

namespace Shopware\Tests\Unit\Components\Legal;

use Nuevo5\Components\Legal\FacetValues;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\FacetResult\BooleanFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListItem;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;

class FacetValuesTest extends TestCase
{
    public function testOnlyProductSafetyDataIsRemoved(): void
    {
        $manufacturer = new Attribute(['id' => '1', 'nuevo5_gpsr_address' => 'Weg 1', 'own_field' => 'x']);
        $other = new Attribute(['nuevo5_gpsr_name' => 'stays']);
        $values = [new ValueListItem(1, 'One', false, ['core' => $manufacturer, 'other' => $other]), new ValueListItem(2, 'Two', false)];

        FacetValues::withoutProductSafetyData([
            new BooleanFacetResult('delivery', 'delivery', false, 'Delivery'),
            new ValueListFacetResult('manufacturer', false, 'Manufacturer', $values, 's'),
        ]);

        static::assertSame('{"core":{"id":"1","own_field":"x"},"other":{"nuevo5_gpsr_name":"stays"}}', json_encode($values[0]->getAttributes()));
        static::assertSame('Weg 1', $manufacturer->get('nuevo5_gpsr_address'), 'the manufacturer itself keeps its data');
        static::assertSame([], $values[1]->getAttributes());
    }
}
