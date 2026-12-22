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

namespace Nuevo5\AdminApi\Usage;

use Doctrine\DBAL\Connection;

/**
 * Where users and roles of the backend are used.
 */
final class BackendUserUsages
{
    public static function user(Connection $connection): UsageProvider
    {
        return new TableUsageProvider($connection, 'user', 's_core_auth', [
            new UsageRule('blog-article', Usage::EFFECT_RESETS, 'JOIN s_blog u ON u.author_id = r.id'),
        ]);
    }

    /**
     * Expired and revoked access tokens do not count, they cannot be used any more.
     */
    public static function role(Connection $connection): UsageProvider
    {
        return new TableUsageProvider($connection, 'role', 's_core_auth_roles', [
            new UsageRule('user', Usage::EFFECT_BLOCKS, 'JOIN s_core_auth u ON u.roleID = r.id', suggestion: Usage::SUGGEST_REASSIGN),
            new UsageRule('access-token', Usage::EFFECT_BLOCKS, 'JOIN s_nuevo5_admin_api_token u ON u.role_id = r.id AND u.revoked_at IS NULL AND (u.expires_at IS NULL OR u.expires_at > NOW())'),
            new UsageRule('role', Usage::EFFECT_BLOCKS, 'JOIN s_core_auth_roles u ON u.parentID = r.id'),
        ]);
    }
}
