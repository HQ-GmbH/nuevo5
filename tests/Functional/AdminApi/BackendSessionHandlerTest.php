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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Shopware\Components\Session\PdoSessionHandler;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * The Admin API stores the backend session in s_core_sessions_backend like the Ext JS backend
 * (columns id, data, expiry, modified). The other Admin API tests use a mock storage, so this test
 * writes through the real save handler (fixed 2026-12-18: "Unknown column 'sess_lifetime'").
 */
class BackendSessionHandlerTest extends TestCase
{
    use ContainerTrait;

    private const SESSION_ID = 'nuevo5adminapitestsession0001';

    protected function tearDown(): void
    {
        $this->getContainer()->get(Connection::class)->delete('s_core_sessions_backend', ['id' => self::SESSION_ID]);
        parent::tearDown();
    }

    public function testSaveHandlerWritesAndReadsTheBackendSessionTable(): void
    {
        $handler = $this->createSaveHandler();

        $data = 'Auth|a:1:{s:8:"username";s:4:"demo";}';
        static::assertTrue($handler->open('', BackendSessionManager::SESSION_NAME));
        static::assertSame('', $handler->read(self::SESSION_ID));
        static::assertTrue($handler->write(self::SESSION_ID, $data));
        static::assertTrue($handler->close());

        $row = $this->getContainer()->get(Connection::class)->fetchAssociative(
            'SELECT data, expiry, modified FROM s_core_sessions_backend WHERE id = ?',
            [self::SESSION_ID]
        );
        static::assertIsArray($row);
        static::assertSame($data, $row['data']);
        static::assertGreaterThan(time(), (int) $row['expiry']);
        static::assertGreaterThanOrEqual(time() - 60, (int) $row['modified']);

        $handler = $this->createSaveHandler();
        static::assertTrue($handler->open('', BackendSessionManager::SESSION_NAME));
        static::assertSame($data, $handler->read(self::SESSION_ID));
        static::assertTrue($handler->destroy(self::SESSION_ID));
        static::assertTrue($handler->close());

        static::assertFalse($this->getContainer()->get(Connection::class)->fetchOne(
            'SELECT 1 FROM s_core_sessions_backend WHERE id = ?',
            [self::SESSION_ID]
        ));
    }

    /**
     * The handler the Admin API uses outside of tests (the test configuration sets save_handler "db").
     */
    private function createSaveHandler(): PdoSessionHandler
    {
        $manager = $this->getContainer()->get(BackendSessionManager::class);
        $handler = (new ReflectionMethod($manager, 'createSaveHandler'))->invoke($manager);
        static::assertInstanceOf(PdoSessionHandler::class, $handler);

        return $handler;
    }
}
