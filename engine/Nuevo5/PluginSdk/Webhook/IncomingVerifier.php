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

use Nuevo5\PluginSdk\PluginApi;
use Symfony\Component\HttpFoundation\Request;

/**
 * Checks the signature of a service that does not use the format of the shop. A public service of the plugin, named in
 * {@see IncomingWebhook}. Size, time, repetition and the brake for wrong signatures stay with the shop.
 */
#[PluginApi]
interface IncomingVerifier
{
    /**
     * Compare signatures with hash_equals() only, and calculate them over $request->getContent() as it is, not over
     * decoded and encoded data.
     *
     * @return IncomingMessage|null null if the signature is wrong or missing
     */
    public function verify(Request $request): ?IncomingMessage;
}
