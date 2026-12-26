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

namespace Nuevo5\PluginSdk\Secret;

use Nuevo5\PluginSdk\PluginApi;
use SensitiveParameter;

/**
 * Encrypts texts with the key of the shop, for values a plugin keeps in tables of its own ({@see SecretStore}). Service
 * of the shop with the name of this interface.
 *
 * The context names the kind of value, e.g. "acme.token": letters, digits, ".", "_" and "-", at most 100 characters. A
 * value can only be decrypted with the context it was encrypted with.
 */
#[PluginApi]
interface SecretCipher
{
    /**
     * An empty text stays empty. Without a key, or with encryption switched off, the text stays as it is.
     */
    public function seal(string $context, #[SensitiveParameter] string $plain): string;

    /**
     * A plain text stays as it is. Null if the text cannot be decrypted; keep the stored one then, the key may come back.
     */
    public function open(string $context, string $stored): ?string;
}
