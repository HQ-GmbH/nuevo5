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

namespace Nuevo5\AdminApi\Entity;

use LogicException;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Internal\PluginEntries;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * All entity types: the core types, the tagged types and the types of the tagged providers, loaded on first use.
 * Mistakes in types of nuevo5 are exceptions, a plugin only loses its type.
 */
final class EntityTypeRegistry
{
    private const NAME = '/^[a-z][a-z0-9-]{0,99}$/D';

    /**
     * @var array<string, EntityType>|null
     */
    private ?array $types = null;

    /**
     * @var array<string, class-string> class that brings the type: the type itself or its provider
     */
    private array $sources = [];

    /**
     * @param iterable<EntityType>         $tagged
     * @param iterable<EntityTypeProvider> $providers
     */
    public function __construct(
        private readonly iterable $tagged,
        private readonly iterable $providers,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @return array<string, EntityType> by name
     */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $types = [];
        $sources = [];
        $add = static function (EntityType $type, string $source) use (&$types, &$sources): void {
            $name = $type->name();
            if (preg_match(self::NAME, $name) !== 1) {
                throw new LogicException(sprintf('The name "%s" of the entity type %s must be lower case letters, digits and hyphens.', $name, $source));
            }
            if (isset($sources[$name])) {
                throw new LogicException(sprintf('The entity type "%s" is registered twice: %s and %s.', $name, $sources[$name], $source));
            }
            RegisteredRights::validate(sprintf('The entity type "%s" (%s)', $name, $source), $type->rights(), true);
            if (!\in_array('id', $type->keys(), true)) {
                throw new LogicException(sprintf('The entity type "%s" (%s) must have the key "id".', $name, $source));
            }
            $types[$name] = $type;
            $sources[$name] = $source;
        };
        PluginEntries::add(
            [...PluginEntries::of($this->tagged), ...PluginEntries::of($this->providers, static fn (EntityTypeProvider $provider): iterable => $provider->types())],
            static fn (EntityType $type, object $service) => $add($type, $type instanceof TableEntityType ? $service::class : $type::class),
            $this->logger
        );
        ksort($types);

        $this->sources = $sources;

        return $this->types = $types;
    }

    public function get(string $name): ?EntityType
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * Name of the plugin a type comes from (first part of the class name of the type or its provider), null for types
     * of nuevo5.
     */
    public function plugin(string $name): ?string
    {
        $this->all();
        $source = $this->sources[$name] ?? null;

        return $source !== null ? ServiceClasses::pluginOf($source) : null;
    }

    /**
     * Type of the records of a Doctrine model, null if none is registered.
     */
    public function forModel(string $model): ?EntityType
    {
        $model = strtolower(ltrim($model, '\\'));
        foreach ($this->all() as $type) {
            if ($type instanceof ModelEntityType && strtolower($type->model() ?? '') === $model) {
                return $type;
            }
        }

        return null;
    }
}
