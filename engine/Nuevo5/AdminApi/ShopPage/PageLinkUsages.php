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

namespace Nuevo5\AdminApi\ShopPage;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\LinkSearch;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Texts and settings that link to a shop page. The core names the legal pages by their id in snippets, e.g. the terms in
 * the checkout ({url controller=custom sCustom=4}); without the page these links lead nowhere.
 */
final class PageLinkUsages implements UsageProvider
{
    private const PARAMETER = 'sCustom';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'shop-page';
    }

    public function usages(array $ids): array
    {
        return LinkSearch::usages($ids, (new LinkSearch($this->connection, self::PARAMETER, 'sViewport=custom&sCustom=', 'shop-page'))->find($ids));
    }

    /**
     * Ids in links such as {url controller=custom sCustom=4}, {url controller='custom' sCustom='4'},
     * shopware.php?sViewport=custom&sCustom=4 and /custom/index/sCustom/4.
     *
     * @return list<int>
     */
    public static function linkedPages(string $text): array
    {
        return LinkSearch::linkedIds(self::PARAMETER, $text);
    }
}
