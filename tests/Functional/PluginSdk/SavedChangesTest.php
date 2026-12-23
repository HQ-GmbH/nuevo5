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

use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Nuevo5\Components\Newsletter\NewsletterUnsubscriber;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Nuevo5\PluginSdk\Internal\DoctrineChanges;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Nuevo5\PluginSdk\Internal\RunOrigin;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Bundle\AttributeBundle\Service\DataPersister;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Order as OrderResource;
use Shopware\Components\ConfigWriter;
use Shopware\Components\MultiEdit\Resource\Product\Backup;
use Shopware\Components\MultiEdit\Resource\Product\BatchProcess;
use Shopware\Components\Privacy\PrivacyService;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Supplier;
use Shopware\Models\Customer\Address;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\AdminApi\AdminApiRequestTrait;
use Shopware\Tests\Unit\PluginSdk\ChangeWorld;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;

/**
 * What plugins hear of when records are saved through models, resources, the Admin API and SQL of the core.
 */
class SavedChangesTest extends TestCase
{
    use AdminApiRequestTrait;
    use ChangeListenerTrait;

    public function testArticleWithManyVariants(): void
    {
        $sizes = array_map(static fn (int $number): array => ['name' => 'S' . $number], range(1, 201));
        $this->listen();
        $article = $this->articles()->create([
            'name' => 'n5 changes',
            'active' => true,
            'tax' => 19,
            'supplier' => 'n5 changes manufacturer',
            'mainDetail' => ['number' => 'n5-changes-1', 'inStock' => 1, 'configuratorOptions' => [['group' => 'n5 size', 'option' => 'S1']]],
            'configuratorSet' => ['name' => 'n5 changes', 'groups' => [['name' => 'n5 size', 'options' => $sizes]]],
            'variants' => array_map(static fn (int $number): array => [
                'number' => 'n5-changes-' . $number,
                'inStock' => $number,
                'configuratorOptions' => [['group' => 'n5 size', 'option' => 'S' . $number]],
                'prices' => [['customerGroupKey' => 'EK', 'price' => 10]],
            ], range(2, 201)),
        ]);
        $id = (int) $article->getId();
        $changes = $this->changes();
        $variants = array_values(array_filter($changes, static fn (EntityChange $change): bool => $change->entity === ChangedEntity::Variant));
        static::assertSame([100, 100, 1], array_map(static fn (EntityChange $change): int => \count($change->ids), $variants));
        $ids = array_merge(...array_map(static fn (EntityChange $change): array => $change->ids, $variants));
        static::assertEqualsCanonicalizing($this->ids('SELECT id FROM s_articles_details WHERE articleID = ?', $id), $ids);
        static::assertSame(['created'], array_values(array_unique(array_map(static fn (EntityChange $change): string => $change->type->value, $changes))));
        static::assertCount(5, $changes);

        // Deleted variants and articles: partly with queries past the models
        $this->articles()->delete($id);
        $changes = $this->changes();
        $deleted = array_filter($changes, static fn (EntityChange $change): bool => $change->entity === ChangedEntity::Variant && $change->type->value === 'deleted');
        static::assertEqualsCanonicalizing($ids, array_merge(...array_map(static fn (EntityChange $change): array => $change->ids, $deleted)));
        static::assertContains('article deleted ' . $id, array_map(ChangeWorld::line(...), $changes));
    }

    public function testFieldsOfAnArticle(): void
    {
        [$id, $variantId] = $this->article();
        $this->listen();
        $this->articles()->update($id, ['name' => 'n5 changed']);
        static::assertSame(['article updated ' . $id . ' name'], $this->heard());

        $this->articles()->update($id, [
            'categories' => [['id' => 5]],
            'mainDetail' => ['prices' => [['customerGroupKey' => 'EK', 'price' => 12]], 'attribute' => ['attr1' => 'x']],
        ]);
        $heard = $this->heard();
        static::assertCount(2, $heard);
        static::assertStringStartsWith('article updated ' . $id . ' ', $heard[0]);
        static::assertStringContainsString('categories', $heard[0]);
        static::assertStringContainsString('attribute', $heard[0]);
        static::assertStringContainsString('prices', $heard[1]);

        // Nothing changed
        $models = Shopware()->Models();
        $article = $models->find(Article::class, $id);
        static::assertInstanceOf(Article::class, $article);
        $article->setChanged();
        $models->flush();
        static::assertSame([], $this->heard());

        $translation = Shopware()->Container()->get(Shopware_Components_Translation::class);
        $translation->write(2, 'article', $id, ['txtArtikel' => 'n5']);
        $translation->write(2, 'variant', $variantId, ['txtzusatztxt' => 'n5']);
        $translation->write(2, 'config_payment', 1, ['x' => 'y'], true);
        static::assertSame(['article updated ' . $id . ' translations', 'variant updated ' . $variantId . ' translations'], $this->heard());
        $translation->delete(2, 'article', $id);
        $translation->delete(2, 'article', $id);
        static::assertSame(['article updated ' . $id . ' translations'], $this->heard());
    }

