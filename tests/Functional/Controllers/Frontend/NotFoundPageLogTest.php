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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Nuevo5\AdminApi\NotFound\NotFoundLog;
use Nuevo5\AdminApi\NotFound\NotFoundSettings;
use ReflectionProperty;
use Shopware\Components\CacheManager;
use Shopware\Components\ConfigWriter;
use Shopware\Components\ErrorSubscriber;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * The storefront writes down pages that were not found, only if the operator wants that
 * (docs/backend/not-found-pages.md).
 */
class NotFoundPageLogTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->showErrorPages();
    }

    protected function tearDown(): void
    {
        $this->showErrorPages();
        $this->Front()->throwExceptions(true);
        $this->collect(false);
        parent::tearDown();
    }

    public function testStorefrontWritesDownPagesNotFound(): void
    {
        $this->getContainer()->get(Connection::class)->executeStatement('DELETE FROM ' . NotFoundLog::TABLE);
        static::assertSame([404, []], $this->visit('/n5-gibt-es-nicht'));

        $this->collect(true);
        static::assertSame([404, ['n5-gibt-es-nicht/***']], $this->visit('/n5-gibt-es-nicht/max@example.org'));
        static::assertSame([200, ['n5-gibt-es-nicht/***']], $this->visit('/'));
    }

    /**
     * Saved, because every request loads the settings again
     */
    private function collect(bool $active): void
    {
        $this->getContainer()->get(ConfigWriter::class)->save(NotFoundSettings::ACTIVE, $active);
        $this->getContainer()->get(CacheManager::class)->clearConfigCache();
        $this->getContainer()->get('config')->offsetSet(NotFoundSettings::ACTIVE, $active);
    }

    /**
     * @return array{0: int, 1: list<mixed>} status and collected addresses
     */
    private function visit(string $path): array
    {
        $this->reset();
        $this->showErrorPages();
        $this->Request()->setMethod('GET');
        $this->dispatch($path);

        return [$this->Response()->getHttpResponseCode(), $this->getContainer()->get(Connection::class)->fetchFirstColumn('SELECT path FROM ' . NotFoundLog::TABLE)];
    }

    /**
     * As in the shop, tests otherwise get the exception. The subscriber handles one error per process.
     */
    private function showErrorPages(): void
    {
        $this->Front()->throwExceptions(false);
        (new ReflectionProperty(ErrorSubscriber::class, 'isInsideErrorHandlerLoop'))->setValue($this->getContainer()->get('errorsubscriber'), false);
    }
}
