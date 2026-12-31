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

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_Request as Request;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\HttpCache\InvalidationDate\InvalidationDateInterface;

/**
 * A page with banners stays in the HTTP cache only until the next banner of its category begins or ends.
 */
final class BannerDate implements InvalidationDateInterface
{
    /**
     * The pages that show the banner of a category (sMarketing::sBanner())
     */
    private const ROUTES = ['frontend/index/index', 'frontend/listing/index', 'frontend/blog/index'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ContextServiceInterface $contextService,
    ) {
    }

    public function supportsRoute($route): bool
    {
        return \in_array($route, self::ROUTES, true);
    }

    public function getInvalidationDate(Request $request): ?DateTimeInterface
    {
        // The home page shows the banner of the main category, whatever the address says
        $categoryId = strtolower((string) $request->getControllerName()) === 'index'
            ? (int) $this->contextService->getShopContext()->getShop()->getCategory()->getId()
            : (int) $request->getParam('sCategory');

        return $categoryId > 0 ? $this->nextChange($categoryId, new DateTimeImmutable()) : null;
    }

    /**
     * The shop still shows a banner in the second of "valid_to" (Shopware\Models\Banner\Repository), so it ends one second
     * later. A page renewed in that very second would otherwise keep it for the whole cache time.
     */
    public function nextChange(int $categoryId, DateTimeInterface $now): ?DateTimeInterface
    {
        $row = $this->connection->fetchAssociative(
            'SELECT MIN(CASE WHEN valid_from > :now THEN valid_from END) AS begins, MIN(CASE WHEN valid_to >= :now THEN valid_to END) AS ends
             FROM s_emarketing_banners WHERE categoryID = :category',
            ['now' => $now->format('Y-m-d H:i:s'), 'category' => $categoryId]
        );
        $dates = [];
        if (\is_string($row['begins'] ?? null)) {
            $dates[] = new DateTimeImmutable($row['begins']);
        }
        if (\is_string($row['ends'] ?? null)) {
            $dates[] = (new DateTimeImmutable($row['ends']))->modify('+1 second');
        }

        return $dates === [] ? null : min($dates);
    }
}
