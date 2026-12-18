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

namespace Shopware\Tests\Functional\Components\Api;

use Shopware\Components\Api\Resource\Article;
use Shopware\Components\Api\Resource\Manufacturer;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * The attributes for legal product information (manufacturer details, safety notes, guarantee label) are part
 * of the REST API through the attribute management, without extra code (roadmap R2, R4).
 */
class LegalAttributesApiTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    public function createResource(): Article
    {
        return new Article();
    }

    public function testManufacturerDetailsRoundTripThroughRestApi(): void
    {
        $manufacturers = new Manufacturer();
        $manufacturers->setManager(Shopware()->Models());

        $created = $manufacturers->create([
            'name' => 'Nuevo5 GPSR Test',
            'attribute' => [
                'nuevo5GpsrAddress' => "Musterstraße 1\n12345 Musterstadt",
                'nuevo5GpsrEmail' => 'hersteller@example.invalid',
                'nuevo5GpsrOutsideEu' => 1,
                'nuevo5GpsrRpName' => 'Verantwortlich GmbH',
            ],
        ]);

        $manufacturer = $manufacturers->getOne($created->getId());

        static::assertIsArray($manufacturer);
        static::assertSame("Musterstraße 1\n12345 Musterstadt", $manufacturer['attribute']['nuevo5GpsrAddress']);
        static::assertSame('hersteller@example.invalid', $manufacturer['attribute']['nuevo5GpsrEmail']);
        static::assertSame('Verantwortlich GmbH', $manufacturer['attribute']['nuevo5GpsrRpName']);
        static::assertEquals(1, $manufacturer['attribute']['nuevo5GpsrOutsideEu']);
    }

    public function testArticleSafetyNotesAndGuaranteeRoundTripThroughRestApi(): void
    {
        $articles = new Article();
        $articles->setManager(Shopware()->Models());

        $product = $articles->create([
            'name' => 'Nuevo5 GPSR Artikel',
            'taxId' => 1,
            'supplierId' => 1,
            'mainDetail' => [
                'number' => 'NUEVO5-GPSR-' . uniqid(),
                'active' => true,
                'inStock' => 1,
                'prices' => [['customerGroupKey' => 'EK', 'price' => 10]],
                'attribute' => [
                    'nuevo5GpsrWarnings' => 'Nicht für Kinder unter 3 Jahren geeignet.',
                    'nuevo5GpsrIdentifier' => 'Charge 42',
                    'nuevo5GuaranteeYears' => '5',
                    'nuevo5GuaranteeLabel' => 'media/image/garantie-5.png',
                ],
            ],
        ]);

        $data = $articles->getOne($product->getId());

        static::assertIsArray($data);
        $attribute = $data['mainDetail']['attribute'];
        static::assertSame('Nicht für Kinder unter 3 Jahren geeignet.', $attribute['nuevo5GpsrWarnings']);
        static::assertSame('Charge 42', $attribute['nuevo5GpsrIdentifier']);
        static::assertSame('5', $attribute['nuevo5GuaranteeYears']);
        static::assertSame('media/image/garantie-5.png', $attribute['nuevo5GuaranteeLabel']);
    }
}
