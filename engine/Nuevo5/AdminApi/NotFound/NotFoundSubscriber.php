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

namespace Nuevo5\AdminApi\NotFound;

use Closure;
use DateTimeImmutable;
use Enlight\Event\SubscriberInterface;
use Enlight_Controller_EventArgs;
use Enlight_Controller_Request_RequestHttp;
use Enlight_Controller_Response_ResponseHttp;
use Psr\Log\LoggerInterface;
use Shopware_Components_Config;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Collects pages of the storefront that were not found, and cleans up at night (cron job "Nuevo5NotFoundCleanup",
 * migration 3218). A failure never reaches the visitor.
 */
final class NotFoundSubscriber implements SubscriberInterface
{
    public const CRON = 'Shopware_CronJob_Nuevo5NotFoundCleanup';

    private const CACHE_HEADER = 'x-shopware-cache-id';

    /**
     * @param Closure(): NotFoundSettings $settings only needed at night
     */
    public function __construct(
        private readonly NotFoundLog $log,
        private readonly Closure $settings,
        private readonly Shopware_Components_Config $config,
        private readonly ContainerInterface $container,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'Enlight_Controller_Front_DispatchLoopShutdown' => 'onShutdown',
            self::CRON => 'cleanUp',
        ];
    }

    /**
     * Mark of a cached page "not found", so that it can be removed when the address gets a redirect.
     */
    public static function cacheId(string $hash): string
    {
        return 'nf' . $hash;
    }

    public function onShutdown(Enlight_Controller_EventArgs $args): void
    {
        $request = $args->getRequest();
        $response = $args->getResponse();
        if (!$request instanceof Enlight_Controller_Request_RequestHttp || !$response instanceof Enlight_Controller_Response_ResponseHttp || !$this->isNotFound($request, $response) || empty($this->config->get(NotFoundSettings::ACTIVE))) {
            return;
        }
        try {
            if (!$this->container->initialized('shop')) {
                return;
            }
            $shop = $this->container->get('shop');
            // Not getQuery(): it also has what the router found for the address
            parse_str((string) $request->getServer('QUERY_STRING', ''), $query);
            $address = NotFoundAddress::of($request->getPathInfo(), $query);
            if ($address === null) {
                return;
            }
            $referer = NotFoundAddress::referer($request->getHeader('Referer'), $request->getHost(), rtrim($request->getBaseUrl(), '/'));
            $this->log->add((int) $shop->getId(), $address, $referer, new DateTimeImmutable());
            $cacheIds = $response->headers->get(self::CACHE_HEADER);
            if ($cacheIds !== null && $cacheIds !== '') {
                $response->headers->set(self::CACHE_HEADER, rtrim($cacheIds, ';') . ';' . self::cacheId($address->hash((int) $shop->getId())) . ';');
            }
        } catch (Throwable $exception) {
            // Without the message: it can contain the address
            $this->logger->warning('A page that was not found could not be recorded.', ['exception' => $exception::class, 'at' => basename($exception->getFile()) . ':' . $exception->getLine()]);
        }
    }

    public function cleanUp(): string
    {
        return $this->log->cleanUp(($this->settings)()->days(), new DateTimeImmutable()) . ' entries deleted';
    }

    private function isNotFound(Enlight_Controller_Request_RequestHttp $request, Enlight_Controller_Response_ResponseHttp $response): bool
    {
        return \in_array($response->getStatusCode(), [404, 410], true)
            && $request->getMethod() === 'GET'
            && !$request->isXmlHttpRequest()
            && $request->getModuleName() === 'frontend'
            && preg_match('~^/*(?:backend|api|widgets|admin-api|media|themes|engine)(?:/|$)~i', $request->getPathInfo()) !== 1;
    }
}
