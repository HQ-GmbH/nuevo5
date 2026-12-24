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

namespace Nuevo5\Tools\PluginApi;

use DateTimeImmutable;
use Nuevo5\AdminApi\Webhook\WebhookDeliveries;
use Nuevo5\AdminApi\Webhook\WebhookOutbox;
use Nuevo5\AdminApi\Webhook\WebhookTypes;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeOriginInfo;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Event\StatusChange;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use ReflectionMethod;

/**
 * Describes the messages of the webhooks, from two examples of each type: one with everything that can be in it, one
 * with as little as possible. The class that writes the messages makes them; it needs no database for that.
 */
final class WebhookSnapshot
{
    /**
     * @return array{headers: list<string>, types: list<string>, fields: array<string, array<string, string>>}
     */
    public static function describe(): array
    {
        $fields = [];
        foreach (ChangedEntity::cases() as $entity) {
            foreach (ChangeType::cases() as $type) {
                $status = $entity === ChangedEntity::Order && $type === ChangeType::Updated ? new StatusChange(1, 2, 3, 4) : null;
                $full = self::message(new EntityChange($entity, $type, [1], ['name'], new ChangeOriginInfo(ChangeOriginKind::Token, 'name', 1), new DateTimeImmutable('2026-01-01'), $status));
                $least = self::message(new EntityChange($entity, $type, [1], [], new ChangeOriginInfo(ChangeOriginKind::Shop), new DateTimeImmutable('2026-01-01')));
                $all = self::fields($full);
                $always = self::fields($least);
                $described = [];
                foreach ($all + $always as $name => $kind) {
                    $described[$name . (isset($always[$name], $all[$name]) ? '' : '?')] = $kind;
                }
                ksort($described);
                $fields[WebhookTypes::of($entity, $type)] = $described;
            }
        }
        ksort($fields);

        return [
            'headers' => [WebhookSignature::HEADER_ID, WebhookSignature::HEADER_TIME, WebhookSignature::HEADER_SIGNATURE],
            'types' => [...WebhookTypes::names(), WebhookTypes::TEST],
            'fields' => $fields,
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function message(EntityChange $change): array
    {
        $payload = (new ReflectionMethod(WebhookOutbox::class, 'payload'))->invoke(null, $change);

        return (array) json_decode(WebhookDeliveries::body('msg_1', WebhookTypes::of($change->entity, $change->type), \is_array($payload) ? $payload : []), true, 16, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<string, string> "data.ids" => "list<int>"
     */
    private static function fields(array $data, string $prefix = ''): array
    {
        $fields = [];
        foreach ($data as $name => $value) {
            if (\is_array($value) && !array_is_list($value)) {
                $fields += self::fields($value, $prefix . $name . '.');
            } else {
                $fields[$prefix . $name] = \is_array($value)
                    ? 'list<' . implode('|', array_unique(array_map(get_debug_type(...), $value))) . '>'
                    : get_debug_type($value);
            }
        }

        return $fields;
    }
}
