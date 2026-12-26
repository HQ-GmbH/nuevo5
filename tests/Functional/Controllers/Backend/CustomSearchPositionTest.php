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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Order of the filters and sortings in the classic settings.
 */
class CustomSearchPositionTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function kinds(): iterable
    {
        yield 'filters' => ['customFacet', 's_search_custom_facet'];
        yield 'sortings' => ['customSorting', 's_search_custom_sorting'];
    }

    #[DataProvider('kinds')]
    public function testRowGoesWhereItWasDropped(string $controller, string $table): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $ids = $this->ids($table);
        static::assertGreaterThan(3, \count($ids));
        [$first, $second, $third] = $ids;

        // Up and down, before and after another row
        static::assertTrue($this->callBackend($controller . '/changePosition', ['id' => $first, 'position' => 3, 'targetId' => $second, 'dropPosition' => 'after'])['success']);
        static::assertSame([$second, $first, $third], \array_slice($this->ids($table), 0, 3));
        static::assertTrue($this->callBackend($controller . '/changePosition', ['id' => $third, 'position' => 0, 'targetId' => $second, 'dropPosition' => 'before'])['success']);
        static::assertSame([$third, $second, $first], \array_slice($this->ids($table), 0, 3));
        static::assertSame(range(1, \count($ids)), array_map('intval', $connection->fetchFirstColumn(\sprintf('SELECT position FROM %s ORDER BY position', $table))));

        // Callers with the position alone: behind all rows up to it
        static::assertTrue($this->callBackend($controller . '/changePosition', ['id' => $third, 'position' => 2])['success']);
        static::assertSame([$second, $third, $first], \array_slice($this->ids($table), 0, 3));
        static::assertFalse($this->callBackend($controller . '/changePosition', ['id' => 999999, 'position' => 2])['success']);
        static::assertCount(\count($ids), $this->ids($table));
    }

    /**
     * @return list<int>
     */
    private function ids(string $table): array
    {
        return array_map('intval', $this->getContainer()->get(Connection::class)->fetchFirstColumn(\sprintf('SELECT id FROM %s ORDER BY position, id', $table)));
    }
}