    /**
     * flush() begins its own transaction after it has dispatched onFlush.
     */
    public function testAFailedFlushIsNotReported(): void
    {
        [$id] = $this->article();
        $this->listen();
        $events = new EventManager();
        $events->addEventSubscriber(new DoctrineChanges(Shopware()->Container()->get(ChangeCollector::class), new NullLogger()));
        $events->addEventListener(Events::postPersist, new class() {
            public bool $fails = true;

            public function postPersist(): void
            {
                if ($this->fails) {
                    throw new RuntimeException('Broken subscriber.');
                }
            }
        });
        $models = new EntityManager($this->connection, Shopware()->Models()->getConfiguration(), $events);
        $article = $models->find(Article::class, $id);
        static::assertInstanceOf(Article::class, $article);
        $article->setName('n5 changed');
        $supplier = new Supplier();
        $supplier->setName('n5 broken');
        $models->persist($supplier);
        try {
            $models->flush();
            static::fail('The flush has to fail.');
        } catch (RuntimeException $exception) {
            static::assertSame('Broken subscriber.', $exception->getMessage());
        }
        static::assertSame([], $this->heard());
        static::assertSame('n5 changes', $this->connection->fetchOne('SELECT name FROM s_articles WHERE id = ?', [$id]));
    }

    public function testAFlushWithoutChangesLeavesNothingBehind(): void
    {
        [$id] = $this->article();
        $models = Shopware()->Models();
        $article = $models->find(Article::class, $id);
        static::assertInstanceOf(Article::class, $article);
        $this->listen();
        $models->flush();
        $models->remove($article);
        $this->connection->beginTransaction();
        $this->connection->commit();
        $models->clear();
        static::assertSame([], $this->heard());
    }

    public function testCustomer(): void
    {
        $models = Shopware()->Models();
        $id = (int) $this->connection->fetchOne("SELECT id FROM s_user WHERE email = 'test@example.com'");
        $this->listen();
        $customer = $models->find(Customer::class, $id);
        static::assertInstanceOf(Customer::class, $customer);
        // Signing in
        $customer->setLastLogin('2026-01-01 10:00:00');
        $customer->setFailedLogins(1);
        $models->flush();
        static::assertSame([], $this->heard());

        $customer->setFirstname('N5');
        $address = $customer->getDefaultBillingAddress();
        static::assertInstanceOf(Address::class, $address);
        $address->setCity('N5');
        $models->flush();
        static::assertSame(['customer updated ' . $id . ' addresses,firstname'], $this->heard());

        $this->connection->update('s_user', ['newsletter' => 1], ['id' => $id]);
        Shopware()->Container()->get(NewsletterUnsubscriber::class)->unsubscribe('test@example.com');
        static::assertSame(['customer updated ' . $id . ' newsletter'], $this->heard());
        Shopware()->Container()->get(NewsletterUnsubscriber::class)->unsubscribe('test@example.com');
        static::assertSame([], $this->heard());

        $this->connection->update('s_user', ['accountmode' => 1, 'firstlogin' => '2000-01-01'], ['id' => $id]);
        $this->connection->executeStatement('DELETE FROM s_order WHERE userID = ?', [$id]);
        (new PrivacyService($this->connection, Shopware()->Container()->get(ChangeReports::class)))->cleanupGuestUsers(12);
        static::assertContains('customer deleted ' . $id, $this->heard());
    }

