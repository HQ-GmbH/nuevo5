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

namespace Nuevo5\Components\Log;

use Closure;
use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Nuevo5\Components\BridgeDeprecation;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;
use UnexpectedValueException;

/**
 * Bridge for plugins: processors written for Monolog 1/2 take the record as array and return it as array. Since
 * Monolog 3 a processor receives a {@see LogRecord} object; a callable with the parameter type "array" would end with
 * a TypeError. This wrapper converts the record to the array of Monolog 2 (level as integer, level_name, datetime,
 * message, context, extra, channel), calls the processor and applies its changes to message, context, extra and
 * level (other changes, e.g. of datetime or channel, are ignored). Wrapping a processor (when it is added to a logger)
 * reports a deprecation (identifier "monolog-array-processor").
 *
 * Only callables whose first parameter is declared as array are wrapped; untyped callables and
 * {@see ProcessorInterface} implementations are passed on unchanged.
 */
final class LegacyArrayProcessor implements ProcessorInterface
{
    public const BRIDGE = 'monolog-array-processor';

    /**
     * @var callable(array<string, mixed>): array<string, mixed>
     */
    private $processor;

    private string $name;

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $processor
     */
    private function __construct(callable $processor, string $name)
    {
        $this->processor = $processor;
        $this->name = $name;
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $result = ($this->processor)($record->toArray());
        if (!\is_array($result)) {
            throw new UnexpectedValueException(sprintf('The log processor %s must return the record as array.', $this->name));
        }

        $changes = [];
        if (isset($result['message']) && \is_string($result['message']) && $result['message'] !== $record->message) {
            $changes['message'] = $result['message'];
        }
        if (isset($result['context']) && \is_array($result['context']) && $result['context'] !== $record->context) {
            $changes['context'] = $result['context'];
        }
        if (isset($result['extra']) && \is_array($result['extra']) && $result['extra'] !== $record->extra) {
            $changes['extra'] = $result['extra'];
        }
        if (isset($result['level']) && \is_int($result['level']) && $result['level'] !== $record->level->value) {
            try {
                $changes['level'] = Level::from($result['level']);
            } catch (Throwable) {
                // unknown level: keep the level of the record
            }
        }

        return $changes === [] ? $record : $record->with(...$changes);
    }

    public static function wrapIfNeeded(ProcessorInterface|callable $processor): ProcessorInterface|callable
    {
        if ($processor instanceof ProcessorInterface || $processor instanceof self) {
            return $processor;
        }

        $name = self::describe($processor);
        if ($name === null) {
            return $processor;
        }

        BridgeDeprecation::trigger(
            self::BRIDGE,
            'The log processor %s takes the record as array (Monolog 1/2). Since Monolog 3 a processor receives a Monolog\LogRecord; nuevo5 converts the record. Declare the parameter as Monolog\LogRecord and change $record->extra.',
            $name
        );

        return new self($processor, $name);
    }

    /**
     * Name of the callable for the message, or null if its first parameter is not declared as array.
     */
    private static function describe(callable $processor): ?string
    {
        try {
            if (\is_array($processor)) {
                $reflection = new ReflectionMethod($processor[0], (string) $processor[1]);
                $name = (\is_object($processor[0]) ? $processor[0]::class : (string) $processor[0]) . '::' . $reflection->getName();
            } elseif (\is_string($processor) && str_contains($processor, '::')) {
                $reflection = new ReflectionMethod($processor);
                $name = $processor;
            } elseif (\is_object($processor) && !$processor instanceof Closure) {
                $reflection = new ReflectionMethod($processor, '__invoke');
                $name = $processor::class . '::__invoke';
            } else {
                $reflection = new ReflectionFunction(Closure::fromCallable($processor));
                $name = $reflection->getName() === '{closure}' || str_starts_with($reflection->getName(), '{closure')
                    ? 'closure in ' . $reflection->getFileName() . ':' . $reflection->getStartLine()
                    : $reflection->getName();
            }
        } catch (Throwable) {
            return null;
        }

        $parameters = $reflection->getParameters();
        if ($parameters === []) {
            return null;
        }

        $type = $parameters[0]->getType();
        if (!$type instanceof ReflectionNamedType || $type->getName() !== 'array') {
            return null;
        }

        return $name;
    }
}
