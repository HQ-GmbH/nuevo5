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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\Components\ArticlePreview\ArticlePreviewScope;
use Nuevo5\Components\ArticlePreview\ArticlePreviewService;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ListProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ProductNumberServiceInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Category as CategoryResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Shop side of the article preview (step C3c10): the one-time link shows the article once, also if it is inactive,
 * without opening it for anybody else. Inactive articles are created as the backend saves them: the main variant
 * follows "active" of the article (Ext JS module and Admin API), so it is inactive, too.
 */
class ArticlePreviewControllerTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private ArticlePreviewService $service;

    private int $backendUserId;

    private string $marker;

    private int $categoryId = 0;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->service = $this->getContainer()->get(ArticlePreviewService::class);
        $this->backendUserId = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        static::assertGreaterThan(0, $this->backendUserId);
        $this->marker = 'n5p' . bin2hex(random_bytes(4));
        $this->categoryId = 0;
        // Variables of earlier tests stay in the template engine of this process, e.g. SeoMetaRobots
        $this->Template()->clearAllAssign();
    }

    public function tearDown(): void
    {
        $this->getContainer()->get('session')->offsetUnset('Admin');
        $this->getContainer()->get(ArticlePreviewScope::class)->clear();
        parent::tearDown();
    }

    public function testInactiveArticleIsShownOnceAndNotCached(): void
    {
        $id = $this->createArticle(false);
        $token = $this->service->issue($this->backendUserId, $id, 1);

        $this->dispatch('/articlepreview?articleId=' . $id . '&token=' . $token . '&__shop=1');
        $response = $this->Response();
        static::assertSame(200, $response->getStatusCode());
        static::assertStringContainsString('Vorschau ' . $this->marker, (string) $response->getContent());
        static::assertStringContainsString('no-store', (string) $response->getHeader('Cache-Control'));
        static::assertSame('noindex, nofollow', $response->getHeader('X-Robots-Tag'));
        static::assertStringContainsString('<meta name="robots" content="noindex,nofollow"', (string) $response->getContent());
        static::assertNull($this->getContainer()->get(ArticlePreviewScope::class)->articleId(), 'only for this request');
        static::assertTrue($this->getContainer()->get('session')->get('Admin'));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [ArticlePreviewService::OPTIN_TYPE]));
        $log = (string) $this->connection->fetchOne('SELECT text FROM s_core_log WHERE `key` = ? ORDER BY id DESC LIMIT 1', [ArticlePreviewService::LOG_KEY]);
        static::assertStringStartsWith('shown (inactive): article ' . $id . ' (' . $this->marker . '), shop 1, backend user ' . $this->backendUserId . ' (demo)', $log);
        static::assertStringNotContainsString($token, $log);

        // The same link a second time
        $this->reset();
        $this->dispatch('/articlepreview?articleId=' . $id . '&token=' . $token . '&__shop=1');
        static::assertSame(403, $this->Response()->getStatusCode());
        static::assertStringStartsWith(
            'rejected (unknown): article -, shop 1, backend user -',
            (string) $this->connection->fetchOne('SELECT text FROM s_core_log WHERE `key` = ? ORDER BY id DESC LIMIT 1', [ArticlePreviewService::LOG_KEY])
        );
        static::assertStringNotContainsString('Vorschau ' . $this->marker, (string) $this->Response()->getContent());

        // Without a link, in the same session (still marked as "Admin"), the inactive article stays hidden: the shop
        // answers with its error page ("article not available"), the search and the category do not show it. The
        // variables assigned to the template engine during the preview request would stay in the long-running test
        // process (not in the shop, one process per request), so they are cleared first.
        $this->resetWithoutTemplate();
        $this->dispatch('/detail/index/sArticle/' . $id);
        $content = (string) $this->Response()->getContent();
        static::assertStringContainsString('is--act-error', $content);
        static::assertStringNotContainsString('is--act-index', $content);
        static::assertStringNotContainsString('Vorschau ' . $this->marker, $content);

        $this->resetWithoutTemplate();
        $this->dispatch('/search?sSearch=' . $this->marker);
        // The marker is also the order number: the shop may redirect an exact number to the article page, which
        // shows the error page (checked above)
        static::assertContains($this->Response()->getStatusCode(), [200, 302]);
        static::assertStringNotContainsString('Vorschau ' . $this->marker, (string) $this->Response()->getContent());

        // The category holds an active article, too: it is listed, the inactive one is not
        $this->createArticle(true, 'Sichtbar');
        $this->resetWithoutTemplate();
        $this->dispatch('/cat/index/sCategory/' . $this->categoryId);
        $content = (string) $this->Response()->getContent();
        static::assertSame(200, $this->Response()->getStatusCode());
        static::assertStringContainsString('Sichtbar ' . $this->marker, $content);
        static::assertStringNotContainsString('Vorschau ' . $this->marker, $content);

        $context = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        static::assertNull($this->getContainer()->get(ListProductServiceInterface::class)->get($this->marker, $context));
    }

    /**
     * Of an inactive article with variants the preview shows the (inactive) main variant only; another inactive
     * variant stays hidden, also when it is asked for by its number.
     */
    public function testOtherInactiveVariantStaysHiddenInPreview(): void
    {
        $id = $this->createConfiguratorArticle();
        $main = $this->marker . '-1';
        $other = $this->marker . '-2';
        $token = $this->service->issue($this->backendUserId, $id, 1);

        $this->dispatch('/articlepreview?articleId=' . $id . '&token=' . $token . '&__shop=1');
        $content = (string) $this->Response()->getContent();
        static::assertSame(200, $this->Response()->getStatusCode());
        static::assertStringContainsString('Vorschau ' . $this->marker, $content);
        static::assertStringContainsString($main, $content);
        static::assertStringNotContainsString($other, $content);

        // The services of the article page within a preview and without
        $scope = $this->getContainer()->get(ArticlePreviewScope::class);
        $context = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        $listProducts = $this->getContainer()->get(ListProductServiceInterface::class);
        $numbers = $this->getContainer()->get(ProductNumberServiceInterface::class);
        $scope->allow($id);
        static::assertSame($main, $numbers->getAvailableNumber($other, $context), 'falls back to the main variant');
        static::assertNotNull($listProducts->get($main, $context));
        static::assertNull($listProducts->get($other, $context));
        $scope->clear();
        static::assertNull($listProducts->get($main, $context));
    }

    public function testActiveArticleRedirectsToItsPage(): void
    {
        $id = $this->createArticle(true);
        $token = $this->service->issue($this->backendUserId, $id, 1);

        $this->dispatch('/articlepreview?articleId=' . $id . '&token=' . $token . '&__shop=1');
        static::assertSame(302, $this->Response()->getStatusCode());
        static::assertNull($this->getContainer()->get(ArticlePreviewScope::class)->articleId());
    }

    public function testLinkIsBoundToArticleAndShop(): void
    {
        $id = $this->createArticle(false);
        $token = $this->service->issue($this->backendUserId, $id, 1);
        $this->dispatch('/articlepreview?articleId=' . ($id + 1) . '&token=' . $token . '&__shop=1');
        static::assertSame(403, $this->Response()->getStatusCode());
        static::assertNull($this->getContainer()->get(ArticlePreviewScope::class)->articleId());

        $this->reset();
        $token = $this->service->issue($this->backendUserId, $id, 999999);
        $this->dispatch('/articlepreview?articleId=' . $id . '&token=' . $token);
        static::assertSame(403, $this->Response()->getStatusCode(), 'issued for another shop');

        $this->reset();
        $this->dispatch('/articlepreview?articleId=' . $id . '&token=nv5ap_invalid');
        static::assertSame(403, $this->Response()->getStatusCode());
    }

    /**
     * Ends the request as reset() does and clears the variables of the template engine of the previous request.
     */
    private function resetWithoutTemplate(): void
    {
        $this->reset();
        $this->Template()->clearAllAssign();
    }

    /**
     * An article in a category of its own below the main category of the shop; the main variant is active exactly
     * if the article is (as the backend saves it).
     */
    private function createArticle(bool $active, string $name = 'Vorschau'): int
    {
        return $this->articleResource()->create([
            'name' => $name . ' ' . $this->marker,
            'active' => $active,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'categories' => [['id' => $this->category()]],
            'mainDetail' => [
                'number' => $name === 'Vorschau' ? $this->marker : $this->marker . '-' . $name,
                'active' => $active,
                'inStock' => 5,
                'prices' => [['customerGroupKey' => 'EK', 'price' => 119]],
            ],
        ])->getId();
    }

    /**
     * Inactive article with two inactive variants: "Rot" (main variant, number {marker}-1) and "Blau" ({marker}-2).
     */
    private function createConfiguratorArticle(): int
    {
        $group = $this->marker . ' Farbe';

        return $this->articleResource()->create([
            'name' => 'Vorschau ' . $this->marker,
            'active' => false,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'categories' => [['id' => $this->category()]],
            'configuratorSet' => [
                'name' => $this->marker . ' Vorschau',
                'groups' => [['name' => $group, 'options' => [['name' => 'Rot'], ['name' => 'Blau']]]],
            ],
            'mainDetail' => [
                'number' => $this->marker . '-1',
                'active' => false,
                'inStock' => 5,
                'prices' => [['customerGroupKey' => 'EK', 'price' => 119]],
            ],
            'variants' => [
                [
                    'isMain' => true,
                    'number' => $this->marker . '-1',
                    'active' => false,
                    'inStock' => 5,
                    'prices' => [['customerGroupKey' => 'EK', 'price' => 119]],
                    'configuratorOptions' => [['group' => $group, 'option' => 'Rot']],
                ],
                [
                    'isMain' => false,
                    'number' => $this->marker . '-2',
                    'active' => false,
                    'inStock' => 5,
                    'prices' => [['customerGroupKey' => 'EK', 'price' => 99]],
                    'configuratorOptions' => [['group' => $group, 'option' => 'Blau']],
                ],
            ],
        ])->getId();
    }

    private function articleResource(): ArticleResource
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);

        return $resource;
    }

    private function category(): int
    {
        if ($this->categoryId === 0) {
            $resource = $this->getContainer()->get('shopware.api.category');
            static::assertInstanceOf(CategoryResource::class, $resource);
            $this->categoryId = (int) $resource->create(['name' => 'Kategorie ' . $this->marker, 'parent' => 3, 'active' => true])->getId();
        }

        return $this->categoryId;
    }
}
