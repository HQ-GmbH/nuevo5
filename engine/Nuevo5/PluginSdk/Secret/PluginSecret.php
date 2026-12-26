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

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;
use SensitiveParameter;

/**
 * One value of a {@see SecretStore}.
 */
#[PluginApi]
final class PluginSecret
{
    /**
     * Contexts of the shop itself
     */
    private const RESERVED = '~^(?:setting\.|cache\.|incoming\.|webhook$)~D';

    /**
     * @param string $place   where the value is, for the store itself and for messages, e.g. "acme_account.token:17"; no personal data
     * @param string $context the one the value is encrypted with ({@see SecretCipher}); letters, digits, ".", "_" and "-"
     * @param string $content content of the column, encrypted or not
     */
    public function __construct(
        public readonly string $place,
        public readonly string $context,
        #[SensitiveParameter]
        public readonly string $content,
    ) {
        if (preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $context) !== 1 || preg_match(self::RESERVED, $context) === 1) {
            throw new InvalidArgumentException('The context of a secret has to consist of letters, digits, ".", "_" and "-", and it must not be one of the shop.');
        }
    }

    /**
     * Neither var_dump() nor an error message shows the content.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['place' => $this->place, 'context' => $this->context];
    }
}
