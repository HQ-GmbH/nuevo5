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

namespace Shopware\Tests\Functional\PluginSdk;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use InvalidArgumentException;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Nuevo5\PluginSdk\Internal\StockChanger;
use Nuevo5\PluginSdk\Stock\StockChange;
use Nuevo5\PluginSdk\Stock\StockLimitException;
use Nuevo5\PluginSdk\Stock\StockWriter;
use Nuevo5\PluginSdk\Stock\UnknownVariantException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\EsBackendBundle\BacklogService;
use Shopware\Models\Article\Article;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Relative change of the stock by plugins; with a second connection: {@see ParallelWritesTest}.
 */
class StockWriterTest extends TestCase
{
    use ChangeListenerTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private int $id;

    private string $number;

    /**
     * @var list<array<string, mixed>>
     */
    private array $notified = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $row = $this->connection->fetchAssociative('SELECT id, ordernumber FROM s_articles_details ORDER BY id LIMIT 1');
        static::assertIsArray($row);
        $this->id = (int) $row['id'];
        $this->number = (string) $row['ordernumber'];
        $this->connection->update('s_articles_details', ['instock' => 10], ['id' => $this->id]);
    }

    public function testChangesByIdAndNumber(): void
    {
        $this->listen();
        $listener = new Enlight_Event_Handler_Default('product_stock_was_changed', function (Enlight_Event_EventArgs $args): void {
            $this->notified[] = ['number' => $args->get('number'), 'quantity' => $args->get('quantity'), 'previousStock' => $args->get('previousStock')];
        });
        $this->getContainer()->get('events')->registerListener($listener);
        try {
            $result = $this->writer()->changeById('AcmeStock', $this->id, new StockChange(-3));
            static::assertSame([$this->id, $this->number, 10, 7], [$result->variantId, $result->number, $result->before, $result->after]);
            $result = $this->writer()->changeByNumber('AcmeStock', $this->number, new StockChange(5));
            static::assertSame([$this->id, $this->number, 7, 12], [$result->variantId, $result->number, $result->before, $result->after]);
        } finally {
            $this->getContainer()->get('events')->removeListener($listener);
        }
        static::assertSame(12, $this->stock());
        // Pages and search index of the shop follow from this event; "quantity" as with an order
        static::assertSame([
            ['number' => $this->number, 'quantity' => 3, 'previousStock' => 10],
            ['number' => $this->number, 'quantity' => -5, 'previousStock' => 7],
        ], $this->notified);

        $changes = $this->changes();
        static::assertCount(1, $changes);
        static::assertSame([[$this->id], ['inStock']], [$changes[0]->ids, $changes[0]->fields]);
        static::assertSame([ChangeOriginKind::Plugin, 'AcmeStock'], [$changes[0]->origin->kind, $changes[0]->origin->name]);
    }

    public function testKeepsTheLimit(): void
    {
        $this->listen();
        static::assertSame(0, $this->writer()->changeById('AcmeStock', $this->id, new StockChange(-10, 0))->after);
        $this->heard();
        try {
            $this->writer()->changeById('AcmeStock', $this->id, new StockChange(-1, 0));
            static::fail('The stock must not fall below 0.');
        } catch (StockLimitException $exception) {
            static::assertSame([$this->id, $this->number, 0], [$exception->variantId, $exception->number, $exception->stock]);
        }
        static::assertSame([0, []], [$this->stock(), $this->heard()]);

        // Without a limit the stock becomes negative; an increase never fails because of the limit
        static::assertSame(-4, $this->writer()->changeById('AcmeStock', $this->id, new StockChange(-4))->after);
        static::assertSame(-2, $this->writer()->changeById('AcmeStock', $this->id, new StockChange(2, 0))->after);
        $this->heard();

        // Nothing to do
        $result = $this->writer()->changeById('AcmeStock', $this->id, new StockChange(0, 0));
        static::assertSame([-2, -2, []], [$result->before, $result->after, $this->heard()]);

        // The column would silently keep its highest value
        foreach ([2147483647 + 3, -2147483648, \PHP_INT_MAX, \PHP_INT_MIN] as $quantity) {
            try {
                $this->writer()->changeById('AcmeStock', $this->id, new StockChange($quantity));
                static::fail('The stock must stay in the range of the column.');
            } catch (StockLimitException $exception) {
                static::assertSame(-2, $exception->stock);
            }
        }
        static::assertSame(-2, $this->stock());
    }

    public function testUnknownVariants(): void
    {
        foreach ([fn () => $this->writer()->changeById('AcmeStock', 2147483000, new StockChange(1)), fn () => $this->writer()->changeByNumber('AcmeStock', 'n5 missing', new StockChange(1))] as $change) {
            try {
                $change();
                static::fail('The variant does not exist.');
            } catch (UnknownVariantException $exception) {
                static::assertContains($exception->variant, [2147483000, 'n5 missing']);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->writer()->changeById('', $this->id, new StockChange(1));
    }

    public function testRollsBackWithTheCaller(): void
    {
        $this->listen();
        try {
            $this->connection->transactional(function (): void {
                $this->writer()->changeById('AcmeStock', $this->id, new StockChange(-3));
                throw new RuntimeException('The plugin changed its mind.');
            });
        } catch (RuntimeException) {
        }
        static::assertSame([10, []], [$this->stock(), $this->heard()]);
    }

    public function testSearchIndexOfTheBackend(): void
    {
        $container = $this->getContainer();
        $changer = new StockChanger($this->connection, $container->get('events'), $container->get(ChangeReports::class), $container->get(OriginStack::class), new BacklogService($this->connection), true);
        $last = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM s_es_backend_backlog');
        $changer->apply($this->id, new StockChange(1));
        $articleId = (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE id = ?', [$this->id]);
        $rows = $this->connection->fetchAllAssociative('SELECT entity, entity_id FROM s_es_backend_backlog WHERE id > ?', [$last]);
        static::assertCount(1, $rows);
        static::assertSame([Article::class, $articleId], [$rows[0]['entity'], (int) $rows[0]['entity_id']]);
    }

    private function writer(): StockWriter
    {
        return $this->getContainer()->get(StockWriter::class);
    }

    private function stock(): int
    {
        return (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$this->id]);
    }
}
