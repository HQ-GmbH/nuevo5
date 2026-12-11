<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Licensed under the GNU Affero General Public License, version 3, including
 * the additional permission under section 7 stated in license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Shopware\Tests\Functional\_sql\migrations;

use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3002Test extends TestCase
{
    use ContainerTrait;

    public function testDocumentTemplatesLoadNoLogoFromShopwareServers(): void
    {
        $count = (int) $this->getContainer()->get('dbal_connection')->fetchOne(
            "SELECT COUNT(*) FROM s_core_documents_box WHERE `value` LIKE '%assets.shopware.com%' OR `value` LIKE '%www.shopware.de/logo%'"
        );

        static::assertSame(0, $count);
    }
}
