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

namespace Shopware\Tests\Functional\_sql\migrations;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3171Test extends TestCase
{
    use ContainerTrait;

    private const OLD = 'Nur bei einer unentgeltlichen Haltbarkeitsgarantie von mehr als zwei Jahren für die gesamte Ware, z. B. 5 oder 3,5';

    private const NEW = 'Nur bei einer Haltbarkeitsgarantie von mehr als zwei Jahren für die gesamte Ware, die ohne zusätzliche Kosten gewährt wird, z. B. 5 oder 3,5';

    public function testHelpTextHasTheNewWording(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $help = $connection->fetchOne("SELECT help_text FROM s_attribute_configuration WHERE table_name = 's_articles_attributes' AND column_name = 'nuevo5_guarantee_years'");
        static::assertSame(self::NEW, $help);
        static::assertStringNotContainsString('unentgeltlich', (string) $help);
    }

    public function testOnlyTheOriginalWordingIsReplaced(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $connection->beginTransaction();

        try {
            $sql = "SELECT help_text FROM s_attribute_configuration WHERE table_name = 's_articles_attributes' AND column_name = 'nuevo5_guarantee_years'";
            $update = "UPDATE s_attribute_configuration SET help_text = :help WHERE table_name = 's_articles_attributes' AND column_name = 'nuevo5_guarantee_years' AND help_text = :old";

            // Own text of the shop owner: kept
            $connection->executeStatement("UPDATE s_attribute_configuration SET help_text = 'Eigener Text' WHERE table_name = 's_articles_attributes' AND column_name = 'nuevo5_guarantee_years'");
            static::assertSame(0, (int) $connection->executeStatement($update, ['help' => self::NEW, 'old' => self::OLD]));
            static::assertSame('Eigener Text', $connection->fetchOne($sql));

            // Original wording: replaced
            $connection->executeStatement("UPDATE s_attribute_configuration SET help_text = :old WHERE table_name = 's_articles_attributes' AND column_name = 'nuevo5_guarantee_years'", ['old' => self::OLD]);
            static::assertSame(1, (int) $connection->executeStatement($update, ['help' => self::NEW, 'old' => self::OLD]));
            static::assertSame(self::NEW, $connection->fetchOne($sql));
        } finally {
            $connection->rollBack();
        }
    }
}
