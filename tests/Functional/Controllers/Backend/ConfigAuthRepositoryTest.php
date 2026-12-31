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
use Enlight_Controller_Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Backend users belong to the user administration, the classic settings neither show nor change them.
 */
class ConfigAuthRepositoryTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    /**
     * @return iterable<string, array{string}>
     */
    public static function actions(): iterable
    {
        foreach (['getList', 'getValues', 'saveValues', 'deleteValues'] as $action) {
            yield $action => [$action];
        }
    }

    #[DataProvider('actions')]
    public function testUsersAreNotAvailable(string $action): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $before = $connection->fetchAllAssociative('SELECT * FROM s_core_auth ORDER BY id');
        static::assertNotSame([], $before);

        $error = null;
        try {
            $this->callBackend('config/' . $action, ['_repositoryClass' => 'auth', 'id' => $before[0]['id'], 'name' => 'Neu']);
        } catch (Enlight_Controller_Exception $exception) {
            $error = $exception;
        }

        static::assertInstanceOf(Enlight_Controller_Exception::class, $error);
        static::assertSame(401, $error->getCode());
        static::assertSame($before, $connection->fetchAllAssociative('SELECT * FROM s_core_auth ORDER BY id'));
    }
}
