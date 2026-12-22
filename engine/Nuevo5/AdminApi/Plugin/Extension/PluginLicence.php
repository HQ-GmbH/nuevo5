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

namespace Nuevo5\AdminApi\Plugin\Extension;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Licence state of a plugin as a provider reports it. For display only: it never locks a plugin.
 */
final class PluginLicence
{
    public const VALID = 'valid';
    public const EXPIRING = 'expiring';
    public const EXPIRED = 'expired';
    public const MISSING = 'missing';

    public const STATES = [self::VALID, self::EXPIRING, self::EXPIRED, self::MISSING];

    /**
     * @param string      $state one of STATES
     * @param string|null $note  short plain text for the user
     */
    public function __construct(
        public readonly string $state,
        public readonly ?DateTimeImmutable $validUntil = null,
        public readonly ?string $note = null,
    ) {
        if (!\in_array($state, self::STATES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown licence state "%s".', $state));
        }
    }
}