    /**
     * The old order class, the Admin API and the old REST API save differently, but say the same.
     */
    public function testStatusOfAnOrder(): void
    {
        $id = $this->order(0);
        $module = Shopware()->Modules()->Order();
        $this->listen();
        $module->setOrderStatus($id, 1);
        $module->setPaymentStatus($id, 12);
        static::assertSame(['order updated ' . $id . ' orderStatus,paymentStatus [0,1,17,12]'], $this->heard());

        $this->connection->update('s_order', ['status' => 0, 'cleared' => 17, 'changed' => '2026-01-01 10:00:00'], ['id' => $id]);
        Shopware()->Models()->clear();
        $this->loginAsAdministrator();
        $this->heard();
        $this->call(200, 'PUT', '/v1/orders/' . $id . '/status', ['changed' => '2026-01-01 10:00:00', 'orderStatusId' => 1, 'paymentStatusId' => 12]);
        static::assertSame(['order updated ' . $id . ' orderStatus,paymentStatus [0,1,17,12]'], $this->heard());

        // The REST API of Shopware 5
        $this->connection->update('s_order', ['status' => 0, 'cleared' => 17], ['id' => $id]);
        Shopware()->Models()->clear();
        $resource = Shopware()->Container()->get(OrderResource::class);
        $resource->setManager(Shopware()->Models());
        $resource->update($id, ['orderStatusId' => 1, 'paymentStatusId' => 12]);
        static::assertSame(['order updated ' . $id . ' orderStatus,paymentStatus [0,1,17,12]'], $this->heard());
    }

    public function testCancelledOrdersAreNoOrders(): void
    {
        $id = $this->order(-1);
        $this->listen();
        Shopware()->Container()->get(DataPersister::class)->persist(['attribute1' => 'x'], 's_order_attributes', $id);
        static::assertSame([], $this->heard());

        Shopware()->Modules()->Order()->setOrderStatus($id, 0);
        static::assertSame(['order created ' . $id], $this->heard());

        $second = $this->order(-1);
        $models = Shopware()->Models();
        $order = $models->find(Order::class, $second);
        static::assertInstanceOf(Order::class, $order);
        $order->setInternalComment('x');
        $models->flush();
        static::assertSame([], $this->heard());
        $models->remove($order);
        $models->flush();
        static::assertSame([], $this->heard());
    }

