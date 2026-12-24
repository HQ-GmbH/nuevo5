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

namespace Nuevo5\Components\HttpCache;

use Enlight_Controller_Request_Request as Request;

/**
 * A page or block with content for this one visitor.
 *
 * The page caches tell visitors apart only by shop, currency and customer group. Whoever adds other content that
 * depends on the visitor says so here, at the latest while the template is rendered; neither the built-in cache nor a
 * cache server in front of the shop stores the answer then (CacheControl::isForThisVisitorOnly).
 */
final class PersonalAnswer
{
    private const ATTRIBUTE = 'nuevo5_personal_answer';

    public static function mark(Request $request): void
    {
        $request->setAttribute(self::ATTRIBUTE, true);
    }

    public static function isMarked(Request $request): bool
    {
        return $request->getAttribute(self::ATTRIBUTE) === true;
    }
}
