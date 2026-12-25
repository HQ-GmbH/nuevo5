<?php

declare(strict_types=1);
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
 */

namespace Shopware\Tests\Functional\Commands;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Shopware\Commands\SessionCleanupCommand;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class SessionCleanupCommandTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testOnlyExpiredBackendSessionsAreRemoved(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        foreach (['cleanup-test-expired' => time() - 60, 'cleanup-test-valid' => time() + 600] as $id => $expiry) {
            $connection->insert('s_core_sessions_backend', ['id' => $id, 'data' => '', 'expiry' => $expiry, 'modified' => time()]);
        }

        $command = new SessionCleanupCommand();
        $command->setContainer($this->getContainer());
        $removed = (new ReflectionMethod($command, 'removeExpiredBackendSessions'))->invoke($command);

        static::assertGreaterThanOrEqual(1, $removed);
        static::assertSame(
            ['cleanup-test-valid'],
            $connection->fetchFirstColumn("SELECT id FROM s_core_sessions_backend WHERE id LIKE 'cleanup-test-%'")
        );
    }

    public function testBackendRemovesExpiredSessionsWithoutTheSettingOfPhp(): void
    {
        $options = $this->getContainer()->getParameter('shopware.backendsession');

        static::assertGreaterThan(0, $options['gc_probability']);
        static::assertGreaterThan(0, $options['gc_divisor']);
    }
}
