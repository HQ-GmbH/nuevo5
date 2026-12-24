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

use IteratorAggregate;
use LogicException;
use Nuevo5\PluginSdk\Emotion\ElementLimits;
use Nuevo5\PluginSdk\Emotion\EmotionElementDefinition;
use Nuevo5\PluginSdk\Internal\PluginEntries;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Throwable;
use Traversable;

/**
 * Definitions of plugins for their elements of a shopping world. A mistake in one is logged, and the element is described
 * and checked as if it had none.
 *
 * @implements IteratorAggregate<int, EmotionElementDefinition>
 */
final class ElementDefinitions implements IteratorAggregate
{
    private const X_TYPE = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,254}$/D';

    private const CODE = '/^[a-z][a-z0-9_]{0,39}$/D';

    /**
     * @var array<string, array{definition: EmotionElementDefinition, limits: ElementLimits}>|null by plugin and x_type
     */
    private ?array $definitions = null;

    /**
     * @param iterable<EmotionElementDefinition> $services
     */
    public function __construct(
        private readonly iterable $services,
        private readonly ElementFields $fields,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return Traversable<int, EmotionElementDefinition>
     */
    public function getIterator(): Traversable
    {
        foreach ($this->all() as ['definition' => $definition]) {
            yield $definition;
        }
    }

    /**
     * The element with the limits and fields its plugin wants.
     *
     * @param array<string, mixed> $component as EmotionFieldMapper::describe() returns it
     *
     * @return array<string, mixed>
     */
    public function describe(array $component): array
    {
        $entry = $this->of($component);
        if ($entry === null) {
            return $component;
        }
        ['definition' => $definition, 'limits' => $limits] = $entry;
        $component['limits'] = ['minCols' => $limits->minCols, 'minRows' => $limits->minRows, 'maxCols' => $limits->maxCols, 'maxRows' => $limits->maxRows, 'known' => true];
        /** @var list<array<string, mixed>> $fields */
        $fields = $component['fields'];
        try {
            $component['fields'] = $this->fields->change($fields, $definition->fields($fields));
        } catch (Throwable $exception) {
            $this->report($definition, 'its changes of the fields are left out', $exception);
        }

        return $component;
    }

    /**
     * Error codes by field name.
     *
     * @param array<string, mixed> $component
     * @param array<string, mixed> $values    raw values of all its fields
     *
     * @return array<string, string>
     */
    public function errors(array $component, array $values): array
    {
        $definition = $this->of($component)['definition'] ?? null;
        if ($definition === null) {
            return [];
        }
        try {
            $errors = $definition->validate($values);
            foreach ($errors as $name => $code) {
                if (!\array_key_exists($name, $values) || !\is_string($code) || preg_match(self::CODE, $code) !== 1) {
                    throw new LogicException(sprintf('validate() must return codes by field name, "%s" is not valid.', $name));
                }
            }

            return $errors;
        } catch (Throwable $exception) {
            $this->report($definition, 'its values are not checked', $exception);

            return [];
        }
    }

    /**
     * @param array<string, mixed> $component
     *
     * @return array{definition: EmotionElementDefinition, limits: ElementLimits}|null
     */
    private function of(array $component): ?array
    {
        $plugin = ($component['plugin']['active'] ?? false) === true ? $component['plugin']['name'] : '';

        return $plugin === '' ? null : $this->all()[self::key($plugin, (string) $component['xType'])] ?? null;
    }

    /**
     * @return array<string, array{definition: EmotionElementDefinition, limits: ElementLimits}>
     */
    private function all(): array
    {
        if ($this->definitions === null) {
            $definitions = [];
            PluginEntries::add(
                PluginEntries::of($this->services),
                static function (EmotionElementDefinition $definition) use (&$definitions): void {
                    $xType = $definition->xType();
                    if (preg_match(self::X_TYPE, $xType) !== 1) {
                        throw new LogicException(sprintf('The xType "%s" has characters that are not allowed.', $xType));
                    }
                    if (EmotionFieldMapper::isCore($xType)) {
                        throw new LogicException(sprintf('The element "%s" belongs to the core.', $xType));
                    }
                    $key = self::key((string) ServiceClasses::pluginOf($definition::class), $xType);
                    if (isset($definitions[$key])) {
                        throw new LogicException(sprintf('The element "%s" is already described by %s.', $xType, $definitions[$key]['definition']::class));
                    }
                    $definitions[$key] = ['definition' => $definition, 'limits' => $definition->limits()];
                },
                $this->logger
            );
            $this->definitions = $definitions;
        }

        return $this->definitions;
    }

    private static function key(string $plugin, string $xType): string
    {
        return $plugin . ' ' . $xType;
    }

    private function report(EmotionElementDefinition $definition, string $effect, Throwable $exception): void
    {
        $plugin = ServiceClasses::pluginOf($definition::class);
        $this->logger->error(sprintf('Plugin %s: %s has a mistake, %s. %s', $plugin, $definition::class, $effect, $exception->getMessage()), ['plugin' => $plugin, 'exception' => $exception]);
    }
}