    public function testFreeTextFields(): void
    {
        [$articleId, $variantId] = $this->article();
        $orderId = $this->order(0);
        $supplierId = (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles WHERE id = ?', [$articleId]);
        $priceId = (int) $this->connection->fetchOne('SELECT id FROM s_articles_prices WHERE articledetailsID = ?', [$variantId]);
        $customerId = (int) $this->connection->fetchOne("SELECT id FROM s_user WHERE email = 'test@example.com'");
        $addressId = (int) $this->connection->fetchOne('SELECT id FROM s_user_addresses WHERE user_id = ?', [$customerId]);
        $persister = Shopware()->Container()->get(DataPersister::class);
        $this->listen();
        foreach ([
            ['s_articles_attributes', $variantId, ['article updated ' . $articleId . ' attribute', 'variant updated ' . $variantId . ' attribute']],
            ['s_articles_supplier_attributes', $supplierId, ['manufacturer updated ' . $supplierId . ' attribute']],
            ['s_articles_prices_attributes', $priceId, ['variant updated ' . $variantId . ' prices']],
            ['s_order_attributes', $orderId, ['order updated ' . $orderId . ' attribute']],
            ['s_user_attributes', $customerId, ['customer updated ' . $customerId . ' attribute']],
            ['s_user_addresses_attributes', $addressId, ['customer updated ' . $customerId . ' addresses']],
            ['s_categories_attributes', 5, []],
        ] as [$table, $key, $expected]) {
            $column = (string) $this->connection->fetchOne(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND DATA_TYPE IN ('text', 'mediumtext', 'varchar') ORDER BY ORDINAL_POSITION LIMIT 1",
                [$table]
            );
            if ($column === '') {
                continue;
            }
            $persister->persist([$column => 'x'], $table, $key);
            static::assertSame($expected, $this->heard(), $table);
        }
    }

    /**
     * Mass changes of the classic backend work with DQL.
     */
    public function testClassicMassChange(): void
    {
        [$articleId, $variantId] = $this->article();
        $batch = Shopware()->Container()->get('multi_edit.product.batch_process');
        static::assertInstanceOf(BatchProcess::class, $batch);
        $this->listen();
        foreach ([
            ['detail.inStock', '5', ['variant updated ' . $variantId . ' inStock']],
            ['article.pseudoSales', '7', ['article updated ' . $articleId . ' pseudoSales']],
            ['price.price', '9', ['variant updated ' . $variantId . ' prices']],
            ['supplier.link', 'x', ['manufacturer updated 1 link']],
            ['attribute.attr1', 'x', ['article updated ' . $articleId . ' attribute', 'variant updated ' . $variantId . ' attribute']],
        ] as [$column, $value, $expected]) {
            $batch->applyOperations([['column' => $column, 'operator' => 'set', 'value' => $value]], [$variantId]);
            static::assertSame($expected, $this->heard(), $column);
        }
    }

    /**
     * Undoing a mass change of the classic backend runs the saved rows as SQL.
     */
    public function testRestoredBackupOfAMassChange(): void
    {
        [$articleId, $variantId] = $this->article();
        $this->connection->update('s_articles', ['description' => "it's (1, 'x'),(2, 'y') \\"], ['id' => $articleId]);
        $backup = Shopware()->Container()->get(Backup::class);
        foreach ([
            [['article.pseudoSales', 'article.description'], ['article updated ' . $articleId]],
            [['detail.inStock'], ['variant updated ' . $variantId]],
            [['price.price'], ['variant updated ' . $variantId . ' prices']],
            [['attribute.attr1'], ['article updated ' . $articleId . ' attribute', 'variant updated ' . $variantId . ' attribute']],
        ] as [$columns, $expected]) {
            $operations = array_map(static fn (string $column): array => ['column' => $column, 'operator' => 'set', 'value' => '1'], $columns);
            $backup->create([$variantId], $operations, true, 987654);
            $backup->finishBackup('n5', $operations, 1, 987654);
            $id = (int) $this->connection->fetchOne("SELECT MAX(id) FROM s_multi_edit_backup WHERE filter_string = 'n5'");
            $this->listen();
            try {
                $backup->restore($id);
                static::assertSame($expected, $this->heard(), $columns[0]);
            } finally {
                $backup->delete($id);
            }
        }
    }

    public function testSettings(): void
    {
        $element = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'shopName'");
        $this->listen();
        (new ConfigWriter($this->connection, Shopware()->Container()->get(ChangeReports::class)))->save('shopName', 'n5');
        static::assertSame(['setting updated ' . $element . ' shopName'], $this->heard());
    }

    public function testDeletedGroups(): void
    {
        [$articleId, $variantId] = $this->article();
        $this->loginAsAdministrator();
        $prices = (int) $this->call(201, 'POST', '/v1/price-groups', ['name' => 'n5'])['id'];
        $set = (int) $this->call(201, 'POST', '/v1/property-sets', ['name' => 'n5'])['id'];
        $group = $this->call(201, 'POST', '/v1/customer-groups', ['key' => 'N5C', 'name' => 'n5']);
        $this->connection->update('s_articles', ['pricegroupID' => $prices, 'pricegroupActive' => 0, 'filtergroupID' => $set], ['id' => $articleId]);
        $this->connection->insert('s_articles_prices', ['pricegroup' => 'N5C', '`from`' => 1, '`to`' => 'beliebig', 'articleID' => $articleId, 'articledetailsID' => $variantId, 'price' => 5]);
        $this->connection->insert('s_articles_avoid_customergroups', ['articleID' => $articleId, 'customergroupID' => (int) $group['id']]);
        $this->listen();
        $this->send('DELETE', '/v1/price-groups/' . $prices);
        static::assertSame(['article updated ' . $articleId . ' priceGroup'], $this->heard());
        $this->send('DELETE', '/v1/property-sets/' . $set . '?force=1');
        static::assertSame(['article updated ' . $articleId . ' propertyGroup'], $this->heard());
        $this->send('DELETE', '/v1/customer-groups/' . $group['id'] . '?force=1');
        static::assertSame(['article updated ' . $articleId . ' customerGroups', 'variant updated ' . $variantId . ' prices'], $this->heard());
    }

    public function testDocumentOfAnOrder(): void
    {
        $id = $this->order(0);
        $type = (int) $this->connection->fetchOne("SELECT id FROM s_core_documents WHERE `key` = 'delivery_note'");
        $this->connection->insert('s_order_documents', ['date' => '2026-01-01', 'type' => $type, 'userID' => 1, 'orderID' => $id, 'amount' => 1, 'docID' => '1', 'hash' => 'n5missing']);
        $document = (int) $this->connection->lastInsertId();
        $this->loginAsAdministrator();
        $this->listen();
        static::assertSame(204, $this->send('DELETE', '/v1/orders/' . $id . '/documents/' . $document)->getStatusCode());
        static::assertSame(['order updated ' . $id . ' documents'], $this->heard());
    }

    public function testOrigins(): void
    {
        $supplier = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles_supplier');
        $this->loginAsAdministrator();
        $this->listen();
        $this->call(200, 'PUT', '/v1/manufacturers/' . $supplier, ['changed' => null, 'force' => true, 'name' => 'n5 one']);
        $origin = $this->changes()[0]->origin;
        static::assertSame([ChangeOriginKind::User, 'demo', null], [$origin->kind, $origin->name, $origin->tokenId]);

        $this->signOut();
        $token = Shopware()->Container()->get(IntegrationTokenRepository::class)->create('n5 ERP', 1, null, null);
        $response = Shopware()->Container()->get(AdminApiHandler::class)->handle(Request::create(
            '/admin-api/v1/manufacturers/' . $supplier,
            'PUT',
            [],
            [],
            [],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $token['token'], 'CONTENT_TYPE' => 'application/json'],
            '{"changed": null, "force": true, "name": "n5 two"}'
        ));
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $origin = $this->changes()[0]->origin;
        static::assertSame([ChangeOriginKind::Token, 'n5 ERP', $token['id']], [$origin->kind, $origin->name, $origin->tokenId]);

        // Imports and mass changes in the background
        $origins = Shopware()->Container()->get(OriginStack::class);
        $runs = new RunOrigin($origins, Shopware()->Container()->get(ChangeCollector::class), $this->connection);
        $userId = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        foreach ([
            [$userId, 'Demo user', ChangeOriginKind::User, 'demo'],
            [null, 'n5 ERP', ChangeOriginKind::Token, 'n5 ERP'],
            [null, 'Konsole', ChangeOriginKind::Console, ''],
        ] as [$user, $userName, $kind, $name]) {
            $this->connection->insert('s_nuevo5_article_mass_edit_runs', ['type' => 'import', 'user_id' => $user, 'user_name' => $userName, 'created_at' => '2026-01-01', 'status' => 'open', 'source' => '[]', 'operations' => '[]', 'total' => 1]);
            $origin = $runs->during((int) $this->connection->lastInsertId(), $origins->current(...));
            static::assertSame([$kind, $name], [$origin->kind, $origin->name]);
        }
    }

