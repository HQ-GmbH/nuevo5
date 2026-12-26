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

namespace Nuevo5\Components\HttpCache;

use Closure;
use Enlight\Event\SubscriberInterface;
use Enlight_Controller_EventArgs;
use Enlight_Controller_Request_RequestHttp;
use Shopware\Bundle\CookieBundle\Services\CookieHandlerInterface;
use Shopware\Bundle\CookieBundle\Services\CookieRemoveHandler;
use Shopware\Components\Privacy\CookieRemoveSubscriber;
use Shopware_Components_Config;

/**
 * New cookies wait for the consent of the visitor. For single cookies the HTTP cache does this if it is on.
 *
 * Every request passes here, also those of the REST API and the backend. The handler reads the shop, texts and settings
 * from the database, so it is only made for a page that has something to hold back.
 */
final class NewCookiesSubscriber implements SubscriberInterface
{
    /**
     * @param Closure(): CookieHandlerInterface $cookieHandler
     */
    public function __construct(
        private readonly Shopware_Components_Config $config,
        private readonly Closure $cookieHandler,
        private readonly bool $httpCacheEnabled,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [
            // Late, cookies of other subscribers count as well
            'Enlight_Controller_Front_DispatchLoopShutdown' => ['onDispatchLoopShutdown', 1000],
        ];
    }

    public function onDispatchLoopShutdown(Enlight_Controller_EventArgs $args): void
    {
        $request = $args->getRequest();
        if (!$request instanceof Enlight_Controller_Request_RequestHttp
            || !\in_array(strtolower((string) $request->getModuleName()), ['frontend', 'widgets'], true)
            || !$this->config->get('cookie_note_mode')
            || !$this->config->get('show_cookie_note')
        ) {
            return;
        }

        $singleCookies = (int) $this->config->get('cookie_note_mode') === CookieRemoveSubscriber::COOKIE_MODE_TECHNICAL;
        if ((int) $request->cookies->get('allowCookie') === 1 || ($singleCookies && $this->httpCacheEnabled)) {
            return;
        }

        $handler = new CookieRemoveHandler(($this->cookieHandler)()->getCookies());
        $handler->removeNewCookies($request, $args->getResponse(), $singleCookies);
    }
}
