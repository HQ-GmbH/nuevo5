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

namespace Nuevo5\AdminApi\Emotion;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Shopware\Models\Emotion\Emotion;

/**
 * Choices and presets for the settings of a shopping world.
 */
final class EmotionFormOptions
{
    /**
     * Grid modes of the shop. Others, e.g. "masonry" of old shopping worlds, stay readable but cannot be chosen.
     */
    public const MODES = ['fluid', 'resize', 'rows'];

    public const LISTING_VISIBILITIES = [
        Emotion::LISTING_VISIBILITY_ONLY_START,
        Emotion::LISTING_VISIBILITY_ONLY_START_AND_LISTING,
        Emotion::LISTING_VISIBILITY_ONLY_LISTING,
    ];

    /**
     * Settings of a new shopping world that are not sent
     */
    public const DEFAULTS = [
        'active' => false,
        'position' => 1,
        'landingPage' => false,
        'showListing' => false,
        'listingVisibility' => Emotion::LISTING_VISIBILITY_ONLY_START,
        'devices' => [0, 1, 2, 3, 4],
        'mode' => 'fluid',
        'templateId' => EmotionTemplates::DEFAULT_ID,
        'fullscreen' => false,
        'cols' => 4,
        'rows' => 20,
        'cellSpacing' => 10,
        'cellHeight' => 185,
        'articleHeight' => 2,
    ];

    public function __construct(private readonly Connection $connection, private readonly AttributeForm $attributeForm)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(mixed $locale): array
    {
        $devices = [];
        foreach (EmotionFormat::DEVICES as $alias => $device) {
            $devices[] = ['id' => $device['id'], 'alias' => $alias, 'minWidth' => $device['minWidth']];
        }

        return [
            'modes' => self::MODES,
            'listingVisibilities' => self::LISTING_VISIBILITIES,
            'devices' => $devices,
            'templates' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
                $this->connection->fetchAllAssociative('SELECT id, name FROM s_emotion_templates ORDER BY id')
            ),
            // For the categories in "autofill"; the order chosen by hand belongs to one category (as in AutofillReferences)
            'sortings' => array_map(
                static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'name' => (string) $row['label'],
                    'active' => (bool) $row['active'],
                    'random' => str_contains((string) $row['sortings'], 'RandomSorting'),
                ],
                $this->connection->fetchAllAssociative("SELECT id, label, active, sortings FROM s_search_custom_sorting WHERE sortings NOT LIKE '%ManualSorting%' ORDER BY position, id")
            ),
            'defaults' => self::DEFAULTS,
            'attributes' => $this->attributeForm->describe(EmotionReader::ATTRIBUTE_TABLE, $locale),
        ];
    }
}
