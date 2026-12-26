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

/**
 * Encrypted values a plugin keeps in tables of its own, see docs/plugins/geheimnisse.md. With it, the commands
 * nuevo5:secrets:* also convert these values, and old keys stay as long as one of them needs one. Register the class as
 * a service with the tag "nuevo5.plugin_sdk.secret_store" ({@see \Nuevo5\PluginSdk\Tags::SECRET_STORE}) and state
 * "storesSecrets": true in extension.json.
 *
 * The store only reads and writes the content of its columns; the shop encrypts, decrypts and checks. Use the connection
 * of the shop (dbal_connection): what fails is rolled back.
 */
#[PluginApi]
interface SecretStore
{
    /**
     * Technical name of the plugin.
     */
    public function plugin(): string;

    /**
     * All values that are not empty, encrypted or not. The shop writes while it reads on: read large tables in parts,
     * ordered by the primary key.
     *
     * @return iterable<PluginSecret>
     */
    public function secrets(): iterable;

    /**
     * What the place contains now, null if it does not exist any more. Read it with FOR UPDATE.
     */
    public function read(PluginSecret $secret): ?string;

    /**
     * Writes the new content. An encrypted value is longer than a plain one; the shop reads it again and takes
     * everything back if a part is missing.
     */
    public function write(PluginSecret $secret, string $content): void;

    /**
     * Gives up a value nobody can decrypt any more, for example by emptying the column. False if it has to stay: old keys
     * can then not be removed.
     */
    public function discard(PluginSecret $secret): bool;
}
