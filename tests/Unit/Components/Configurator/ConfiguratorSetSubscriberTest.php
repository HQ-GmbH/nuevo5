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

namespace Shopware\Tests\Unit\Components\Configurator;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use Nuevo5\Components\Configurator\ConfiguratorSetSubscriber;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\Article\Configurator\Set;
use stdClass;

class ConfiguratorSetSubscriberTest extends TestCase
{
    /**
     * @var EntityManagerInterface&MockObject
     */
    private EntityManagerInterface $entityManager;

    /**
     * @var UnitOfWork&Stub
     */
    private UnitOfWork $unitOfWork;

    /**
     * @var Connection&MockObject
     */
    private Connection $connection;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->unitOfWork = static::createStub(UnitOfWork::class);
        $this->connection = $this->createMock(Connection::class);
        $this->entityManager->method('getUnitOfWork')->willReturn($this->unitOfWork);
        $this->entityManager->method('getConnection')->willReturn($this->connection);
    }

    public function testRemovesUnusedSetOfDeletedArticle(): void
    {
        $set = $this->set(7, false);
        $this->unitOfWork->method('getScheduledEntityDeletions')->willReturn([new stdClass(), $this->product(3, $set)]);
        $this->unitOfWork->method('getScheduledEntityInsertions')->willReturn([]);
        $this->unitOfWork->method('getScheduledEntityUpdates')->willReturn([]);
        $this->connection->expects(static::once())->method('fetchFirstColumn')
            ->with(static::anything(), ['sets' => [7], 'articles' => [3]])
            ->willReturn([]);
        $this->entityManager->expects(static::once())->method('remove')->with(static::identicalTo($set));

        $this->subscriber();
    }

    public function testKeepsPublicSet(): void
    {
        $this->unitOfWork->method('getScheduledEntityDeletions')->willReturn([$this->product(3, $this->set(7, true))]);
        $this->connection->expects(static::never())->method('fetchFirstColumn');
        $this->entityManager->expects(static::never())->method('remove');

        $this->subscriber();
    }

    public function testKeepsSetUsedByOtherArticle(): void
    {
        $this->unitOfWork->method('getScheduledEntityDeletions')->willReturn([$this->product(3, $this->set(7, false))]);
        $this->unitOfWork->method('getScheduledEntityInsertions')->willReturn([]);
        $this->unitOfWork->method('getScheduledEntityUpdates')->willReturn([]);
        $this->connection->expects(static::once())->method('fetchFirstColumn')->willReturn(['7']);
        $this->entityManager->expects(static::never())->method('remove');

        $this->subscriber();
    }

    public function testKeepsSetGivenToArticleInSameFlush(): void
    {
        $set = $this->set(7, false);
        $this->unitOfWork->method('getScheduledEntityDeletions')->willReturn([$this->product(3, $set)]);
        $this->unitOfWork->method('getScheduledEntityInsertions')->willReturn([]);
        $this->unitOfWork->method('getScheduledEntityUpdates')->willReturn([$this->product(4, $set)]);
        $this->connection->expects(static::never())->method('fetchFirstColumn');
        $this->entityManager->expects(static::never())->method('remove');

        $this->subscriber();
    }

    public function testIgnoresArticleWithoutSet(): void
    {
        $this->unitOfWork->method('getScheduledEntityDeletions')->willReturn([$this->product(3, null)]);
        $this->connection->expects(static::never())->method('fetchFirstColumn');
        $this->entityManager->expects(static::never())->method('remove');

        $this->subscriber();
    }

    public function testSharedSetOfTwoDeletedArticlesIsRemovedOnce(): void
    {
        $set = $this->set(7, false);
        $this->unitOfWork->method('getScheduledEntityDeletions')->willReturn([$this->product(3, $set), $this->product(4, $set)]);
        $this->unitOfWork->method('getScheduledEntityInsertions')->willReturn([]);
        $this->unitOfWork->method('getScheduledEntityUpdates')->willReturn([]);
        $this->connection->expects(static::once())->method('fetchFirstColumn')
            ->with(static::anything(), ['sets' => [7], 'articles' => [3, 4]])
            ->willReturn([]);
        $this->entityManager->expects(static::once())->method('remove')->with(static::identicalTo($set));

        $this->subscriber();
    }

    private function subscriber(): void
    {
        (new ConfiguratorSetSubscriber())->onFlush(new OnFlushEventArgs($this->entityManager));
    }

    private function product(int $id, ?Set $set): Product
    {
        $product = new Product();
        (new ReflectionProperty(Product::class, 'id'))->setValue($product, $id);
        $product->setConfiguratorSet($set);

        return $product;
    }

    private function set(int $id, bool $public): Set
    {
        $set = new Set();
        (new ReflectionProperty(Set::class, 'id'))->setValue($set, $id);
        $set->setPublic($public);

        return $set;
    }
}
