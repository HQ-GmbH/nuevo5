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

namespace Nuevo5\AdminApi\Shop;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Usage\UsageCheck;

/**
 * Deletes a shop for the classic form and the REST API, with the rules of the new backend: the default shop, the first
 * shop and shops in use stay. Both have no way to ask, so settings, translations and texts of the shop are deleted
 * without a confirmation. The new backend asks for the password if the shop is active; the REST API cannot, and refuses.
 */
final class ShopDeletion
{
    private const BASE_SHOP = 1;

    public function __construct(
        private readonly Connection $connection,
        private readonly ShopReader $reader,
        private readonly UsageCheck $usageCheck,
        private readonly ShopWriter $writer,
    ) {
    }

    /**
     * @throws ProblemException 404, or 409 with the code "default_shop", "in_use" or "active"
     */
    public function delete(int $id, bool $onlyInactive = false): void
    {
        $deleted = $this->connection->transactional(function () use ($id, $onlyInactive): ShopData {
            $shop = $this->reader->all(true)[$id] ?? throw ProblemException::notFound('Unknown shop.');
            if ($shop->default || $id === self::BASE_SHOP) {
                throw new ProblemException(409, 'Conflict', 'The default shop cannot be deleted.', extensions: ['code' => 'default_shop']);
            }
            $this->usageCheck->assertDeletable('shop', $id, true);
            if ($onlyInactive && $shop->active) {
                throw new ProblemException(409, 'Conflict', 'The shop is active.', extensions: ['code' => 'active']);
            }
            $this->writer->delete($id);

            return $shop;
        });
        $this->writer->clearCaches($deleted, null);
    }
}
