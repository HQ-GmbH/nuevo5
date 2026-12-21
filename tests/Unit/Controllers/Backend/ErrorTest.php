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

use Enlight_Controller_Exception;
use Enlight_Controller_Request_RequestTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Container;
use Shopware_Components_Auth;
use Shopware_Controllers_Backend_Error;

class ErrorTest extends TestCase
{
    /**
     * @return array<string, array{string, bool, int, int}>
     */
    public static function errors(): array
    {
        return [
            'missing right' => ['backend', true, 401, 403],
            'expired session' => ['backend', false, 401, 401],
            'storefront' => ['frontend', true, 401, 401],
            'invalid request' => ['backend', true, 400, 400],
        ];
    }

    #[DataProvider('errors')]
    public function testAMissingRightIsNotReportedAsExpiredSession(string $module, bool $isSignedIn, int $code, int $expectedStatus): void
    {
        $auth = static::createStub(Shopware_Components_Auth::class);
        $auth->method('hasIdentity')->willReturn($isSignedIn);
        $container = static::createStub(Container::class);
        $container->method('get')->willReturn($auth);

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setModuleName($module);
        $request->setParam('error_handler', (object) ['exception' => new Enlight_Controller_Exception('n5', $code)]);

        $controller = new Shopware_Controllers_Backend_Error();
        $controller->setContainer($container);
        $controller->setRequest($request);
        $controller->errorAction();

        static::assertSame('genericError', $request->getActionName());
        static::assertSame($expectedStatus, $request->getParam('code'));
    }
}
