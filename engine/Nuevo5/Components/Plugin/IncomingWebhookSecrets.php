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

namespace Nuevo5\Components\Plugin;

use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;

/**
 * Secrets for incoming webhooks named after the prefix of a plugin, "prefix" and "prefix.something". They belong to its
 * data.
 */
final class IncomingWebhookSecrets
{
    public static function remove(Connection $connection, string $prefix): void
    {
        $connection->executeStatement(
            'DELETE FROM s_nuevo5_secret WHERE `name` = :name OR LEFT(`name`, CHAR_LENGTH(:name) + 1) = CONCAT(:name, \'.\')',
            ['name' => IncomingSecrets::USE . $prefix]
        );
    }
}
