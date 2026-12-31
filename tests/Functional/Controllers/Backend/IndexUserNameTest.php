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
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * The name of the signed-in user arrives unchanged in the script of the classic backend.
 */
class IndexUserNameTest extends Enlight_Components_Test_Controller_TestCase
{
    use BackendRoleTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    protected function tearDown(): void
    {
        $this->reset();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth(false);
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl(false);
        parent::tearDown();
    }

    public function testNameWithSpecialCharacters(): void
    {
        $roleId = $this->createRole(['config' => ['read']]);
        $userId = $this->signInWithRole($roleId);
        $name = 'Seán O\'Neill "Büro" \\ <b>';
        $this->getContainer()->get(Connection::class)->update('s_core_auth', ['name' => $name], ['id' => $userId]);
        Shopware()->Container()->get('auth')->getIdentity()->name = $name;

        $this->resetWithRights();
        $this->dispatch('/backend/index');
        $body = $this->Response()->getBody();

        static::assertIsString($body);
        static::assertSame(1, preg_match("/var userName = '((?:[^'\\\\]|\\\\.)*)',\\s*$/m", $body, $matches), 'userName is not one complete string');
        static::assertStringNotContainsString('</', $matches[1]);
        static::assertSame($name, stripcslashes($matches[1]));
    }

    public function testFooterWritesTheNameAsText(): void
    {
        $footer = (string) file_get_contents(__DIR__ . '/../../../../themes/Backend/ExtJs/backend/index/view/footer.js');

        static::assertSame(1, substr_count($footer, 'userName'));
        static::assertStringContainsString('Ext.String.htmlEncode(userName)', $footer);
    }
}
