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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * New shops: search engines may list category pages from page 2 on. The page number ("sPage", short "p") is no longer one of
 * the parameters whose pages get "noindex" (basic setting "seoqueryblacklist"). Filters, sorting and the number of articles
 * per page stay out of search engines: links with them always carry the page number, so until now it was enough to list that
 * one; without it they need their own entries. Existing shops, also those coming from Shopware 5, keep their setting.
 */
class Migrations_Migration3365 extends AbstractMigration
{
    public const OLD = 'sPage,sPerPage,sSupplier,sFilterProperties,p,n,s,f';

    public const NEW = 'sPerPage,sSupplier,sFilterProperties,n,s,f'
        . ',sSort,o,priceMin,min,priceMax,max,shippingFree,free,immediateDelivery,delivery,categoryFilter,cf,variants,var,rating'
        . ',minWeight,maxWeight,minWidth,maxWidth,minHeight,maxHeight,minLength,maxLength'
        . ',sFilterDate,sFilterAuthor,sFilterTags';

    public function up($modus)
    {
        if ($modus !== self::MODUS_INSTALL) {
            return;
        }

        $this->addSql(sprintf(
            "UPDATE `s_core_config_elements` SET `value` = %s WHERE `name` = 'seoqueryblacklist' AND `value` = %s",
            $this->connection->quote(serialize(self::NEW)),
            $this->connection->quote(serialize(self::OLD))
        ));
    }
}
