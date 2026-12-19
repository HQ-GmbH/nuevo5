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
 * that redeems it; never stored in the session. The query of the product data
 * (Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\ListProductQueryHelper) then also finds this article if it is
 * inactive, and nothing else. Inactive variants stay hidden.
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
}
