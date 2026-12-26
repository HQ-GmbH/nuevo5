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
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\Privacy;

use Enlight_Class;
use Enlight_Controller_Action;
use Enlight_Controller_ActionEventArgs;
use Enlight_Controller_EventArgs;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use Enlight_Template_Manager;
use Enlight_View_Default;
use Nuevo5\Components\HttpCache\NewCookiesSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\CookieBundle\CookieCollection;
use Shopware\Bundle\CookieBundle\Services\CookieHandler;
use Shopware\Bundle\CookieBundle\Services\CookieRemoveHandler;
use Shopware\Bundle\CookieBundle\Structs\CookieGroupStruct;
use Shopware\Bundle\CookieBundle\Structs\CookieStruct;
use Shopware\Components\Privacy\CookieRemoveSubscriber;
use Shopware_Controllers_Frontend_Index;
use Symfony\Component\HttpFoundation\Cookie;

class CookieRemoveSubscriberTest extends TestCase
{
    public function testPostDispatchDoesNothingRemovalInactive(): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', 0);
        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber();

        $controller = $this->getController();

        // May not be removed, since further code may not be executed
        $controller->Response()->setCookie('notRemoved', 'foo');

        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        // More code than allowed got executed if this fails
        static::assertNotEmpty($controller->Response()->getCookies());

