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

namespace Nuevo5\AdminApi\Controller;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * The signed-in user.
 */
final class MeController
{
    public function __construct(private readonly UserPresenter $presenter)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/me', methods: ['GET'], name: 'me', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function me(Request $request, AdminApiContext $context): array
    {
        return $this->presenter->present($context);
    }
}
