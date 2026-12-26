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

namespace Shopware\Tests\Functional\Controllers\Widgets;

use Enlight_Components_Test_Controller_TestCase;
use Enlight_Event_Handler_Default;
use Exception;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;
use Shopware\Components\ErrorSubscriber;
use Shopware\Kernel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Errors below /widgets/ end up in the middle of a page (ESI) or in a script (AJAX).
 */
class ErrorTest extends Enlight_Components_Test_Controller_TestCase
{
    private ?Enlight_Event_Handler_Default $listener = null;

    private bool $throwExceptions = true;

    private mixed $showException = null;

    protected function setUp(): void
    {
        parent::setUp();
        // As in a shop; the tests let it throw
        $this->throwExceptions = Shopware()->Front()->throwExceptions();
        $this->showException = Shopware()->Front()->getParam('showException');
        Shopware()->Front()->throwExceptions(false)->setParam('showException', false);
        $this->allowOneError();
    }

    protected function tearDown(): void
    {
        if ($this->listener !== null) {
            Shopware()->Events()->removeListener($this->listener);
        }
        Shopware()->Front()->throwExceptions($this->throwExceptions)->setParam('showException', $this->showException);
        $this->allowOneError();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{Exception, int, bool}>
     */
    public static function errors(): iterable
    {
        yield 'error' => [new RuntimeException('n5-secret'), 503, false];
        yield 'error in a script' => [new RuntimeException('n5-secret'), 503, true];
        yield 'not found' => [new Exception('n5-secret', 404), 404, false];
        yield 'invalid request' => [new Exception('n5-secret', 400), 400, true];
    }

    #[DataProvider('errors')]
    public function testAnErrorIsAStatusWithoutAPage(Exception $exception, int $status, bool $isAjax): void
    {
        $this->failWith($exception);
        if ($isAjax) {
            $this->Request()->setHeader('X-Requested-With', 'XMLHttpRequest');
        }

        $this->dispatch('/widgets/index/shopMenu');

        static::assertSame($status, $this->Response()->getHttpResponseCode());
        static::assertSame('', trim($this->body()));
        static::assertSame('noindex', $this->Response()->getHeader('x-robots-tag'));
        static::assertStringNotContainsString('public', (string) $this->Response()->getHeader('cache-control'));
    }

    public function testAMissingWidgetIsNotAnsweredWithAPage(): void
    {
        $this->dispatch('/widgets/n5missing/index');

        static::assertSame(404, $this->Response()->getHttpResponseCode());
        static::assertSame('', trim($this->body()));
    }

    public function testDevelopersSeeTheErrorIfTheShopIsSetToShowIt(): void
    {
        $this->failWith(new RuntimeException('n5 <b>message</b>'));
        Shopware()->Front()->setParam('showException', true);

        $this->dispatch('/widgets/index/shopMenu');

        static::assertSame(503, $this->Response()->getHttpResponseCode());
        static::assertStringContainsString('n5 &lt;b&gt;message', $this->body());
    }

    /**
     * The cache of the shop fetches the blocks of a page this way and leaves out the ones that fail.
     */
    public function testAFailingBlockIsLogged(): void
    {
        $this->dispatch('/');
        $this->failWith(new RuntimeException('n5 block'));
        $log = new TestHandler();
        $logger = Shopware()->Container()->get('corelogger');
        static::assertInstanceOf(Logger::class, $logger);
        $logger->pushHandler($log);
        $kernel = Shopware()->Container()->get('kernel');
        static::assertInstanceOf(Kernel::class, $kernel);

        try {
            $kernel->handle(Request::create('/widgets/index/shopMenu'), HttpKernelInterface::SUB_REQUEST);
            static::fail('The error was hidden from the cache');
        } catch (RuntimeException $exception) {
            static::assertSame('n5 block', $exception->getMessage());
        } finally {
            $logger->popHandler();
        }
        static::assertTrue($log->hasErrorThatContains('n5 block'));
    }

    private function body(): string
    {
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }

    /**
     * The subscriber handles one error per process.
     */
    private function allowOneError(): void
    {
        (new ReflectionProperty(ErrorSubscriber::class, 'isInsideErrorHandlerLoop'))->setValue(Shopware()->Container()->get('errorsubscriber'), false);
    }

    private function failWith(Exception $exception): void
    {
        $this->listener = new Enlight_Event_Handler_Default('Enlight_Controller_Action_PreDispatch_Widgets_Index', static function () use ($exception): void {
            throw $exception;
        });
        Shopware()->Events()->registerListener($this->listener);
    }
}
