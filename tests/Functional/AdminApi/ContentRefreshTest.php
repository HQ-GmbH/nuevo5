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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Cache\SeoUrls;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Shopware\Components\CacheManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Stringable;

/**
 * Renewing single pages and SEO URLs after a change (docs/backend/shared-records.md).
 */
class ContentRefreshTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    /**
     * Writing SEO URLs leaves the last shop registered; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    /**
     * The single URL must be the one the core writes when it creates all URLs.
     */
    public function testSeoUrlsAreThoseOfTheCore(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $refresh = $this->getContainer()->get(SeoUrls::class);
        $kinds = [
            'manufacturer' => ['sViewport=listing&sAction=manufacturer&sSupplier=', 's_articles_supplier'],
            'category' => ['sViewport=cat&sCategory=', 's_categories'],
            'blog-article' => ['sViewport=blog&sAction=detail&sCategory=%&blogArticle=', 's_blog'],
            'shop-page' => ['sViewport=custom&sCustom=', 's_cms_static'],
            'form' => ['sViewport=forms&sFid=', 's_cms_support'],
        ];
        $table = $this->getContainer()->get('modules')->getModule('RewriteTable');
        $table->baseSetup();
        $table->sCreateRewriteTableCategories();
        $table->sCreateRewriteTableBlog();
        $table->sCreateRewriteTableContent();
        $context = $this->getContainer()->get('shopware_storefront.context_service')->createShopContext(1);
        $table->createManufacturerUrls($context);

        foreach ($kinds as $kind => [$target, $source]) {
            $expected = $connection->fetchAssociative(
                'SELECT u.org_path, u.path, r.id FROM s_core_rewrite_urls u JOIN ' . $source . " r ON u.org_path LIKE CONCAT(?, r.id) WHERE u.main = 1 AND u.subshopID = 1 AND u.path <> '' ORDER BY r.id LIMIT 1",
                [$target]
            );
            static::assertIsArray($expected, $kind);
            $connection->executeStatement('DELETE FROM s_core_rewrite_urls WHERE org_path = ?', [$expected['org_path']]);
            $refresh->write($kind, (int) $expected['id'], 1);
            static::assertSame(
                $expected['path'],
                $connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1 AND subshopID = 1', [$expected['org_path']]),
                $kind
            );
        }
        $refresh->write('emotion', (int) $connection->fetchOne('SELECT MIN(id) FROM s_emotion'), null);
        $refresh->write('category', 987654, null);
    }

    public function testCacheIdsAndErrors(): void
    {
        $events = new Enlight_Event_EventManager();
        $cacheIds = [];
        $events->addListener('Shopware_Plugins_HttpCache_InvalidateCacheId', static function (Enlight_Event_EventArgs $args) use (&$cacheIds): void {
            $cacheIds[] = $args->get('cacheId');
        });
        $cleared = 0;
        $manager = static::createStub(CacheManager::class);
        $manager->method('clearHttpCache')->willReturnCallback(static function () use (&$cleared): void {
            ++$cleared;
        });
        $logger = new class() extends AbstractLogger {
            /**
             * @var list<array<mixed>>
             */
            public array $entries = [];

            /**
             * @param array<mixed> $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->entries[] = $context;
            }
        };
        $refresh = new ContentRefresh($events, $manager, $this->getContainer()->get(SeoUrls::class), $logger);
        $refresh->article(1);
        $refresh->category(2);
        $refresh->emotion(3);
        $refresh->shopPage(4);
        $refresh->form(5);
        $refresh->articles([6, 7, 7]);
        $refresh->productStream(8);
        static::assertSame(['a1', 'c2', 'e3', 's4', 'f5', 'a6', 'a7', 'ps8'], $cacheIds);
        $refresh->articles(range(1, 101));
        static::assertSame([8, 1], [\count($cacheIds), $cleared], 'many articles clear the whole cache once');

        $refresh->seo('nix', 1);
        static::assertCount(1, $logger->entries, 'an error is logged, not thrown');
        static::assertSame('SEO URL nix 1', $logger->entries[0]['what']);
    }
}
