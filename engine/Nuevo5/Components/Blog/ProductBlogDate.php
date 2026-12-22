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

namespace Nuevo5\Components\Blog;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_Request as Request;
use Shopware\Components\HttpCache\InvalidationDate\InvalidationDateInterface;
use Shopware_Components_Config;

/**
 * A product page stays in the HTTP cache only until the next planned blog article with this product is published.
 */
final class ProductBlogDate implements InvalidationDateInterface
{
    private const ROUTE = 'frontend/detail/index';

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    public function supportsRoute($route): bool
    {
        return $route === self::ROUTE;
    }

    public function getInvalidationDate(Request $request): ?DateTimeInterface
    {
        $productId = (int) $request->getParam('sArticle');
        if ($productId <= 0 || !$this->config->get(ProductBlogArticles::CONFIG_ACTIVE)) {
            return null;
        }
        $date = $this->connection->fetchOne(
            'SELECT MIN(b.display_date) FROM s_blog_assigned_articles a INNER JOIN s_blog b ON b.id = a.blog_id WHERE a.article_id = ? AND b.active = 1 AND b.display_date > ?',
            [$productId, date('Y-m-d H:i:s')]
        );

        return \is_string($date) && $date !== '' ? new DateTimeImmutable($date) : null;
    }
}
