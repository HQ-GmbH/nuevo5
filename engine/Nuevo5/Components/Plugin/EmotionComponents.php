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

/**
 * Elements a plugin has added to the library of the shopping worlds. They belong to its data: an uninstallation that keeps
 * the data keeps them and what the shopping worlds contain of them, the entry of the plugin takes them along.
 */
final class EmotionComponents
{
    public static function remove(Connection $connection, int $pluginId): void
    {
        $connection->executeStatement(
            'DELETE s_emotion_element_value, s_emotion_element
             FROM s_emotion_element_value
             RIGHT JOIN s_emotion_element ON s_emotion_element.id = s_emotion_element_value.elementID
             INNER JOIN s_library_component ON s_library_component.id = s_emotion_element.componentID AND s_library_component.pluginID = :pluginId',
            ['pluginId' => $pluginId]
        );
        $connection->executeStatement(
            'DELETE s_library_component_field, s_library_component
             FROM s_library_component
             LEFT JOIN s_library_component_field ON s_library_component_field.componentID = s_library_component.id
             WHERE s_library_component.pluginID = :pluginId',
            ['pluginId' => $pluginId]
        );
    }
}
