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

use DateTimeImmutable;
use Nuevo5\PluginSdk\PluginApi;

/**
 * What an {@see IncomingVerifier} has read from a request with a valid signature.
 */
#[PluginApi]
final class IncomingMessage
{
    /**
     * @param string            $id   id of the message; the same one is processed only once
     * @param DateTimeImmutable $time when it was sent, from the signed part of the request
     */
    public function __construct(
        public readonly string $id,
        public readonly DateTimeImmutable $time,
    ) {
    }
}
