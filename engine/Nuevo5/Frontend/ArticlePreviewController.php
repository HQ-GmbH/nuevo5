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

namespace Nuevo5\Frontend;

use Enlight_Components_Session_Namespace;
use Enlight_Controller_Action;
use Enlight_Controller_ActionEventArgs;
use Enlight_Event_EventManager;
use Enlight_Event_Handler_Default;
use Nuevo5\Components\ArticlePreview\ArticlePreviewException;
use Nuevo5\Components\ArticlePreview\ArticlePreviewScope;
use Nuevo5\Components\ArticlePreview\ArticlePreviewService;
use Shopware\Models\Shop\DetachedShop;
use Shopware_Controllers_Frontend_Detail;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop side of the article preview (step C3c10): redeems the one-time link of the Admin API
 * (POST /admin-api/v1/articles/{id}/preview) and shows the article in the shop the link was issued for. Address:
 * {shop URL}/articlepreview?articleId={id}&token={token}&__shop={shop id}; "__shop" lets the shop switch to a
 * language shop without an address of its own first (as the language switch of the shop does).
 *
 * Replaces Shopware_Controllers_Backend_Article::previewDetailAction() of the Ext JS backend for the new backend. As
 * there, the session is marked as "Admin" (no HTTP cache, no statistics). An active article: redirect to its page,
 * as there. An inactive article (the Ext JS preview showed the error page): its page is shown in this request only,
 * the queries of the article page find it and its main variant (usually inactive, too) through
 * {@see ArticlePreviewScope}; the answer must never be cached ("no-store"). Nobody is signed in, and no other
 * inactive article or variant becomes visible.
 */
class ArticlePreviewController extends Enlight_Controller_Action
{
    public function __construct(
        private readonly ArticlePreviewService $service,
        private readonly ArticlePreviewScope $scope,
    ) {
    }

    public function indexAction(): void
    {
        $response = $this->Response();
        self::privateHeaders($response);

        $request = $this->Request();
        $token = $request->getQuery('token');
        $articleId = $request->getQuery('articleId');
        /** @var DetachedShop $shop */
        $shop = $this->get('shop');
        $shopId = (int) $shop->getId();

        try {
            $grant = $this->service->redeem(
                \is_string($token) ? $token : '',
                \is_string($articleId) && ctype_digit($articleId) ? (int) $articleId : 0,
                $shopId
            );
            if (!$this->service->isAllowed($grant['userId'])) {
                throw new ArticlePreviewException(ArticlePreviewException::NOT_ALLOWED, $grant);
            }
            $active = $this->service->isActive($grant['articleId']);
            if ($active === null) {
                throw new ArticlePreviewException(ArticlePreviewException::ARTICLE_UNAVAILABLE, $grant);
            }
        } catch (ArticlePreviewException $exception) {
            $this->service->log('rejected (' . $exception->getReason() . ')', $exception->getGrant(), $shopId);
            $this->Front()->Plugins()->ViewRenderer()->setNoRender(true);
            $response->setStatusCode(Response::HTTP_FORBIDDEN);
            $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
            $response->setContent("Der Vorschaulink ist ungültig oder abgelaufen. Bitte im Backend neu öffnen.\n"
                . "The preview link is invalid or has expired. Please open it again from the backend.\n");

            return;
        }

        // As the preview of the Ext JS backend: no HTTP cache and no statistics for this visitor
        /** @var Enlight_Components_Session_Namespace $session */
        $session = $this->get('session');
        $session->set('Admin', true);
        $this->service->log($active ? 'shown' : 'shown (inactive)', $grant, $shopId);

        if ($active) {
            $this->redirect(['controller' => 'detail', 'sArticle' => $grant['articleId']]);

            return;
        }

        // Inactive article: shown in this request only, never cached
        $this->scope->allow($grant['articleId']);
        $events = $this->get('events');
        if ($events instanceof Enlight_Event_EventManager) {
            // The page also tells search engines not to index it (meta tag next to the X-Robots-Tag header); after
            // the SEO plugin (default position), which sets the default of the shop, and before the template is rendered (400)
            $robots = new Enlight_Event_Handler_Default('Enlight_Controller_Action_PostDispatch', static function (Enlight_Controller_ActionEventArgs $args) use (&$robots, $events): void {
                // Not the preview action itself: its post-dispatch already sees the forwarded request
                if (!$args->getSubject() instanceof Shopware_Controllers_Frontend_Detail) {
                    return;
                }
                $args->getSubject()->View()->assign('SeoMetaRobots', 'noindex,nofollow');
                if ($robots instanceof Enlight_Event_Handler_Default) {
                    $events->removeListener($robots);
                }
            }, 390);
            $events->registerListener($robots);
            $scope = $this->scope;
            $handler = new Enlight_Event_Handler_Default('Enlight_Controller_Front_DispatchLoopShutdown', static function () use (&$handler, $robots, $events, $scope, $response): void {
                self::privateHeaders($response);
                $scope->clear();
                $events->removeListener($robots);
                if ($handler instanceof Enlight_Event_Handler_Default) {
                    $events->removeListener($handler);
                }
            });
            $events->registerListener($handler);
        }
        $this->forward('index', 'detail', 'frontend', ['sArticle' => $grant['articleId']]);
    }

    private static function privateHeaders(Response $response): void
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        // The token is part of the address: it must not reach other sites or search engines
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
    }
}
