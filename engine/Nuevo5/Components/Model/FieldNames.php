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

namespace Nuevo5\Components\Model;

use ReflectionClass;
use ReflectionMethod;
use Shopware\Components\Model\ModelEntity;

/**
 * Names of the fields of a model as its properties and setters spell them.
 *
 * ModelEntity::fromArray() finds the setter of a field in any spelling, because method names in PHP are not case
 * sensitive: "OwnFilter" and "ownfilter" call setOwnFilter() like "ownFilter". Whoever checks, replaces or removes a
 * field of a request before fromArray() has to bring the names into one spelling first.
 */
final class FieldNames
{
    /**
     * Fields without a setter stay as they are. If a field was sent in several spellings, the regular one applies,
     * otherwise the last one.
     *
     * @param ModelEntity|class-string<ModelEntity> $model
     * @param array<array-key, mixed>               $data
     *
     * @return array<array-key, mixed>
     */
    public static function canonical(ModelEntity|string $model, array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $name = \is_string($key) ? self::name($model, $key) : $key;
            if ($name !== $key && \array_key_exists($name, $data)) {
                continue;
            }
            $result[$name] = $value;
        }

        return $result;
    }

    /**
     * @param ModelEntity|class-string<ModelEntity> $model
     */
    private static function name(ModelEntity|string $model, string $key): string
    {
        if ($key === '' || property_exists($model, $key) || !method_exists($model, 'set' . $key)) {
            return $key;
        }

        // Some setters differ from their property: setTpl1Variable() for "tpl1variable"
        foreach ((new ReflectionClass($model))->getProperties() as $property) {
            if (strcasecmp($property->getName(), $key) === 0) {
                return $property->getName();
            }
        }

        return lcfirst(substr((new ReflectionMethod($model, 'set' . $key))->getName(), 3));
    }
}
