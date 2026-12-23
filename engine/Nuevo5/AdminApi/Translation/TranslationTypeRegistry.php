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

namespace Nuevo5\AdminApi\Translation;

use LogicException;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Internal\PluginEntries;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * All translation types: the tagged types and the types of the tagged providers, loaded on first use. Mistakes in types
 * of nuevo5 are exceptions, a plugin only loses its type.
 */
final class TranslationTypeRegistry
{
    private const NAME = '/^[a-z][a-z0-9-]{0,99}$/D';

    /**
     * Object types with an editor of their own; a registered type must not write to them
     */
    private const RESERVED = [
        'article', 'variant', 'variantmain', 'link', 'download', 'articleimage', 'configuratorgroup', 'configuratoroption',
        'emotionelement', 'config_snippets',
    ];

    /**
     * @var array<string, TranslationType>|null
     */
    private ?array $types = null;

    /**
     * @param iterable<TranslationType>         $tagged
     * @param iterable<TranslationTypeProvider> $providers
     */
    public function __construct(
        private readonly iterable $tagged,
        private readonly iterable $providers,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @return array<string, TranslationType> by name
     */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $types = [];
        $sources = [];
        $objectTypes = [];
        $add = static function (TranslationType $type, string $source) use (&$types, &$sources, &$objectTypes): void {
            $name = $type->name();
            if (preg_match(self::NAME, $name) !== 1) {
                throw new LogicException(sprintf('The name "%s" of the translation type %s must be lower case letters, digits and hyphens.', $name, $source));
            }
            if (isset($sources[$name])) {
                throw new LogicException(sprintf('The translation type "%s" is registered twice: %s and %s.', $name, $sources[$name], $source));
            }
            $owner = sprintf('The translation type "%s" (%s)', $name, $source);
            RegisteredRights::validate($owner, $type->readRights(), false);
            RegisteredRights::validate($owner, $type->saveRights(), false);

            // The database compares object types without case
            $objectType = mb_strtolower($type->storage()->objectType);
            if ($objectType === '' || \in_array($objectType, self::RESERVED, true) || str_ends_with($objectType, '_attributes')) {
                throw new LogicException(sprintf('%s must not use the object type "%s".', $owner, $objectType));
            }
            if (isset($objectTypes[$objectType])) {
                throw new LogicException(sprintf('%s uses the object type "%s" of the translation type "%s".', $owner, $objectType, $objectTypes[$objectType]));
            }
            $types[$name] = $type;
            $sources[$name] = $source;
            $objectTypes[$objectType] = $name;
        };
        PluginEntries::add(
            [...PluginEntries::of($this->tagged), ...PluginEntries::of($this->providers, static fn (TranslationTypeProvider $provider): iterable => $provider->types())],
            static fn (TranslationType $type, object $service) => $add($type, $type instanceof TableTranslationType ? $service::class : $type::class),
            $this->logger
        );
        ksort($types);

        return $this->types = $types;
    }

    public function get(string $name): ?TranslationType
    {
        return $this->all()[$name] ?? null;
    }
}
