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

namespace Nuevo5\AdminApi\Security;

use Enlight_Components_Session_Namespace;
use Nuevo5\AdminApi\Routing\AdminPaths;
use PDO;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Components\Session\PdoSessionHandler;
use Shopware_Components_Config;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBag;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

/**
 * Opens the backend session of the Ext JS backend for the Admin API.
 *
 * Both backends share one session (same name, same storage, same ID). The Ext JS backend sends its cookie
 * for "<base>/backend/" only, so the session cookie is set a second time for the path of the Admin API.
 * The cookie never reaches the storefront.
 */
final class BackendSessionManager
{
    public const SESSION_NAME = 'SHOPWAREBACKEND';

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly AdminPaths $paths,
    ) {
    }

    public function hasSessionCookie(Request $request): bool
    {
        $id = $request->cookies->get($this->getSessionName());

        return \is_string($id) && preg_match('/^[a-zA-Z0-9,-]{22,256}$/', $id) === 1;
    }

    /**
     * Starts the backend session and registers it as "backendsession", so the "auth" service uses it.
     */
    public function start(Request $request): Enlight_Components_Session_Namespace
    {
        $options = $this->getOptions($request);

        if (!empty($options['unitTestEnabled'])) {
            // Tests: keep the session of the test run, as the mock storage has no cookie to find it again.
            $existing = $this->container->initialized('backendsession') ? $this->container->get('backendsession') : null;
            if ($existing instanceof Enlight_Components_Session_Namespace) {
                if (!$existing->isStarted()) {
                    $existing->start();
                }

                return $existing;
            }
            $storage = new MockArraySessionStorage();
        } else {
            $handler = $this->createSaveHandler();
            $storage = new NativeSessionStorage(array_diff_key($options, ['unitTestEnabled' => true]), $handler);
        }

        $session = new Enlight_Components_Session_Namespace($storage, new AttributeBag('ShopwareBackend'));
        $session->start();

        $this->container->set('backendsession', $session);

        return $session;
    }

    /**
     * After a sign-in through the Admin API: the session cookie also for the Ext JS backend.
     */
    public function addLegacyBackendCookie(Request $request, Response $response, string $sessionId): void
    {
        $response->headers->setCookie($this->createCookie($request, $sessionId, AdminPaths::getLegacyBackendCookiePath($request->getBaseUrl())));
    }

    /**
     * After a sign-in in the Ext JS backend: the session cookie also for the Admin API.
     */
    public function addApiCookie(Request $request, Response $response, string $sessionId): void
    {
        $response->headers->setCookie($this->createCookie($request, $sessionId, $this->paths->getApiCookiePath($request->getBaseUrl())));
    }

    /**
     * After signing out: removes the cookie for both paths.
     */
    public function clearCookies(Request $request, Response $response): void
    {
        $base = $request->getBaseUrl();
        foreach ([$this->paths->getApiCookiePath($base), AdminPaths::getLegacyBackendCookiePath($base)] as $path) {
            $response->headers->clearCookie($this->getSessionName(), $path, null, $request->isSecure(), true, Cookie::SAMESITE_LAX);
        }
    }

    private function createCookie(Request $request, string $sessionId, string $path): Cookie
    {
        return Cookie::create($this->getSessionName())
            ->withValue($sessionId)
            ->withExpires(0)
            ->withPath($path)
            ->withSecure($request->isSecure())
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX);
    }

    private function getSessionName(): string
    {
        /** @var array<string, mixed> $options */
        $options = $this->container->getParameter('shopware.backendsession');

        return (string) ($options['name'] ?? self::SESSION_NAME);
    }

    /**
     * Same options as the backend auth plugin, but with the cookie path of the Admin API.
     *
     * @return array<string, mixed>
     */
    private function getOptions(Request $request): array
    {
        /** @var array<string, mixed> $options */
        $options = $this->container->getParameter('shopware.backendsession');

        $options['cookie_path'] = $this->paths->getApiCookiePath($request->getBaseUrl());
        $options['cookie_secure'] = $request->isSecure();
        $options['cookie_httponly'] = true;
        $options['cookie_samesite'] = Cookie::SAMESITE_LAX;
        $options['use_strict_mode'] = true;
        if (empty($options['gc_maxlifetime'])) {
            $timeout = (int) $this->container->get(Shopware_Components_Config::class)->get('backendTimeout', 60 * 90);
            $options['gc_maxlifetime'] = $timeout ?: 315360000;
        }
        unset($options['locking'], $options['save_handler'], $options['save_path']);

        return $options;
    }

    /**
     * Same handler as the backend auth plugin (Shopware\Components\Session\PdoSessionHandler): the table
     * s_core_sessions_backend has the columns id, data, expiry and modified. The handler of Symfony expects a
     * lifetime column (sess_lifetime) instead of expiry and failed with "Unknown column" (fixed 2026-12-18).
     */
    private function createSaveHandler(): ?PdoSessionHandler
    {
        /** @var array<string, mixed> $options */
        $options = $this->container->getParameter('shopware.backendsession');

        if (isset($options['save_path'])) {
            ini_set('session.save_path', (string) $options['save_path']);
        }
        if (isset($options['save_handler']) && $options['save_handler'] !== 'db') {
            ini_set('session.save_handler', (string) $options['save_handler']);

            return null;
        }

        /** @var array<string, mixed> $dbOptions */
        $dbOptions = $this->container->getParameter('shopware.db');
        $connection = Db::createPDO($dbOptions);
        \assert($connection instanceof PDO);

        return new PdoSessionHandler($connection, [
            'db_table' => 's_core_sessions_backend',
            'db_id_col' => 'id',
            'db_data_col' => 'data',
            'db_expiry_col' => 'expiry',
            'db_time_col' => 'modified',
            'lock_mode' => !empty($options['locking']) ? PdoSessionHandler::LOCK_TRANSACTIONAL : PdoSessionHandler::LOCK_NONE,
        ]);
    }
}
