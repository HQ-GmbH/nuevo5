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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;

/**
 * Rows of shopping worlds as old versions and the Ext JS module leave them.
 */
trait EmotionRowsTrait
{
    private Connection $connection;

    /**
     * @param array<string, int|string|null> $values
     */
    private function emotion(array $values): int
    {
        $this->connection->insert('s_emotion', [
            'name' => 'N5', 'active' => 1, 'cols' => 4, 'cell_spacing' => 10, 'cell_height' => 185, 'article_height' => 2, '`rows`' => 20, 'show_listing' => 0, 'is_landingpage' => 0,
            'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '', 'create_date' => '2026-12-01 09:00:00', 'modified' => '2026-12-01 09:00:00', 'template_id' => 1, 'mode' => 'fluid',
        ]);

        $id = (int) $this->connection->lastInsertId();
        foreach ($values as $column => $value) {
            $this->connection->executeStatement('UPDATE s_emotion SET `' . $column . '` = ? WHERE id = ?', [$value, $id]);
        }

        return $id;
    }

    /**
     * @param array{int, int, int, int}  $place
     * @param array<string, string|null> $values by field name
     * @param array<string, int>         $views  visibility by name of the view
     */
    private function element(int $emotionId, string $xType, array $place, array $values, array $views = []): int
    {
        $componentId = (int) $this->connection->fetchOne('SELECT id FROM s_library_component WHERE x_type = ?', [$xType]);
        $position = array_combine(['start_row', 'start_col', 'end_row', 'end_col'], $place);
        $this->connection->insert('s_emotion_element', ['emotionID' => $emotionId, 'componentID' => $componentId] + $position);
        $id = (int) $this->connection->lastInsertId();
        foreach ($views as $alias => $visible) {
            $this->connection->insert('s_emotion_element_viewports', ['elementID' => $id, 'emotionID' => $emotionId, 'alias' => $alias, 'visible' => $visible] + $position);
        }
        foreach ($values as $name => $value) {
            $this->connection->insert('s_emotion_element_value', [
                'emotionID' => $emotionId,
                'elementID' => $id,
                'componentID' => $componentId,
                'fieldID' => (int) $this->connection->fetchOne('SELECT id FROM s_library_component_field WHERE componentID = ? AND name = ?', [$componentId, $name]),
                'value' => $value,
            ]);
        }

        return $id;
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string> ids of the renewed pages in the HTTP cache
     */
    private function renewedBy(callable $change): array
    {
        $renewed = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$renewed): void {
            $renewed[] = (string) $args->get('cacheId');
        };
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        $events->registerListener($handler);
        try {
            $change();
        } finally {
            $events->removeListener($handler);
        }

        return $renewed;
    }
}
