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

namespace Shopware\Tests\Functional\Traits;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;

/**
 * For tests with AdminApiBehaviour that create content types.
 *
 * CREATE and ALTER TABLE commit the transaction around a test. Tests that change tables therefore call changeTables()
 * first; everything whose name starts with "n5test" is removed afterwards.
 */
trait ContentTypeBehaviour
{
    /**
     * @var array<string, mixed>|null row of the demo user, set while a test changes tables
     */
    private ?array $demoUser = null;

    protected function tearDown(): void
    {
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($this->getContainer()->get(ModelManager::class)->getRepository(Shop::class)->getActiveDefault());
        if ($this->demoUser === null) {
            return;
        }
        // The container outlives the test; later tests must not find the types there
        $provider = $this->getContainer()->get(TypeProvider::class);
        foreach (array_keys($provider->getTypes()) as $type) {
            if (str_starts_with((string) $type, 'n5test')) {
                $provider->removeType((string) $type);
            }
        }
        $connection = $this->connection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
        $tables = $connection->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE 's\\_custom\\_n5test%' OR TABLE_NAME LIKE 'nuevo5\\_deleted\\_n5test%')");
        foreach ($tables as $table) {
            $connection->executeStatement(sprintf('DROP TABLE `%s`', $table));
        }
        $connection->executeStatement("DELETE FROM s_content_types WHERE internalName LIKE 'n5test%'");
        $connection->executeStatement("DELETE FROM s_core_menu WHERE content_type LIKE 'n5test%'");
        $connection->executeStatement("DELETE r FROM s_core_acl_roles r INNER JOIN s_core_acl_resources a ON a.id = r.resourceID WHERE a.name LIKE 'customn5test%'");
        $connection->executeStatement("DELETE p FROM s_core_acl_privileges p INNER JOIN s_core_acl_resources a ON a.id = p.resourceID WHERE a.name LIKE 'customn5test%'");
        $connection->executeStatement("DELETE FROM s_core_acl_resources WHERE name LIKE 'customn5test%'");
        $connection->executeStatement("DELETE FROM s_core_snippets WHERE namespace LIKE '%/customn5test%' OR name LIKE 'CustomN5test%'");
        $connection->executeStatement("DELETE FROM s_core_translations WHERE objecttype LIKE 's\\_custom\\_n5test%'");
        $connection->executeStatement("DELETE FROM s_core_rewrite_urls WHERE org_path LIKE 'sViewport=CustomN5test%'");
        $connection->executeStatement("DELETE FROM s_attribute_configuration WHERE entity LIKE 'n5test%'");
        $columns = array_map(static fn (string $name): string => '`' . $name . '` = ?', array_keys($this->demoUser));
        $connection->executeStatement(sprintf('UPDATE s_core_auth SET %s WHERE id = ?', implode(', ', $columns)), [...array_values($this->demoUser), $this->demoUser['id']]);
        $this->demoUser = null;
        $this->getContainer()->get(ModelManager::class)->clear();
        $this->getContainer()->reset('acl');
        $connection->beginTransaction();
    }

    private function changeTables(): void
    {
        $this->connection()->rollBack();
        $user = $this->connection()->fetchAssociative("SELECT * FROM s_core_auth WHERE username = 'demo'");
        static::assertIsArray($user);
        $this->demoUser = $user;
        $this->signIn();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
