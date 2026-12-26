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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\CookieBundle\Services;

use DateTime;
use Shopware\Bundle\CookieBundle\CookieCollection;
use Shopware\Bundle\CookieBundle\Exceptions\NoCookieGroupByNameKnownException;
use Shopware\Bundle\CookieBundle\Structs\CookieStruct;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class CookieRemoveHandler extends CookieHandler implements CookieRemoveHandlerInterface
{
    public const COOKIE_CONFIG_KEY = 'x-shopware-cookie-config';
    public const COOKIE_GROUP_COLLECTION_KEY = 'x-shopware-cookie-group-collection';

    public function removeCookiesFromPreferences(Request $request, Response $response): void
    {
        $preferences = $this->readPreferences($request);

        if ($preferences === null) {
            $this->removeAllCookies($request, $response);

            return;
        }

        $preferences = $this->removeInvalidCookiesFromPreferences($request, $response, $preferences);

        $this->removeCookies($request, $response, function (string $cookieName) use ($preferences) {
            return $this->isCookieAllowedByPreferences($cookieName, $preferences);
        });
    }

    public function removeAllCookies(Request $request, Response $response): void
    {
        $technicallyRequiredCookies = $this->getTechnicallyRequiredCookies();

        $this->removeCookies($request, $response, static function (string $cookieKey) use ($technicallyRequiredCookies) {
            return $technicallyRequiredCookies->hasCookieWithName($cookieKey) || $cookieKey === self::XDEBUG_COOKIE_NAME;
        });
    }

    /**
     * Keeps new cookies out of the response if the visitor has not allowed them. Cookies the browser already has stay, and
     * expiring ones is still possible. Unlike removeCookiesFromPreferences() it never adds a cookie to the response.
     *
     * @param bool $usePreferences false if the shop asks for all cookies at once: until then only the required ones
     */
    public function removeNewCookies(Request $request, Response $response, bool $usePreferences = true): void
    {
        $preferences = ($usePreferences ? $this->readPreferences($request) : null) ?? ['groups' => []];
        $technicallyRequiredCookies = $this->getTechnicallyRequiredCookies();

        foreach ($response->headers->getCookies() as $cookie) {
            $name = $cookie->getName();
            if ($cookie->isCleared()
                || $technicallyRequiredCookies->hasCookieWithName($name)
                || $this->isCookieAllowedByPreferences($name, $preferences)
            ) {
                continue;
            }
            $response->headers->removeCookie($name, $cookie->getPath(), $cookie->getDomain());
        }
    }

    protected function removeCookies(Request $request, Response $response, callable $validationFunction): void
    {
        $requestCookies = $request->cookies->all();
        $cookieBasePath = $request->getBasePath();

        $cookiePath = $cookieBasePath . '/';
        $currentPath = $cookieBasePath . $request->getPathInfo();
        $currentPathWithoutSlash = '/' . trim($currentPath, '/');
        foreach ($response->headers->getCookies() as $responseCookie) {
            $cookieName = $responseCookie->getName();

            if (!$validationFunction($cookieName)) {
                if (\array_key_exists($cookieName, $requestCookies)) {
                    continue;
                }

                $response->headers->removeCookie($cookieName);
                $response->headers->removeCookie($cookieName, $cookieBasePath);
                $response->headers->removeCookie($cookieName, $cookiePath);
                $response->headers->removeCookie($cookieName, $currentPath);
                $response->headers->removeCookie($cookieName, $currentPathWithoutSlash);
                $response->headers->removeCookie($cookieName, $request->getBaseUrl());
                $response->headers->removeCookie($cookieName, $cookieBasePath . $request->getBaseUrl());
            }
        }

        foreach ($requestCookies as $cookieKey => $cookieName) {
            if (!$validationFunction($cookieKey)) {
                $host = preg_replace('/^www./', '', $request->getHost());
                foreach ([$host, null] as $cookieHost) {
                    $response->headers->setCookie(new Cookie($cookieKey, null, 0, '/', $cookieHost));
                    $response->headers->setCookie(new Cookie($cookieKey, null, 0, $cookieBasePath, $cookieHost));
                    $response->headers->setCookie(new Cookie($cookieKey, null, 0, $cookiePath, $cookieHost));
                    $response->headers->setCookie(new Cookie($cookieKey, null, 0, $currentPath, $cookieHost));
                    $response->headers->setCookie(new Cookie($cookieKey, null, 0, $currentPathWithoutSlash, $cookieHost));
                    $response->headers->setCookie(new Cookie($cookieKey, null, 0, $request->getBaseUrl(), $cookieHost));
                    $response->headers->setCookie(new Cookie($cookieKey, null, 0, $cookieBasePath . $request->getBaseUrl(), $cookieHost));
                }
            }
        }
    }

    protected function removeInvalidCookiesFromPreferences(Request $request, Response $response, array $preferences): array
    {
        $allowedCookies = $this->cookieGroupCollection;

        foreach ($preferences['groups'] as $group) {
            foreach ($group['cookies'] as $cookie) {
                $cookieCollection = $allowedCookies->getGroupByName($group['name'])->getCookies();

                if ($this->hasCookieWithTechnicalName($cookieCollection, $cookie['name'])) {
                    continue;
                }

                unset($preferences['groups'][$group['name']]['cookies'][$cookie['name']]);
                $this->setNewPreferencesCookie($request, $response, $preferences);
            }
        }

        return $preferences;
    }

    protected function hasCookieWithTechnicalName(CookieCollection $cookieCollection, string $technicalName): bool
    {
        return $cookieCollection->exists(static function (int|string $key, CookieStruct $cookieStruct) use ($technicalName) {
            return $cookieStruct->getName() === $technicalName;
        });
    }

    protected function setNewPreferencesCookie(Request $request, Response $response, array $preferences): void
    {
        $expire = new DateTime();
        $expire->modify('+180 day');

        $response->headers->setCookie(
            new Cookie(self::PREFERENCES_COOKIE_NAME, json_encode($preferences), $expire, $request->getBasePath() . '/', null, false, false, true)
        );
    }

    /**
     * @return array{groups: array<array{name: string, cookies: array<array{name: string, active: bool, ...}>, ...}>, ...}|null null if there are none, or not in the form the shop writes
     */
    private function readPreferences(Request $request): ?array
    {
        $value = $request->cookies->all()[self::PREFERENCES_COOKIE_NAME] ?? null;
        $stored = \is_string($value) ? json_decode($value, true) : null;
        if (!\is_array($stored) || !\is_array($stored['groups'] ?? null)) {
            return null;
        }

        $groups = [];
        foreach ($stored['groups'] as $groupKey => $group) {
            $name = \is_array($group) ? ($group['name'] ?? null) : null;
            if (!\is_string($name) || !\is_array($group['cookies'] ?? null) || !$this->hasGroup($name)) {
                continue;
            }
            $cookies = [];
            foreach ($group['cookies'] as $cookieKey => $cookie) {
                if (\is_array($cookie) && \is_string($cookie['name'] ?? null)) {
                    $cookies[$cookieKey] = ['name' => $cookie['name'], 'active' => (bool) ($cookie['active'] ?? false)] + $cookie;
                }
            }
            $groups[$groupKey] = ['name' => $name, 'cookies' => $cookies] + $group;
        }

        return ['groups' => $groups] + $stored;
    }

    private function hasGroup(string $name): bool
    {
        try {
            $this->cookieGroupCollection->getGroupByName($name);
        } catch (NoCookieGroupByNameKnownException) {
            return false;
        }

        return true;
    }
}