    private function articles(): ArticleResource
    {
        $resource = Shopware()->Container()->get(ArticleResource::class);
        $resource->setManager(Shopware()->Models());

        return $resource;
    }

    /**
     * @return array{int, int} ids of the article and its variant
     */
    private function article(): array
    {
        $article = $this->articles()->create([
            'name' => 'n5 changes',
            'active' => true,
            'tax' => 19,
            'supplierId' => 1,
            'mainDetail' => ['number' => 'n5-changes', 'inStock' => 1, 'prices' => [['customerGroupKey' => 'EK', 'price' => 10]]],
        ]);
        Shopware()->Models()->clear();

        return [(int) $article->getId(), (int) $this->connection->fetchOne("SELECT id FROM s_articles_details WHERE ordernumber = 'n5-changes'")];
    }

    private function order(int $status): int
    {
        $this->connection->insert('s_order', [
            'userID' => 1, 'ordernumber' => 'n5-' . bin2hex(random_bytes(4)), 'invoice_amount' => 100, 'invoice_amount_net' => 84,
            'invoice_shipping' => 0, 'invoice_shipping_net' => 0, 'ordertime' => '2026-01-01 10:00:00', 'status' => $status,
            'cleared' => 17, 'paymentID' => 4, 'net' => 0, 'taxfree' => 0, 'language' => '1', 'dispatchID' => 9,
            'currency' => 'EUR', 'currencyFactor' => 1, 'subshopID' => 1, 'transactionID' => '', 'comment' => '',
            'customercomment' => '', 'internalcomment' => '', 'partnerID' => '', 'temporaryID' => '', 'referer' => '', 'trackingcode' => '',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return list<int>
     */
    private function ids(string $sql, int $id): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn($sql, [$id]));
    }
}
