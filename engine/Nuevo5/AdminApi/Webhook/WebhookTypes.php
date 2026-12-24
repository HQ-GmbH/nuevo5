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

namespace Nuevo5\AdminApi\Webhook;

use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;

/**
 * Types of the messages: "<entity>.<created|updated|deleted>" for everything whose changes the shop reports, and
 * "webhook.test", which only the button "send test" makes.
 */
final class WebhookTypes
{
    public const TEST = 'webhook.test';

    private const ENTITIES = [
        'order' => ['de' => 'Bestellung', 'en' => 'Order'],
        'customer' => ['de' => 'Kunde', 'en' => 'Customer'],
        'article' => ['de' => 'Artikel', 'en' => 'Product'],
        'variant' => ['de' => 'Variante', 'en' => 'Variant'],
        'manufacturer' => ['de' => 'Hersteller', 'en' => 'Manufacturer'],
        'setting' => ['de' => 'Einstellung', 'en' => 'Setting'],
    ];

    private const ACTIONS = [
        'created' => ['de' => 'angelegt', 'en' => 'created'],
        'updated' => ['de' => 'geändert', 'en' => 'changed'],
        'deleted' => ['de' => 'gelöscht', 'en' => 'deleted'],
    ];

    public static function of(ChangedEntity $entity, ChangeType $type): string
    {
        return $entity->value . '.' . $type->value;
    }

    /**
     * Types a webhook can be subscribed to.
     *
     * @return non-empty-list<string>
     */
    public static function names(): array
    {
        $names = [];
        foreach (ChangedEntity::cases() as $entity) {
            foreach (ChangeType::cases() as $type) {
                $names[] = self::of($entity, $type);
            }
        }

        return $names;
    }

    /**
     * @param string $language "de" or "en"
     *
     * @return list<array{type: string, entity: string, label: string}>
     */
    public static function describe(string $language): array
    {
        return array_map(static function (string $name) use ($language): array {
            [$entity, $action] = explode('.', $name, 2);

            return [
                'type' => $name,
                'entity' => $entity,
                'label' => (self::ENTITIES[$entity][$language] ?? $entity) . ' ' . (self::ACTIONS[$action][$language] ?? $action),
            ];
        }, self::names());
    }
}
