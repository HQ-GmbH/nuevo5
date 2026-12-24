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

namespace Nuevo5\PluginSdk\Webhook;

use Attribute;
use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Marks the method of a route as the receiver of webhooks of another service. Stands next to
 * {@see \Nuevo5\AdminApi\Attribute\AdminRoute} with the ACL rule "public". The shop then checks size, signature and time
 * before it calls the method, lets every message through only once and slows down who sends wrong signatures.
 *
 * Guide: docs/plugins/webhooks.md.
 */
#[PluginApi]
#[Attribute(Attribute::TARGET_METHOD)]
final class IncomingWebhook
{
    /**
     * @param string                              $secret           name of the secret in {@see IncomingSecrets}, usually
     *                                                              the prefix of the plugin; empty only with a verifier
     * @param int                                 $maxBytes         largest message, else the answer is 413
     * @param int                                 $toleranceSeconds how much the time of a message may differ from that of
     *                                                              the shop, 30 to 3600
     * @param class-string<IncomingVerifier>|null $verifier         public service of the plugin for services with a
     *                                                              signature of their own
     */
    public function __construct(
        public readonly string $secret = '',
        public readonly int $maxBytes = 262144,
        public readonly int $toleranceSeconds = 300,
        public readonly ?string $verifier = null,
    ) {
        if ($secret === '' && $verifier === null) {
            throw new InvalidArgumentException('An incoming webhook needs the name of its secret or a verifier.');
        }
        if ($secret !== '') {
            IncomingSecrets::assertName($secret);
        }
        if ($maxBytes < 1 || $maxBytes > 10485760) {
            throw new InvalidArgumentException('Messages of an incoming webhook may have 1 byte to 10 MB.');
        }
        if ($toleranceSeconds < 30 || $toleranceSeconds > 3600) {
            throw new InvalidArgumentException('The tolerance of an incoming webhook must be 30 to 3600 seconds.');
        }
    }
}
