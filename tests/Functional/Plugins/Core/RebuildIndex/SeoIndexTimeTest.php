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

namespace Shopware\Tests\Functional\Plugins\Core\RebuildIndex;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_SeoIndex;

/**
 * The time of the last SEO index is stored in one statement, so that requests at the same time do not collide.
 */
class SeoIndexTimeTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testAnExistingTimeIsReplacedInPlace(): void
    {
        $connection = static::getContainer()->get(Connection::class);
        $elementId = (int) $connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'routerlastupdate'");
        $connection->delete('s_core_config_values', ['element_id' => $elementId, 'shop_id' => 1]);
        $index = static::getContainer()->get('seoindex');
        static::assertInstanceOf(Shopware_Components_SeoIndex::class, $index);

        $index->setCachedTime('2026-12-01 10:00:00', $elementId, 1);
        $first = $this->stored($connection, $elementId);
        $index->setCachedTime('2026-12-02 11:00:00', $elementId, 1);
        $second = $this->stored($connection, $elementId);

        static::assertCount(1, $first);
        static::assertSame(serialize('2026-12-01 10:00:00'), $first[0]['value']);
        static::assertCount(1, $second);
        static::assertSame(serialize('2026-12-02 11:00:00'), $second[0]['value']);
        // Same row: nothing was deleted in between
        static::assertSame($first[0]['id'], $second[0]['id']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stored(Connection $connection, int $elementId): array
    {
        return $connection->fetchAllAssociative('SELECT id, value FROM s_core_config_values WHERE element_id = ? AND shop_id = 1', [$elementId]);
    }
}
