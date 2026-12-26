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

namespace Nuevo5\Components\Http;

use Enlight\Event\SubscriberInterface;
use Enlight_Controller_EventArgs;
use Enlight_Controller_Request_RequestHttp as Request;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

/**
 * Public pages expect one value in these fields. A list in such a field counts as not sent, so that the form answers as
 * it does to an empty field. Fields that may hold lists, also those of plugins, are not listed here.
 */
final class SingleValues implements SubscriberInterface
{
    private const EVERYWHERE = ['sTarget', 'sTargetAction', 'sCurrency', 'sLanguage', '__shop', '__currency'];

    private const FILTERS = ['s', 'f', 'var', 'c', 'cf', 'rating', 'sSupplier', 'sFilterProperties', 'variants', 'sCategory', 'categoryFilter'];

    /**
     * Names in addresses that become another controller only later (ViewportForward), "cat" for example in the
     * readable addresses of categories
     */
    private const OTHER_NAMES = [
        'cat' => ['listing'],
        'login' => ['account', 'login'],
        'searchfuzzy' => ['search', 'index'],
        'support' => ['forms', 'index'],
    ];

    /**
     * Controller or controller/action, without "_" and "-"
     */
    private const FIELDS = [
        'account/login' => ['email', 'password', 'passwordMD5'],
        'blog/index' => ['sFilterDate', 'sFilterAuthor', 'sFilterTags'],
        'blog/rating' => ['name', 'eMail', 'headline', 'comment', 'points', 'sConfirmation'],
        'captcha/getcaptchabyname' => ['captchaName'],
        'checkout' => ['sAdd', 'sQuantity', 'sVoucher', 'sComment'],
        'checkout/saveshippingpayment' => ['payment', 'sPayment', 'sDispatch'],
        'detail/index' => ['number'],
        'detail/productquickview' => ['ordernumber', 'number'],
        'detail/rating' => ['sVoteName', 'sVoteMail', 'sVoteSummary', 'sVoteStars', 'sVoteComment', 'sConfirmation'],
        'forms/index' => ['Submit', 'sInquiry', 'sOrdernumber', 'sFid'],
        'index/index' => ['themeHash'],
        'index/menu' => ['group'],
        'index/refreshstatistic' => ['partner', 'referer', 'requestPage', 'requestController'],
        'listing' => self::FILTERS,
        'listing/productnavigation' => ['ordernumber', 'categoryId'],
        'newsletter/index' => ['newsletter', 'salutation', 'firstname', 'lastname', 'street', 'zipcode', 'city'],
        'search' => self::FILTERS,
    ];

    /**
     * Cookies of the shop. The caches and the shop itself read them before any page is chosen.
     */
    private const COOKIES = ['shop', 'currency', 'x-ua-device', 'x-cache-context-hash', 'cookiePreferences', 'allowCookie'];

    public static function cleanCookies(SymfonyRequest $request): void
    {
        $cookies = $request->cookies->all();
        foreach (self::COOKIES as $name) {
            if (\is_array($cookies[$name] ?? null)) {
                $request->cookies->remove($name);
            }
        }
    }

    public static function getSubscribedEvents(): array
    {
        // Before the plugins, which already read these fields
        return ['Enlight_Controller_Front_RouteShutdown' => ['onRouteShutdown', -200]];
    }

    public function onRouteShutdown(Enlight_Controller_EventArgs $args): void
    {
        $request = $args->getRequest();
        if ($request instanceof Request && \in_array($request->getModuleName(), ['', null, 'frontend', 'widgets'], true)) {
            $this->apply($request);
        }
    }

    public function apply(Request $request): void
    {
        $controller = self::plain($request->getControllerName()) ?: 'index';
        $action = self::plain($request->getActionName()) ?: 'index';
        if ($request->getModuleName() !== 'widgets' && isset(self::OTHER_NAMES[$controller])) {
            [$controller, $action] = [...self::OTHER_NAMES[$controller], $action];
        }
        $names = [...self::EVERYWHERE, ...self::FIELDS[$controller] ?? [], ...self::FIELDS[$controller . '/' . $action] ?? []];

        foreach ($names as $name) {
            if (\is_array($request->getQuery($name))) {
                $request->setQuery($name, null);
                $request->query->remove($name);
            }
            if (\is_array($request->getPost($name))) {
                $request->setPost($name, null);
                $request->request->remove($name);
            }
            if (\is_array($request->getUserParam($name))) {
                $request->setParam($name, null);
            }
        }
    }

    private static function plain(?string $name): string
    {
        return strtolower(str_replace(['_', '-'], '', (string) $name));
    }
}
