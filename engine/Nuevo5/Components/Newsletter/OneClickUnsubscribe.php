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

namespace Nuevo5\Components\Newsletter;

use Enlight_Controller_Request_RequestHttp;
use Psr\Log\LoggerInterface;
use Shopware\Models\Shop\Shop;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Unsubscribing with one click in the mail program (RFC 8058). The kernel hands over only POST requests to the address
 * in the header of the mail, before the shop starts a session, sets cookies or redirects. The signed reference takes the
 * place of the CSRF token. All other methods get the page of the shop, which only asks
 * ({@see \Shopware_Controllers_Frontend_Newsletter::unsubscribeAction()}).
 *
 * The answer to a well-formed call is always the same, whether the reference is valid or not.
 */
class OneClickUnsubscribe
{
    /**
     * The only content that unsubscribes, as demanded by RFC 8058
     */
    private const CONTENT = ['List-Unsubscribe' => 'One-Click'];

    public function __construct(
        private readonly NewsletterUnsubscribeLinks $links,
        private readonly NewsletterUnsubscriber $unsubscriber,
        private readonly ContainerInterface $container,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function isCall(Request $request): bool
    {
        return $request->getRealMethod() === Request::METHOD_POST && self::reference($request) !== null;
    }

    public function handle(Enlight_Controller_Request_RequestHttp $request): Response
    {
        if ($request->request->all() !== self::CONTENT) {
            return $this->answer(Response::HTTP_BAD_REQUEST, 'Bad request');
        }
        try {
            $email = $this->links->resolve(NewsletterUnsubscribeLinks::ONE_CLICK, self::reference($request));
            if ($email !== null) {
                $this->setShop($request);
                $this->unsubscriber->unsubscribe(strtolower(trim($email)));
            }
        } catch (Throwable $exception) {
            // The message may contain the address
            $this->logger->error('Unsubscribing with one click failed: ' . $exception::class . ' in ' . $exception->getFile() . ':' . $exception->getLine());

            return $this->answer(Response::HTTP_INTERNAL_SERVER_ERROR, 'Error');
        }

        return $this->answer(Response::HTTP_OK, 'OK');
    }

    /**
     * Shop and its settings, for plugins that listen to the event. The full registration of the shop would start a
     * session.
     */
    private function setShop(Enlight_Controller_Request_RequestHttp $request): void
    {
        $repository = $this->container->get('models')->getRepository(Shop::class);
        $shop = $repository->getActiveByRequest($request) ?? $repository->getActiveDefault();
        $this->container->set('shop', $shop);
        $this->container->get('config')->setShop($shop);
    }

    private static function reference(Request $request): ?string
    {
        // The address of the shop may have a path, e.g. of a language shop
        $pattern = '#' . preg_quote(NewsletterUnsubscribeLinks::ONE_CLICK_PATH, '#') . '([^/]+)/?\z#';

        return preg_match($pattern, $request->getPathInfo(), $match) === 1 ? $match[1] : null;
    }

    private function answer(int $status, string $text): Response
    {
        return new Response($text, $status, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
