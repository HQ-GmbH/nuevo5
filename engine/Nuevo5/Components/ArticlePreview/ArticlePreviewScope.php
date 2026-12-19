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

namespace Nuevo5\Components\ArticlePreview;

/**
 * The one inactive article the shop may show in the current request (step C3c10, preview in the shop).
 *
 * Set only by {@see \Nuevo5\Frontend\ArticlePreviewController} after a valid preview link and only for the request
 * that redeems it; never stored in the session. The queries of the article page then also find this article if it is
 * inactive, and nothing else: the product data (Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\ListProductQueryHelper)
 * and, through {@see self::activeVariantCondition()}, the choice of the variant (ProductNumberService), the prices
 * (CheapestPriceGateway) and the configurator (ConfiguratorGateway). Of its variants only the main variant is shown
 * if it is inactive (an inactive article usually has an inactive main variant: the backend sets both); other
 * inactive variants stay hidden.
 */
class ArticlePreviewScope
{
    private ?int $articleId = null;

    public function allow(int $articleId): void
    {
        $this->articleId = $articleId > 0 ? $articleId : null;
    }

    public function clear(): void
    {
        $this->articleId = null;
    }

    public function articleId(): ?int
    {
        return $this->articleId;
    }

    /**
     * SQL condition "the variant may be shown in the shop" for the table alias of s_articles_details: active, and
     * while a preview is allowed also the main variant of the preview article. Without a preview it is the condition
     * of Shopware ("<alias>.active = 1"). The article id is an integer and part of the SQL, so the condition can be
     * used in sub queries without binding a parameter on the outer query.
     */
    public function activeVariantCondition(string $alias): string
    {
        if ($this->articleId === null) {
            return $alias . '.active = 1';
        }

        return sprintf(
            '(%1$s.active = 1 OR %1$s.id = (SELECT nuevo5Preview.main_detail_id FROM s_articles nuevo5Preview WHERE nuevo5Preview.id = %2$d))',
            $alias,
            $this->articleId
        );
    }
}
