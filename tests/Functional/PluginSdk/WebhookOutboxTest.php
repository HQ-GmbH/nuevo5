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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Webhook\WebhookOutbox;
use Nuevo5\AdminApi\Webhook\WebhookSettings;
use Nuevo5\Components\Dbal\Connection as NuevoConnection;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Changes and their notes for the webhooks with real commits: both are saved or neither. Works with a record that does not
 * exist and removes its own rows, because the usual transaction around a test would hide what is tested here.
 */
class WebhookOutboxTest extends TestCase
{
    use ContainerTrait;

    private const WEBHOOK = 4294967295;

    private const RECORD = 2147483000;

    private NuevoConnection $connection;

    private ChangeCollector $changes;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(NuevoConnection::class, $connection);
        static::assertFalse($connection->isTransactionActive());
        $this->connection = $connection;
        $this->changes = $this->getContainer()->get(ChangeCollector::class);
        $this->changes->take(true);
        $connection->observeTransactions($this->changes);
        $this->useWebhooks([['id' => self::WEBHOOK, 'events' => ['article.updated' => 0], 'ignoredToken' => null]]);
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get('config')->offsetSet('searchRefreshStrategy', 3);
        $this->getContainer()->get(WebhookOutbox::class)->reset();
        $this->changes->take(true);
        $this->connection->executeStatement('DELETE e FROM s_nuevo5_webhook_event e INNER JOIN s_nuevo5_webhook_delivery d ON d.event_id = e.id WHERE d.webhook_id = ?', [self::WEBHOOK]);
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook_delivery WHERE webhook_id = ?', [self::WEBHOOK]);
        parent::tearDown();
    }

    public function testACommitLeavesOneEntryAndARollbackNone(): void
    {
        $this->connection->transactional(function (): void {
            $this->change('name');
            $this->connection->transactional(fn () => $this->change('active'));
            static::assertSame([], $this->fields(), 'not before the commit');
        });
        static::assertSame([['active', 'name']], $this->fields());

        $this->connection->beginTransaction();
        $this->change('name');
        $this->connection->rollBack();
        try {
            $this->connection->transactional(function (): void {
                $this->change('name');
                throw new RuntimeException('stop');
            });
        } catch (RuntimeException) {
        }
        static::assertCount(1, $this->fields());

        // The inner part is taken back, the outer one stays
        $this->connection->beginTransaction();
        $this->change('tax');
        $this->connection->beginTransaction();
        $this->change('price');
        $this->connection->rollBack();
        $this->connection->commit();
        static::assertSame(['tax'], $this->fields()[1]);
    }

    public function testWithoutATransactionAndInAGroup(): void
    {
        $this->change('name');
        static::assertSame([['name']], $this->fields());

        $this->changes->group(function (): void {
            $this->change('active');
            $this->connection->transactional(fn () => $this->change('price'));
            static::assertCount(1, $this->fields());
        });
        static::assertSame([['name'], ['active', 'price']], $this->fields());
    }

    /**
     * A shop without webhooks in use must not pay for them.
     */
    public function testNoQueryWithoutAWebhook(): void
    {
        $this->useWebhooks([]);
        $this->getContainer()->get('config')->offsetSet('searchRefreshStrategy', 2); // else the search wants to know as well
        static::assertFalse($this->changes->isActive());
        // The first look of a request asks the settings the shop has read anyway
        $this->getContainer()->get('config')->offsetSet(WebhookSettings::SETTING, false);
        $before = $this->queries();
        $this->change('name');
        $this->connection->transactional(fn () => $this->change('name'));
        $outbox = $this->getContainer()->get(WebhookOutbox::class);
        Closure::bind(static fn () => $outbox->webhooks = null, null, WebhookOutbox::class)();
        static::assertFalse($this->changes->isActive());
        // Only the question of this test itself
        static::assertSame(1, $this->queries() - $before);
        static::assertSame([], $this->fields());
    }

    private function change(string $field): void
    {
        $this->changes->record(ChangedEntity::Article, ChangeType::Updated, [self::RECORD], [$field]);
    }

    /**
     * @param list<array{id: int, events: array<string, int>, ignoredToken: int|null}> $webhooks
     */
    private function useWebhooks(array $webhooks): void
    {
        $outbox = $this->getContainer()->get(WebhookOutbox::class);
        Closure::bind(static function () use ($outbox, $webhooks): void {
            $outbox->webhooks = $webhooks;
            $outbox->readAt = time();
        }, null, WebhookOutbox::class)();
    }

    /**
     * @return list<list<string>> changed fields of every entry
     */
    private function fields(): array
    {
        return array_map(
            static function (mixed $payload): array {
                /** @var array{data: array{fields: list<string>}} $change */
                $change = json_decode((string) $payload, true, 16, \JSON_THROW_ON_ERROR);

                return $change['data']['fields'];
            },
            $this->connection->fetchFirstColumn('SELECT e.payload FROM s_nuevo5_webhook_delivery d INNER JOIN s_nuevo5_webhook_event e ON e.id = d.event_id WHERE d.webhook_id = ? ORDER BY d.id', [self::WEBHOOK])
        );
    }

    /**
     * Statements that read or write in this session of the database.
     */
    private function queries(): int
    {
        return (int) array_sum($this->connection->fetchAllKeyValue("SHOW SESSION STATUS WHERE Variable_name IN ('Com_select', 'Com_insert', 'Com_update', 'Com_delete', 'Com_show_status')"));
    }
}
