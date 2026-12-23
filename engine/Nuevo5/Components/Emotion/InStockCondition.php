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

namespace Nuevo5\Components\Emotion;

use Shopware\Bundle\SearchBundle\ConditionInterface;

/**
 * Only articles with a variant that can be ordered (no sold-out clearance article), whatever the shop setting
 * "hideNoInStock" says: the condition of the core (IsAvailableCondition) only checks the stock with this setting on. It is
 * about the article, so it never chooses another variant of it.
 */
final class InStockCondition implements ConditionInterface
{
    public function getName(): string
    {
        return 'nuevo5_in_stock';
    }
}
