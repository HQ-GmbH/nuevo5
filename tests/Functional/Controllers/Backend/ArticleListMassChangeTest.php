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
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Shopware\Components\MultiEdit\Resource\Product\BatchProcess;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Mass change of the classic product overview: values the columns cannot store.
 */
class ArticleListMassChangeTest extends ControllerTestCase
{
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        $this->connection = Shopware()->Container()->get(Connection::class);
        $this->variantId = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles_details');
        $this->connection->update('s_articles_details', ['suppliernumber' => 'N5'], ['id' => $this->variantId]);
    }

    protected function tearDown(): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth(false);
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl(false);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function operators(): iterable
    {
        foreach (['append', 'prepend', 'removeString', 'set'] as $operator) {
            yield $operator => [$operator];
        }
    }

    #[DataProvider('operators')]
    public function testEmojiIsRefusedBeforeAnyChange(string $operator): void
    {
        $stock = $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$this->variantId]);
        $operations = [
            ['column' => 'Detail.inStock', 'operator' => 'set', 'value' => (string) ($stock + 7)],
            ['column' => 'Article.description', 'operator' => $operator, 'value' => 'neu 😀'],
        ];
        $queues = $this->connection->fetchOne('SELECT COUNT(*) FROM s_multi_edit_queue');
        $backups = $this->connection->fetchOne('SELECT COUNT(*) FROM s_multi_edit_backup');

        $answer = $this->createQueue($operations);
        static::assertFalse($answer['success']);
        static::assertStringContainsStringIgnoringCase('emojis', $answer['message']);
        static::assertSame($queues, $this->connection->fetchOne('SELECT COUNT(*) FROM s_multi_edit_queue'));
        static::assertSame($backups, $this->connection->fetchOne('SELECT COUNT(*) FROM s_multi_edit_backup'));

        // A queue from before the update, or a plugin
        $batch = Shopware()->Container()->get('multi_edit.product.batch_process');
        static::assertInstanceOf(BatchProcess::class, $batch);
        try {
            $batch->updateDetails([$this->variantId], $operations);
            static::fail('The value was accepted.');
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('This step changed nothing', $exception->getMessage());
        }
        static::assertSame($stock, $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$this->variantId]));
    }

    public function testOtherCharactersAreStillChanged(): void
    {
        $answer = $this->createQueue([['column' => 'Detail.supplierNumber', 'operator' => 'append', 'value' => ' Größe € ✓']]);
        static::assertTrue($answer['success']);
        static::assertSame(1, $answer['data']['totalCount']);
        $backupId = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_multi_edit_backup');

        try {
            $result = Shopware()->Container()->get('multi_edit.product')->batchProcess($answer['data']['queueId']);
            static::assertTrue($result['done']);
            static::assertSame('N5 Größe € ✓', $this->connection->fetchOne('SELECT suppliernumber FROM s_articles_details WHERE id = ?', [$this->variantId]));
        } finally {
            Shopware()->Container()->get('multi_edit.product')->deleteBackup($backupId);
        }
    }

    /**
     * @param list<array{column: string, operator: string, value: string}> $operations
     *
     * @return array<string, mixed>
     */
    private function createQueue(array $operations): array
    {
        $filter = [
            ['type' => 'attribute', 'token' => 'DETAIL.ID'],
            ['type' => 'binaryOperators', 'token' => '='],
            ['type' => 'values', 'token' => (string) $this->variantId],
        ];
        $this->Request()->setMethod('POST');
        $this->Request()->setPost([
            'resource' => 'product',
            'filterArray' => json_encode($filter),
            'operations' => json_encode($operations),
            'offset' => 0,
            'limit' => 100,
        ]);
        $this->dispatch('/backend/ArticleList/createQueue');

        return $this->View()->getAssign();
    }
}