        Shopware()->Config()->offsetSet('cookie_note_mode', 1);
        Shopware()->Config()->offsetSet('show_cookie_note', 0);
        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber();
        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        // More code than allowed got executed if this fails
        static::assertNotEmpty($controller->Response()->getCookies());
    }

    public function testPostDispatchDoesNothingAllowAllModeCookieSet(): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', CookieRemoveSubscriber::COOKIE_MODE_ALL);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $_COOKIE['allowCookie'] = 1;

        $controller = $this->getController();

        // May not be removed, since further code may not be executed
        $controller->Response()->setCookie('notRemoved', 'foo');

        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber();
        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        // More code than allowed got executed if this fails
        static::assertNotEmpty($controller->Response()->getCookies());
    }

    public function testPostDispatchAddsConfigHeaderHttpCacheEnabled(): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', CookieRemoveSubscriber::COOKIE_MODE_ALL);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $controller = $this->getController();

        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber();
        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        static::assertNotNull($controller->Response()->headers->get(CookieRemoveHandler::COOKIE_CONFIG_KEY));
    }

    public function testPostDispatchDoesNotAddConfigHeaderHttpCacheDisabled(): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', CookieRemoveSubscriber::COOKIE_MODE_ALL);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $controller = $this->getController();

        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber(false);
        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        static::assertNull($controller->Response()->headers->get(CookieRemoveHandler::COOKIE_CONFIG_KEY));
    }

    public function testPostDispatchAddsCookieCollectionHeaderHttpCacheEnabled(): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $controller = $this->getController();

        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber();
        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        static::assertNotNull($controller->Response()->headers->get(CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY));
    }

    public function testPostDispatchDoesNotAddCookieCollectionHeaderHttpCacheDisabled(): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $controller = $this->getController();

        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber(false);
        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        static::assertNull($controller->Response()->headers->get(CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY));
    }

    public function testPostDispatchAddsCookieGroupsViewVariableTechnicallyRequired(): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $controller = $this->getController();

        $cookieRemoveSubscriber = $this->getCookieRemoveSubscriber(false);
        $cookieRemoveSubscriber->onPostDispatch($this->getEventArgs($controller));

        static::assertNotNull($controller->View()->getAssign('cookieGroups'));
    }

    /**
     * @param array<string, string> $requestCookies
     * @param list<string>          $expected
     */
    #[DataProvider('newCookies')]
    public function testNewCookiesWaitForTheConsent(int $mode, bool $httpCache, array $requestCookies, array $expected, string $module = 'frontend'): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', $mode);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setModuleName($module);
        foreach ($requestCookies as $name => $value) {
            $request->cookies->set($name, $value);
        }
        $response = new Enlight_Controller_Response_ResponseTestCase();
        foreach (['session-1', 'sUniqueID', 'unknown'] as $name) {
            $response->headers->setCookie(new Cookie($name, 'value', 0, '/shop'));
        }
        $response->headers->setCookie(new Cookie('partner', '', 1));

        $subscriber = new NewCookiesSubscriber(Shopware()->Config(), static fn (): CookieHandler => Shopware()->Container()->get(CookieHandler::class), $httpCache);
        $subscriber->onDispatchLoopShutdown(new Enlight_Controller_EventArgs(['request' => $request, 'response' => $response]));

        $names = array_map(static fn (Cookie $cookie): string => $cookie->getName(), $response->headers->getCookies());
        sort($names);
        static::assertSame($expected, $names);
    }

    /**
     * @return iterable<string, array{0: int, 1: bool, 2: array<string, string>, 3: list<string>, 4?: string}>
     */
    public static function newCookies(): iterable
    {
        $all = ['partner', 'sUniqueID', 'session-1', 'unknown'];
        $preferences = static fn (bool $active): string => (string) json_encode(['groups' => ['comfort' => ['name' => 'comfort', 'cookies' => ['sUniqueID' => ['name' => 'sUniqueID', 'active' => $active]]]]]);

        yield 'notice only' => [CookieRemoveSubscriber::COOKIE_MODE_NOTICE, false, [], $all];
        yield 'single cookies, no decision yet' => [CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL, false, [], ['partner', 'session-1']];
        yield 'single cookies, wish list allowed' => [CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL, false, ['cookiePreferences' => $preferences(true)], ['partner', 'sUniqueID', 'session-1']];
        yield 'single cookies, wish list refused' => [CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL, false, ['cookiePreferences' => $preferences(false)], ['partner', 'session-1']];
        yield 'single cookies, broken preferences' => [CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL, false, ['cookiePreferences' => '{"groups":[1,{"name":"none","cookies":[]}]}'], ['partner', 'session-1']];
        yield 'single cookies, all accepted' => [CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL, false, ['allowCookie' => '1'], $all];
        yield 'single cookies, left to the HTTP cache' => [CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL, true, [], $all];
        yield 'all cookies, no decision yet' => [CookieRemoveSubscriber::COOKIE_MODE_ALL, false, [], ['partner', 'session-1']];
        yield 'all cookies, no decision yet, HTTP cache' => [CookieRemoveSubscriber::COOKIE_MODE_ALL, true, [], ['partner', 'session-1']];
        yield 'all cookies, accepted' => [CookieRemoveSubscriber::COOKIE_MODE_ALL, false, ['allowCookie' => '1'], $all];
        yield 'backend' => [CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL, false, [], $all, 'backend'];
    }

    /**
     * The list of the cookies reads the shop and texts from the database. The REST API and the backend do without it.
     */
    #[DataProvider('modulesWithoutCookieNote')]
    public function testOtherModulesNeedNoListOfTheCookies(string $module): void
    {
        Shopware()->Config()->offsetSet('cookie_note_mode', CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL);
        Shopware()->Config()->offsetSet('show_cookie_note', 1);

        $isMade = false;
        $subscriber = new NewCookiesSubscriber(Shopware()->Config(), static function () use (&$isMade): CookieHandler {
            $isMade = true;

            return Shopware()->Container()->get(CookieHandler::class);
        }, false);

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setModuleName($module);
        $subscriber->onDispatchLoopShutdown(new Enlight_Controller_EventArgs(['request' => $request, 'response' => new Enlight_Controller_Response_ResponseTestCase()]));

        static::assertSame($module === 'frontend', $isMade);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function modulesWithoutCookieNote(): iterable
    {
        yield 'REST API' => ['api'];
        yield 'backend' => ['backend'];
        yield 'shop, for comparison' => ['frontend'];
    }

    private function getEventArgs(?Enlight_Controller_Action $controller = null): Enlight_Controller_ActionEventArgs
    {
        return new Enlight_Controller_ActionEventArgs([
            'subject' => $controller ?: $this->getController(),
        ]);
    }

    private function getController(): Enlight_Controller_Action
    {
        /** @var Enlight_Controller_Action $controller */
        $controller = Enlight_Class::Instance(Shopware_Controllers_Frontend_Index::class);
        $controller->setRequest(new Enlight_Controller_Request_RequestTestCase());
        $controller->setResponse(new Enlight_Controller_Response_ResponseTestCase());
        $controller->setView(new Enlight_View_Default(new Enlight_Template_Manager()));

        return $controller;
    }

    private function getCookieRemoveSubscriber(bool $httpCacheEnabled = true): CookieRemoveSubscriber
    {
        return new CookieRemoveSubscriber(
            Shopware()->Config(),
            Shopware()->Container()->get(CookieHandler::class),
            $httpCacheEnabled
        );
    }
}

class PreserveCookieFromRemovingSubscriber
{
    public function addCookie(): CookieCollection
    {
        $cookieCollection = new CookieCollection();
        $cookieCollection->add(new CookieStruct(
            'keepMe',
            '/^keepMe$/',
            'keepMe',
            CookieGroupStruct::PERSONALIZATION
        ));

        return $cookieCollection;
    }
}
