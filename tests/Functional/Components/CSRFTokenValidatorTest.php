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
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components;

use Enlight_Components_Session_Namespace;
use Enlight_Controller_Action;
use Enlight_Controller_ActionEventArgs as ActionEventArgs;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use Enlight_Event_EventArgs;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\CSRFGetProtectionAware;
use Shopware\Components\CSRFTokenValidationException;
use Shopware\Components\CSRFTokenValidator;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Random;
use Shopware\Tests\Functional\Helper\Utils;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\ShopContextTrait;

class CSRFTokenValidatorTest extends TestCase
{
    use ContainerTrait;
    use ShopContextTrait;

    public const EXISTING_ACTION_NAME = 'foo';

    private const CSRF_TOKEN_FOR_SHOP_ONE = '__csrf_token-1';

    #[Before]
    public function enableCsrfInFrontend(): void
    {
        Utils::hijackProperty($this->getContainer()->get(CSRFTokenValidator::class), 'isEnabledFrontend', true);
    }

    #[After]
    public function disableCsrfInFrontend(): void
    {
        Utils::hijackProperty($this->getContainer()->get(CSRFTokenValidator::class), 'isEnabledFrontend', false);
    }

    public function testFrontendTokenIsValid(): void
    {
        $tokenValidator = $this->getContainer()->get(CSRFTokenValidator::class);
        $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);

        $token = Random::getAlphanumericString(30);

        $controller = new MockController();
        $incomingRequest = new Enlight_Controller_Request_RequestTestCase();
        $incomingResponse = new Enlight_Controller_Response_ResponseTestCase();
        $incomingRequest->setActionName(self::EXISTING_ACTION_NAME);
        $incomingRequest->setParam(CSRFTokenValidator::CSRF_TOKEN_ARGUMENT, $token);
        $incomingRequest->cookies->set(self::CSRF_TOKEN_FOR_SHOP_ONE, $token);
        $controller->setRequest($incomingRequest);
        $controller->setResponse($incomingResponse);
        $enlightEventArgs = new Enlight_Event_EventArgs([
            'subject' => $controller,
        ]);

        $tokenValidator->checkFrontendTokenValidation($enlightEventArgs);

        static::assertTrue($incomingRequest->getAttribute('isValidated'));
    }

    /**
     * nuevo5: load balancers and monitoring ask with HEAD, which changes nothing
     */
    public function testFrontendHeadRequestNeedsNoToken(): void
    {
        $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setMethod('HEAD');
        $request->setActionName(self::EXISTING_ACTION_NAME);
        $controller = static::createStub(Enlight_Controller_Action::class);
        $controller->method('Request')->willReturn($request);

        $this->getContainer()->get(CSRFTokenValidator::class)->checkFrontendTokenValidation(new Enlight_Event_EventArgs(['subject' => $controller]));

        static::assertNull($request->getAttribute('isValidated'));
    }

    public function testFrontendTokenValidationThrowsErrorWhenCookieIsNotSet(): void
    {
        $tokenValidator = $this->getContainer()->get(CSRFTokenValidator::class);
        $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $token = Random::getAlphanumericString(30);

        $controller = new MockController();
        $incomingRequest = new Enlight_Controller_Request_RequestTestCase();
        $incomingResponse = new Enlight_Controller_Response_ResponseTestCase();
        $incomingRequest->setActionName(self::EXISTING_ACTION_NAME);
        $incomingRequest->setParam(CSRFTokenValidator::CSRF_TOKEN_ARGUMENT, $token);
        $controller->setRequest($incomingRequest);
        $controller->setResponse($incomingResponse);
        $enlightEventArgs = new Enlight_Event_EventArgs([
            'subject' => $controller,
        ]);

        $this->expectException(CSRFTokenValidationException::class);
        $tokenValidator->checkFrontendTokenValidation($enlightEventArgs);
    }

    public function testFrontendTokenValidationThrowsErrorWhenParamIsNotSet(): void
    {
        $tokenValidator = $this->getContainer()->get(CSRFTokenValidator::class);
        $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);

        $token = Random::getAlphanumericString(30);

        $controller = new MockController();
        $incomingRequest = new Enlight_Controller_Request_RequestTestCase();
        $incomingResponse = new Enlight_Controller_Response_ResponseTestCase();
        $incomingRequest->setActionName(self::EXISTING_ACTION_NAME);
        $incomingRequest->setParam(CSRFTokenValidator::CSRF_TOKEN_ARGUMENT, $token);
        $controller->setRequest($incomingRequest);
        $controller->setResponse($incomingResponse);
        $enlightEventArgs = new Enlight_Event_EventArgs([
            'subject' => $controller,
        ]);

        $this->expectException(CSRFTokenValidationException::class);
        $tokenValidator->checkFrontendTokenValidation($enlightEventArgs);
    }

    /**
     * nuevo5: the dispatcher finds an action in several spellings
     */
    #[TestWith(['bar_baz'])]
    #[TestWith(['barBaz'])]
    #[TestWith(['BARBAZ'])]
    public function testSpellingOfAProtectedActionDoesNotMatter(string $action): void
    {
        $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setActionName($action);
        $controller = new MockController();
        $controller->setRequest($request);
        $controller->setResponse(new Enlight_Controller_Response_ResponseTestCase());

        $this->expectException(CSRFTokenValidationException::class);
        $this->getContainer()->get(CSRFTokenValidator::class)->checkFrontendTokenValidation(new Enlight_Event_EventArgs(['subject' => $controller]));
    }

    public function testBackendRequestWithoutTokenIsRefused(): void
    {
        // Not the session of the shop: starting it would end the one of the other tests
        $session = static::createStub(Enlight_Components_Session_Namespace::class);
        $session->method('offsetGet')->willReturn(Random::getAlphanumericString(30));
        $container = static::createStub(Container::class);
        $container->method('get')->willReturn($session);
        $validator = new CSRFTokenValidator($container, $this->getContainer()->get(ContextServiceInterface::class), $this->getContainer()->get('config'));
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setActionName(self::EXISTING_ACTION_NAME);
        $controller = new MockController();
        $controller->setRequest($request);
        $controller->setResponse(new Enlight_Controller_Response_ResponseTestCase());

        $this->expectException(CSRFTokenValidationException::class);
        $validator->checkBackendTokenValidation(new ActionEventArgs(['subject' => $controller]));
    }
}

class MockController extends Enlight_Controller_Action implements CSRFGetProtectionAware
{
    public function getCSRFProtectedActions()
    {
        return [
            'foo',
            'bar_baz',
        ];
    }
}
