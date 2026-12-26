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

namespace Nuevo5\Components\Config\Secret;

/**
 * What is encrypted and with which key. Contains names of settings, never values or keys.
 */
final class SecretStatus
{
    /**
     * @param SecretKeys::SOURCE_*|null  $source
     * @param SecretKeys::PROBLEM_*|null $problem
     * @param string|null                $keyId      id of the key for new values
     * @param int                        $sealed     encrypted with the current key
     * @param int                        $old        encrypted with an older key that is still there
     * @param list<StoredSecret>         $plain      could be encrypted
     * @param list<StoredSecret>         $unreadable nobody can decrypt them now
     * @param list<string>               $missing    ids of keys these values need
     */
    public function __construct(
        public readonly bool $allowed,
        public readonly bool $enabled,
        public readonly ?string $source,
        public readonly ?string $problem,
        public readonly ?string $keyId,
        public readonly int $sealed,
        public readonly int $old,
        public readonly array $plain,
        public readonly array $unreadable,
        public readonly array $missing,
    ) {
    }
}
