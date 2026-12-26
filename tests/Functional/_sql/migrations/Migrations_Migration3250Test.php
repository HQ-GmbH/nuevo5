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
use Nuevo5\Components\Config\Secret\SecretEnvelope;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\Secret\SecretStorage;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3250Test extends TestCase
{
    use ContainerTrait;

    public function testEncryptedSecretsFitIntoTheColumns(): void
    {
        $length = \strlen(SecretEnvelope::seal(WebhookSignature::newSecret(), SecretStorage::CONTEXT_WEBHOOK, SecretKey::generate()));
        $columns = $this->getContainer()->get(Connection::class)->fetchAllAssociative(
            "SELECT CHARACTER_MAXIMUM_LENGTH AS length, COLLATION_NAME AS collation_name, IS_NULLABLE AS nullable
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_webhook' AND COLUMN_NAME IN ('secret', 'previous_secret')
              ORDER BY COLUMN_NAME DESC"
        );

        static::assertCount(2, $columns);
        foreach ($columns as $column) {
            static::assertGreaterThanOrEqual($length, (int) $column['length']);
            static::assertSame('utf8mb4_bin', $column['collation_name']);
        }
        static::assertSame(['NO', 'YES'], array_column($columns, 'nullable'));
    }
}
