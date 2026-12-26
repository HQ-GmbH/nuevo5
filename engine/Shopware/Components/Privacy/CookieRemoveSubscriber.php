<?php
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

namespace Shopware\Components\Privacy;

use Enlight\Event\SubscriberInterface;
use Enlight_Controller_ActionEventArgs;
use Enlight_Controller_EventArgs;
use Enlight_Controller_Request_RequestHttp;
use Shopware\Bundle\CookieBundle\CookieGroupCollection;
use Shopware\Bundle\CookieBundle\Services\CookieHandlerInterface;
use Shopware\Bundle\CookieBundle\Services\CookieRemoveHandler;
use Shopware_Components_Config as Config;

class CookieRemoveSubscriber implements SubscriberInterface
{
    public const COOKIE_MODE_NOTICE = 0;
    public const COOKIE_MODE_TECHNICAL = 1;
    public const COOKIE_MODE_ALL = 2;

    /**
     * @var bool
     */
    private $cookieRemovalActive;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var CookieHandlerInterface
     */
    private $cookieHandler;

    /**
     * @var bool
     */
    private $httpCacheEnabled;

    public function __construct(Config $config, CookieHandlerInterface $cookieHandler, bool $httpCacheEnabled)
    {
        $this->cookieRemovalActive = $config->get('cookie_note_mode') && $config->get('show_cookie_note');
        $this->config = $config;
        $this->cookieHandler = $cookieHandler;
        $this->httpCacheEnabled = $httpCacheEnabled;
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'Enlight_Controller_Action_PostDispatch_Frontend' => 'onPostDispatch',
            'Enlight_Controller_Action_PostDispatch_Widgets' => 'onPostDispatch',
            // Late, cookies of other subscribers count as well
            'Enlight_Controller_Front_DispatchLoopShutdown' => ['onDispatchLoopShutdown', 1000],
        ];
    }

    public function onPostDispatch(Enlight_Controller_ActionEventArgs $args): void
    {
        $controller = $args->getSubject();
        $controller->View()->assign('httpCacheEnabled', $this->httpCacheEnabled);

        if (!$this->cookieRemovalActive) {
            return;
        }

        if ($this->httpCacheEnabled) {
            $controller->Response()->headers->set(
                CookieRemoveHandler::COOKIE_CONFIG_KEY,
                json_encode([
                    'cookieNoteMode' => $this->config->get('cookie_note_mode'),
                    'showCookieNote' => $this->config->get('show_cookie_note'),
                ], JSON_THROW_ON_ERROR)
            );
        }

        $allowCookie = (int) $controller->Request()->cookies->get('allowCookie');
        if ($this->config->get('cookie_note_mode') !== self::COOKIE_MODE_TECHNICAL) {
            if ($allowCookie === 1) {
                return;
            }

            header_remove('Set-Cookie');

            return;
        }

        if ($this->httpCacheEnabled) {
            $controller->Response()->headers->set(
                CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY,
                base64_encode(serialize($this->cookieHandler->getCookies()))
            );
        }

        $controller->View()->assign(
            'cookieGroups',
            $this->convertToArray($this->cookieHandler->getCookies())
        );
    }

    /**
     * New cookies wait for the consent of the visitor. For single cookies the HTTP cache does this if it is on.
     */
    public function onDispatchLoopShutdown(Enlight_Controller_EventArgs $args): void
    {
        $request = $args->getRequest();
        if (!$this->cookieRemovalActive || !$request instanceof Enlight_Controller_Request_RequestHttp || !\in_array(strtolower((string) $request->getModuleName()), ['frontend', 'widgets'], true)) {
            return;
        }

        $singleCookies = (int) $this->config->get('cookie_note_mode') === self::COOKIE_MODE_TECHNICAL;
        if ((int) $request->cookies->get('allowCookie') === 1 || ($singleCookies && $this->httpCacheEnabled)) {
            return;
        }

        $handler = new CookieRemoveHandler($this->cookieHandler->getCookies());
        $handler->removeNewCookies($request, $args->getResponse(), $singleCookies);
    }

    private function convertToArray(CookieGroupCollection $cookieGroupCollection): array
    {
        return json_decode(json_encode($cookieGroupCollection), true);
    }
}
