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
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Shop side of the article preview (step C3c10): the one-time link shows the article once, also if it is inactive,
 * without opening it for anybody else.
 */
class ArticlePreviewControllerTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private ArticlePreviewService $service;

    private int $backendUserId;

    private string $marker;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->service = $this->getContainer()->get(ArticlePreviewService::class);
        $this->backendUserId = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        static::assertGreaterThan(0, $this->backendUserId);
        $this->marker = 'n5p' . bin2hex(random_bytes(4));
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
        static::assertNull($this->getContainer()->get(ArticlePreviewScope::class)->articleId(), 'only for this request');
        static::assertTrue($this->getContainer()->get('session')->get('Admin'));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [ArticlePreviewService::OPTIN_TYPE]));

        // The same link a second time
        $this->reset();
        $this->dispatch('/articlepreview?articleId=' . $id . '&token=' . $token . '&__shop=1');
        static::assertSame(403, $this->Response()->getStatusCode());
        static::assertStringNotContainsString('Vorschau ' . $this->marker, (string) $this->Response()->getContent());

        // Without a link the inactive article stays hidden: the shop answers with its error page ("article not
        // available"). Only the body class is checked: variables assigned to the template engine during the
        // preview request can stay in the long-running test process (not in the shop, one process per request).
        $this->reset();
        $this->dispatch('/detail/index/sArticle/' . $id);
        $content = (string) $this->Response()->getContent();
        static::assertStringContainsString('is--act-error', $content);
        static::assertStringNotContainsString('is--act-index', $content);
        $context = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        static::assertNull($this->getContainer()->get(ListProductServiceInterface::class)->get($this->marker, $context));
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

    private function createArticle(bool $active): int
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);
        $categoryId = (int) $this->connection->fetchOne("SELECT id FROM s_categories WHERE path LIKE '%|3|' AND active = 1 ORDER BY id LIMIT 1");
        static::assertGreaterThan(0, $categoryId);

        return $resource->create([
            'name' => 'Vorschau ' . $this->marker,
            'active' => $active,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'categories' => [['id' => $categoryId]],
            'mainDetail' => [
                'number' => $this->marker,
                'active' => true,
                'inStock' => 5,
                'prices' => [['customerGroupKey' => 'EK', 'price' => 119]],
            ],
        ])->getId();
    }
}
