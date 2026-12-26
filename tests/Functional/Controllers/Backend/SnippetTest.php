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
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class SnippetTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testSeveralSnippetsWithADeletedOne(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_snippets', ['namespace' => 'test/reste', 'name' => 'eins', 'shopID' => 1, 'localeID' => 1, 'value' => 'alt', 'dirty' => 0, 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        $id = (int) $connection->lastInsertId();

        $result = $this->callBackend('snippet/updateSnippet', ['snippets' => [['id' => 99999999, 'value' => 'x'], ['id' => $id, 'value' => 'neu']]]);

        static::assertTrue($result['success']);
        static::assertEquals(['value' => 'neu', 'dirty' => 1], $connection->fetchAssociative('SELECT value, dirty FROM s_core_snippets WHERE id = ?', [$id]));
    }
}
