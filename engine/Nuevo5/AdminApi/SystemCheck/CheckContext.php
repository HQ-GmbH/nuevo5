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

namespace Nuevo5\AdminApi\SystemCheck;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Request;

/**
 * What a check may use of its surroundings.
 */
final class CheckContext
{
    public readonly DateTimeImmutable $now;

    /**
     * @param Request|null $request  null on the console
     * @param string       $language "de" or "en", for the names of plugins
     */
    public function __construct(public readonly ?Request $request = null, ?DateTimeImmutable $now = null, public readonly string $language = 'de')
    {
        $this->now = $now ?? new DateTimeImmutable();
    }
}
