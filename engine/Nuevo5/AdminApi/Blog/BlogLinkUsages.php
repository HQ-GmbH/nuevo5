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

namespace Nuevo5\AdminApi\Blog;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\LinkSearch;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Texts and settings that link to a blog article; without the article these links lead nowhere.
 */
final class BlogLinkUsages implements UsageProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'blog-article';
    }

    public function usages(array $ids): array
    {
        return LinkSearch::usages($ids, (new LinkSearch($this->connection, 'blogArticle', 'sViewport=blog&sAction=detail&sCategory=%&blogArticle=', 'blog-article'))->find($ids));
    }
}
