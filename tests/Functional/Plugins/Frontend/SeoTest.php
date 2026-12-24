<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Functional\Plugins\Frontend;

use Enlight_Components_Test_Controller_TestCase;
use Shopware\Bundle\StoreFrontBundle\Service\HrefLangServiceInterface;

class SeoTest extends Enlight_Components_Test_Controller_TestCase
{
    private const SERVICE = 'shopware_storefront.cached_href_lang_service';

    /**
     * The page cache stores one page for all addresses that only differ in parameters of advertising.
     */
    public function testLanguagesOfAPageDoNotDependOnAdvertisingParameters(): void
    {
        $seen = [];
        $service = static::createStub(HrefLangServiceInterface::class);
        $service->method('getUrls')->willReturnCallback(static function (array $parameters) use (&$seen): array {
            $seen[] = $parameters;

            return [];
        });

        $container = Shopware()->Container();
        $original = $container->get(self::SERVICE);
        $container->reset(self::SERVICE);
        $container->set(self::SERVICE, $service);
        $enabled = Shopware()->Config()->get('hrefLangEnabled');
        Shopware()->Config()->offsetSet('hrefLangEnabled', true);

        try {
            $this->dispatch('/?x=1');
            $this->reset();
            $this->dispatch('/?x=1&utm_source=letter&fbclid=abc');
        } finally {
            Shopware()->Config()->offsetSet('hrefLangEnabled', $enabled);
            $container->reset(self::SERVICE);
            $container->set(self::SERVICE, $original);
        }

        static::assertCount(2, $seen);
        static::assertSame('1', $seen[0]['x'] ?? null);
        static::assertSame($seen[0], $seen[1]);
    }

    /**
     * The filters of the blog keep the other parameters of the address
     */
    public function testLinksOfAPageDoNotContainAdvertisingParameters(): void
    {
        foreach (['/blog/index/?sCategory=17', '/cat/?sCategory=14'] as $address) {
            $this->reset();
            $body = $this->dispatch($address . '&x=1&utm_source=letter')->getBody();

            static::assertIsString($body);
            static::assertStringContainsString('</html>', $body, $address);
            static::assertStringNotContainsString('utm_source', $body, $address);
        }
    }
}
