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

namespace Shopware\Tests\Unit\Controllers\Backend;

use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Enlight_Components_Db_Adapter_Pdo_Mysql;
use Enlight_Components_Snippet_Manager;
use Enlight_Components_Snippet_Namespace;
use Enlight_Config_Adapter_File;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_View_Default;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\ModelManager;
use Shopware_Controllers_Backend_Snippet;

/**
 * Problems are explained in the language of the user, the details are in the log.
 */
class SnippetTest extends TestCase
{
    #[DataProvider('problems')]
    public function testProblemsAreExplained(string $locale, Exception $exception, string $expected): void
    {
        $models = static::createStub(ModelManager::class);
        $models->method('flush')->willThrowException($exception);
        $texts = static::createStub(Enlight_Components_Snippet_Manager::class);
        $texts->method('getNamespace')->willReturnCallback(static fn (string $name): Enlight_Components_Snippet_Namespace => new Enlight_Components_Snippet_Namespace([
            'adapter' => new Enlight_Config_Adapter_File(['configDir' => __DIR__ . '/../../../../snippets/']),
            'name' => $name,
            'section' => [$locale],
        ]));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('error')
            ->with(static::stringContains($exception->getMessage()), ['exception' => $exception]);
        $container = static::createStub(Container::class);
        $container->method('get')->willReturnCallback(static fn (string $name): object => ['models' => $models, 'snippets' => $texts, 'corelogger' => $logger][$name]);
        $view = $this->createMock(Enlight_View_Default::class);
        $view->expects(static::once())->method('assign')->with(['success' => false, 'message' => $expected]);
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setPost(['namespace' => 'n5', 'name' => 'n5', 'shopId' => 1, 'localeId' => 1, 'value' => 'n5']);

        $controller = new Shopware_Controllers_Backend_Snippet(static::createStub(Enlight_Components_Db_Adapter_Pdo_Mysql::class));
        $controller->setContainer($container);
        $controller->setRequest($request);
        $controller->setView($view);
        $controller->createSnippetAction();
    }

    /**
     * @return iterable<string, array{string, Exception, string}>
     */
    public static function problems(): iterable
    {
        $duplicate = new UniqueConstraintViolationException(new class('n5 duplicate') extends Exception implements DriverException {
            public function getSQLState(): string
            {
                return '23000';
            }
        }, null);

        yield 'duplicate, English' => ['en_GB', $duplicate, 'This snippet already exists for this shop and this language.'];
        yield 'duplicate, German' => ['de_DE', $duplicate, 'Diesen Textbaustein gibt es für diesen Shop und diese Sprache schon.'];
        yield 'other, English' => ['en_GB', new RuntimeException('n5 other'), 'The snippet was not saved. The log contains the details.'];
        yield 'other, German' => ['de_DE', new RuntimeException('n5 other'), 'Der Textbaustein wurde nicht gespeichert. Einzelheiten stehen im Protokoll.'];
    }
}
