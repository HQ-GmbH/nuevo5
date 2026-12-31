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

use Closure;
use Enlight_Components_Session_Namespace;
use Enlight_Event_EventManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

/**
 * Work that the visitor does not wait for, e.g. sending a mail: it runs in the same PHP process once the answer is sent.
 *
 * That needs a web server interface that can end the answer (PHP-FPM, LiteSpeed). With others and on the console the work
 * runs at once, as before. An error after the answer is logged, nobody else sees it.
 */
final class AfterResponse
{
    private const FUNCTIONS = ['fastcgi_finish_request', 'litespeed_finish_request'];

    private readonly bool $isPossible;

    private bool $isListening = false;

    /**
     * @var list<array{string, Closure(): mixed}>
     */
    private array $work = [];

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Enlight_Event_EventManager $events,
        private readonly LoggerInterface $logger,
        ?bool $isPossible = null,
    ) {
        $this->isPossible = $isPossible ?? array_filter(self::FUNCTIONS, function_exists(...)) !== [];
    }

    /**
     * False if {@see self::run()} works at once and the visitor waits.
     */
    public function isPossible(): bool
    {
        return $this->isPossible;
    }

    /**
     * @param string           $name for the log
     * @param Closure(): mixed $work
     */
    public function run(string $name, Closure $work): void
    {
        if (!$this->isPossible) {
            $work();

            return;
        }
        if (!$this->isListening) {
            $this->isListening = true;
            $this->events->addListener(KernelEvents::TERMINATE, $this->finish(...));
        }
        $this->work[] = [$name, $work];
    }

    private function finish(): void
    {
        $work = $this->work;
        $this->work = [];
        if ($work === []) {
            return;
        }
        $this->closeSessions();
        foreach (self::FUNCTIONS as $function) {
            if (\function_exists($function)) {
                $function();
            }
        }
        foreach ($work as [$name, $closure]) {
            try {
                $closure();
            } catch (Throwable $exception) {
                // Without the message: that of a mail server contains the address
                $this->logger->error(sprintf('%s failed after the answer was sent.', $name), ['exception' => $exception::class, 'code' => $exception->getCode(), 'file' => $exception->getFile(), 'line' => $exception->getLine()]);
            }
        }
    }

    /**
     * The next request of the visitor would otherwise wait for the work.
     */
    private function closeSessions(): void
    {
        foreach (['session', 'backendsession'] as $name) {
            $session = $this->container->initialized($name) ? $this->container->get($name) : null;
            if ($session instanceof Enlight_Components_Session_Namespace && $session->isStarted()) {
                $session->save();
            }
        }
    }
}
