<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use DateTime;
use Enlight_Components_Test_Controller_TestCase;
use Nuevo5\AdminApi\Audit\BackendLogDeletion;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use PHPUnit\Framework\Attributes\Depends;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;

class LogTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;

    /**
     * Standard set up for every test - just disable auth
     */
    public function setUp(): void
    {
        parent::setUp();
        // Disable auth and acl
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    /**
     * Tests the getLogsAction()
     * to test if reading the logs is working
     */
    public function testGetLogs()
    {
        /* @var \Enlight_Controller_Response_ResponseTestCase */
        $this->dispatch('backend/log/getLogs');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('total', $jsonBody);
        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
    }

    /**
     * This test tests the creating of a new log.
     * This function is called before testDeleteLogs
     */
    public function testCreateLog()
    {
        Shopware()->Container()->get(\Doctrine\DBAL\Connection::class)->beginTransaction();

        $this->Request()->setClientIp('10.0.0.3', false);
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(
            [
                'type' => 'backend',
                'key' => 'Log',
                'text' => 'DummyText',
                'date' => (new DateTime('now'))->format('Y-m-d H:i:s'),
                'user' => 'Administrator',
                'value4' => '',
            ]
        );

        $this->dispatch('backend/logger/createLog');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertArrayHasKey('id', $jsonBody['data']);

        return $jsonBody['data']['id'];
    }

    /**
     * This test-method tests the deleting of a log.
     *
     * @param string $lastId
     */
    #[Depends('testCreateLog')]
    public function testDeleteLogs($lastId)
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $lastId]);

        $this->dispatch('backend/log/deleteLogs');

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('success', $jsonBody);
        static::assertArrayHasKey('data', $jsonBody);

        Shopware()->Container()->get(\Doctrine\DBAL\Connection::class)->rollBack();
    }

    /**
     * This test tests the creating of a new log.
     * This function is called before testDeleteLogs
     */
    public function testCreateDeprecatedLog()
    {
        Shopware()->Container()->get(\Doctrine\DBAL\Connection::class)->beginTransaction();

        $this->Request()->setClientIp('10.0.0.3', false);
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(
            [
                'type' => 'backend',
                'key' => 'Log',
                'text' => 'DummyText',
                'date' => (new DateTime('now'))->format('Y-m-d H:i:s'),
                'user' => 'Administrator',
                'value4' => '',
            ]
        );

        $this->dispatch('backend/log/createLog');
        static::assertTrue($this->View()->success);

        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertArrayHasKey('id', $jsonBody['data']);

        Shopware()->Container()->get(\Doctrine\DBAL\Connection::class)->rollBack();
    }

    /**
     * As in the new backend: traces of exports and deletions stay, a deletion leaves a trace.
     */
    public function testEntriesAboutExportsAndDeletionsAreKept(): void
    {
        $connection = Shopware()->Container()->get(\Doctrine\DBAL\Connection::class);
        $connection->beginTransaction();
        try {
            $ids = [];
            foreach (['Log', ListExportLog::KEY, BackendLogDeletion::KEY, 'Log'] as $index => $key) {
                $connection->insert('s_core_log', ['type' => 'backend', '`key`' => $key, 'text' => 'N5 ' . $index, 'date' => '2026-01-02 03:04:05', 'user' => 'Demo', 'ip_address' => '', 'user_agent' => '', 'value4' => '']);
                $ids[] = (int) $connection->lastInsertId();
            }
            $exists = static fn (int $id): bool => $connection->fetchOne('SELECT 1 FROM s_core_log WHERE id = ?', [$id]) !== false;

            $answer = $this->callBackend('Log/deleteLogs', array_map(static fn (int $id): array => ['id' => $id], \array_slice($ids, 0, 3)));
            static::assertSame([true, 1, 2], [$answer['success'], $answer['deleted'], $answer['kept']]);
            static::assertSame([false, true, true, true], array_map($exists, $ids));
            $trace = $connection->fetchAssociative('SELECT `key`, text FROM s_core_log ORDER BY id DESC LIMIT 1');
            static::assertIsArray($trace);
            static::assertSame(BackendLogDeletion::KEY, $trace['key']);
            static::assertStringStartsWith('1 entries', $trace['text']);

            $answer = $this->callBackend('Log/deleteLogs', ['id' => $ids[1]]);
            static::assertSame([true, 0, 1], [$answer['success'], $answer['deleted'], $answer['kept']]);
            static::assertTrue($exists($ids[1]));
            $answer = $this->callBackend('Log/deleteLogs', ['id' => $ids[3]]);
            static::assertSame([true, 1, 0], [$answer['success'], $answer['deleted'], $answer['kept']]);
            static::assertFalse($exists($ids[3]));

            // Deleted by somebody else in the meantime, or no id
            $answer = $this->callBackend('Log/deleteLogs', ['id' => $ids[3]]);
            static::assertSame([true, 0, 0], [$answer['success'], $answer['deleted'], $answer['kept']]);
            static::assertTrue($this->callBackend('Log/deleteLogs', [])['success']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testSystemLogList(): void
    {
        $container = Shopware()->Container();
        $pluginLogger = $container->get('pluginlogger');
        $coreLogger = $container->get('corelogger');

        // making sure that at least 1 entry for pluginlogger & corelogger are available
        $pluginLogger->info('Running test...');
        $coreLogger->info('Running test...');

        // general settings
        $this->Request()->setMethod('GET');
        $this->dispatch('backend/log/getLogFileList');
        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertArrayHasKey('success', $jsonBody);
        static::assertTrue($jsonBody['success']);
        static::assertArrayHasKey('total', $jsonBody);
        static::assertGreaterThanOrEqual(2, $jsonBody['total']);
    }

    public function testSystemLogListWithLimit(): void
    {
        $container = Shopware()->Container();
        $pluginLogger = $container->get('pluginlogger');
        $coreLogger = $container->get('corelogger');

        // making sure that at least 1 entry for pluginlogger & corelogger are available
        $pluginLogger->info('Running test...');
        $coreLogger->info('Running test...');

        // test against limit
        $this->Request()->setMethod('GET');
        $this->Request()->setParams([
            'limit' => 1,
        ]);
        $this->dispatch('backend/log/getLogFileList');
        $jsonBody = $this->View()->getAssign();

        static::assertArrayHasKey('data', $jsonBody);
        static::assertCount(1, $jsonBody['data']);
    }

    public function testSystemLogListWithFilter(): void
    {
        $container = Shopware()->Container();
        $pluginLogger = $container->get('pluginlogger');
        $coreLogger = $container->get('corelogger');

        // making sure that at least 1 entry for pluginlogger & corelogger are available
        $pluginLogger->info('Running test...');
        $coreLogger->info('Running test...');

        /** @var string $environment */
        $environment = $container->getParameter('kernel.environment');

        // test filtering
        $file = sprintf('core_%s', $environment);
        $this->Request()->setParams([
            'limit' => 1,
            'query' => $file,
        ]);
        $this->dispatch('backend/log/getLogFileList');
        $jsonBody = $this->View()->getAssign();

        static::assertCount(1, $jsonBody['data']);
        static::assertNotFalse(stripos($jsonBody['data'][0]['name'], $file));
    }
}
