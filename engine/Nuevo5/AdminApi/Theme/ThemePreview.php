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

namespace Nuevo5\AdminApi\Theme;

use Enlight_Components_Session_Namespace;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\OptinServiceInterface;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Repository as ShopRepository;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shows a theme in the shop of the signed-in user only: the theme is noted in a storefront session, a link valid for a
 * short time and only once hands this session to the browser. Visitors keep the assigned theme.
 */
class ThemePreview
{
    /**
     * Seconds the link is valid
     */
    public const SECONDS = 300;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly ModelManager $models,
        private readonly OptinServiceInterface $optin,
        private readonly Enlight_Event_EventManager $events,
    ) {
    }

    /**
     * @return array{url: string, expiresIn: int}
     */
    public function start(Template $theme, int $shopId, Request $request, AdminApiContext $context): array
    {
        self::requireSession($context);
        $shop = $this->shop($shopId);
        if ($shop === null) {
            throw ThemeProblem::conflict('shop_inactive', 'The shop is not active, so it cannot be opened.');
        }
        $session = $this->openSession($shop);
        $session->set('template', $theme->getTemplate());
        $session->set('Admin', true);
        $this->events->notify('Shopware_Theme_Preview_Starts', ['session' => $session, 'shop' => $shop, 'theme' => $theme]);

        $hash = $this->optin->add(OptinServiceInterface::TYPE_THEME_PREVIEW, self::SECONDS, [
            'sessionName' => $session->getName(),
            'sessionValue' => $session->get('sessionId'),
        ]);
        $session->save();

        return ['url' => self::shopUrl($shop, $request) . '/?' . http_build_query(['themeHash' => $hash]), 'expiresIn' => self::SECONDS];
    }

    /**
     * The storefront session of this browser shows the assigned theme again. Nothing to do for access tokens and
     * inactive shops.
     */
    public function stop(int $shopId, AdminApiContext $context): void
    {
        if ($context->getSession() === null) {
            return;
        }
        $shop = $this->shop($shopId);
        if ($shop === null) {
            return;
        }
        $session = $this->openSession($shop);
        $session->remove('template');
        $session->save();
    }

    public static function requireSession(AdminApiContext $context): void
    {
        if ($context->getIntegrationTokenId() !== null || $context->getSession() === null) {
            throw new ProblemException(403, 'Forbidden', 'A preview needs a signed-in user, it is not possible with an access token.', extensions: ['code' => 'session_required']);
        }
    }

    private function shop(int $shopId): ?Shop
    {
        /** @var ShopRepository $shops */
        $shops = $this->models->getRepository(Shop::class);
        $shop = $shops->getActiveById($shopId);

        return $shop instanceof Shop ? $shop : null;
    }

    /**
     * Closes the session of the backend and opens the one of the storefront, as the classic theme manager does.
     */
    private function openSession(Shop $shop): Enlight_Components_Session_Namespace
    {
        $this->container->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        // Texts of the backend do not depend on a shop
        $this->container->get('snippets')->resetShop();
        $session = $this->container->get('session');
        \assert($session instanceof Enlight_Components_Session_Namespace);
        if (!$session->isStarted()) {
            $session->start();
        }

        return $session;
    }

    private static function shopUrl(Shop $shop, Request $request): string
    {
        $host = (string) $shop->getHost();
        $origin = $host !== ''
            ? ($shop->getSecure() ? 'https://' : 'http://') . $host
            : $request->getSchemeAndHttpHost();

        return $origin . rtrim((string) ($shop->getBaseUrl() ?: $shop->getBasePath()), '/');
    }
}
