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

namespace Shopware\Tests\Functional\PluginSdk\Fixtures;

use DateTimeImmutable;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\PluginSdk\Webhook\IncomingMessage;
use Nuevo5\PluginSdk\Webhook\IncomingVerifier;
use Nuevo5\PluginSdk\Webhook\IncomingWebhook;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes of a plugin for messages of another service, and the check of a signature of another kind.
 */
final class IncomingController implements IncomingVerifier
{
    /**
     * @var list<string>
     */
    public array $received = [];

    /**
     * Status of the answer, 0 for an exception
     */
    public int $answer = 202;

    #[AdminRoute(path: '/plugins/n5-incoming/hook', methods: ['POST'], name: 'plugin.n5_incoming.hook', acl: AdminRoute::ACL_PUBLIC)]
    #[IncomingWebhook(secret: 'n5-incoming', maxBytes: 1000)]
    public function hook(Request $request): Response
    {
        $this->received[] = $request->getContent();
        if ($this->answer === 0) {
            throw new RuntimeException('The plugin fails.');
        }

        return new Response(null, $this->answer);
    }

    #[AdminRoute(path: '/plugins/n5-incoming/own', methods: ['POST'], name: 'plugin.n5_incoming.own', acl: AdminRoute::ACL_PUBLIC)]
    #[IncomingWebhook(verifier: self::class)]
    public function own(Request $request): Response
    {
        return $this->hook($request);
    }

    public function verify(Request $request): ?IncomingMessage
    {
        return match ($request->getContent()) {
            'right' => new IncomingMessage('own_1', new DateTimeImmutable()),
            'old' => new IncomingMessage('own_2', new DateTimeImmutable('-1 hour')),
            default => null,
        };
    }
}
