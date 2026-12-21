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

namespace Shopware\Tests\OpenApi;

use LogicException;
use stdClass;

/**
 * Checks decoded JSON against the parts of JSON Schema 2020-12 that the OpenAPI descriptions of the Admin API use.
 * Any other keyword is an exception, so that no rule of a schema is skipped unnoticed: add it here when it is needed.
 *
 * Stricter than JSON Schema in one point: a property that is not described is an error, unless the schema allows
 * further properties explicitly (additionalProperties). Otherwise a renamed optional field would never be noticed.
 */
final class SchemaChecker
{
    /**
     * Keywords without a rule for the value
     */
    private const ANNOTATIONS = ['description', 'title', 'example', 'examples', 'default', 'readOnly', 'writeOnly', 'deprecated', '$comment'];

    private const RULES = [
        '$ref', 'type', 'enum', 'const', 'allOf', 'anyOf', 'oneOf',
        'properties', 'required', 'additionalProperties', 'minProperties', 'maxProperties',
        'items', 'minItems', 'maxItems', 'uniqueItems',
        'minLength', 'maxLength', 'pattern', 'format',
        'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum',
    ];

    /**
     * @param array<mixed> $document       OpenAPI description the references point into
     * @param bool         $openProperties accept properties that are not described
     */
    public function __construct(
        private readonly array $document,
        private readonly bool $openProperties = false,
    ) {
    }

    /**
     * @param mixed        $value  decoded with json_decode($json, false): objects as stdClass, so that {} and [] differ
     * @param array<mixed> $schema
     *
     * @return list<string> one message per violation with the place in the value, empty if the value is valid
     */
    public function check(mixed $value, array $schema, string $place = '$'): array
    {
        return $this->violations($value, $schema, $place, !$this->openProperties);
    }

    /**
     * Follows "$ref" to the described part, also through several references.
     *
     * @param array<mixed> $part
     *
     * @return array<mixed>
     */
    public function resolve(array $part): array
    {
        for ($depth = 0; isset($part['$ref']); ++$depth) {
            if ($depth > 20) {
                throw new LogicException('Circular reference: ' . $part['$ref']);
            }
            $part = $this->target((string) $part['$ref']);
        }

        return $part;
    }

    /**
     * @param array<mixed> $schema
     * @param bool         $closed report properties that are not described; false for the branches of allOf, anyOf and
     *                             oneOf, as each of them knows only some of the properties
     *
     * @return list<string>
     */
    private function violations(mixed $value, array $schema, string $place, bool $closed): array
    {
        $unknown = array_diff(array_map('strval', array_keys($schema)), self::ANNOTATIONS, self::RULES);
        if ($unknown !== []) {
            throw new LogicException(sprintf('%s: SchemaChecker does not know the keyword "%s"', $place, implode('", "', $unknown)));
        }
        foreach (self::RULES as $rule) {
            // "type: null" in YAML is no type (that is "type: 'null'"); isset() below would skip the rule
            if ($rule !== 'const' && \array_key_exists($rule, $schema) && $schema[$rule] === null) {
                throw new LogicException(sprintf('%s: the keyword "%s" has no value', $place, $rule));
            }
        }

        $errors = [];
        if (isset($schema['$ref'])) {
            $errors = $this->violations($value, $this->target((string) $schema['$ref']), $place, false);
        }
        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            if (!$this->hasType($value, $types)) {
                // The other rules would only repeat the same mistake
                return [...$errors, sprintf('%s: %s instead of %s', $place, self::typeOf($value), implode('|', $types))];
            }
        }
        if (isset($schema['enum']) && !self::contains((array) $schema['enum'], $value)) {
            $errors[] = sprintf('%s: %s is not one of %s', $place, self::json($value), self::json($schema['enum']));
        }
        if (\array_key_exists('const', $schema) && !self::contains([$schema['const']], $value)) {
            $errors[] = sprintf('%s: %s is not %s', $place, self::json($value), self::json($schema['const']));
        }

        foreach ($schema['allOf'] ?? [] as $branch) {
            $errors = [...$errors, ...$this->violations($value, $branch, $place, false)];
        }
        foreach (['anyOf', 'oneOf'] as $keyword) {
            if (isset($schema[$keyword])) {
                $errors = [...$errors, ...$this->alternatives($value, $schema[$keyword], $place, $keyword === 'oneOf')];
            }
        }

        return [...$errors, ...match (true) {
            $value instanceof stdClass => $this->objectViolations(get_object_vars($value), $schema, $place, $closed),
            \is_array($value) => $this->listViolations(array_values($value), $schema, $place),
            \is_string($value) => $this->stringViolations($value, $schema, $place),
            \is_int($value), \is_float($value) => $this->numberViolations($value, $schema, $place),
            default => [],
        }];
    }

    /**
     * @param array<array<mixed>> $branches
     *
     * @return list<string>
     */
    private function alternatives(mixed $value, array $branches, string $place, bool $exactlyOne): array
    {
        $matching = 0;
        $closest = null;
        foreach ($branches as $branch) {
            $errors = $this->violations($value, $branch, $place, false);
            if ($errors === []) {
                ++$matching;
            } elseif ($closest === null || $this->fitsBetter($value, $branch, $errors, $closest)) {
                $closest = $errors;
            }
        }
        if ($matching === 0) {
            return $closest ?? [$place . ': no alternative described'];
        }
        if ($exactlyOne && $matching > 1) {
            return [sprintf('%s: matches %d alternatives of oneOf', $place, $matching)];
        }

        return [];
    }

    /**
     * The message names the branch of the right type, e.g. for "object or null" the missing field of the object.
     *
     * @param array<mixed> $branch
     * @param list<string> $errors
     * @param list<string> $closest
     */
    private function fitsBetter(mixed $value, array $branch, array $errors, array $closest): bool
    {
        $types = (array) ($this->resolve($branch)['type'] ?? []);

        return $types !== [] && $this->hasType($value, $types) && \count($errors) <= \count($closest);
    }

    /**
     * @param array<mixed> $properties
     * @param array<mixed> $schema
     *
     * @return list<string>
     */
    private function objectViolations(array $properties, array $schema, string $place, bool $closed): array
    {
        $errors = [];
        foreach ($schema['required'] ?? [] as $name) {
            if (!\array_key_exists($name, $properties)) {
                $errors[] = sprintf('%s: "%s" is missing', $place, $name);
            }
        }
        $described = $schema['properties'] ?? [];
        $additional = $schema['additionalProperties'] ?? null;
        foreach ($properties as $name => $value) {
            $at = $place . '.' . $name;
            if (\array_key_exists($name, $described)) {
                $errors = [...$errors, ...$this->violations($value, $described[$name], $at, !$this->openProperties)];
            } elseif (\is_array($additional)) {
                $errors = [...$errors, ...$this->violations($value, $additional, $at, !$this->openProperties)];
            } elseif ($additional === false) {
                $errors[] = $at . ': property is not allowed';
            }
        }
        if ($closed && $additional === null) {
            $known = $this->describedProperties($schema);
            foreach ($known === null ? [] : array_diff_key($properties, $known) as $name => $value) {
                $errors[] = sprintf('%s.%s: property is not described', $place, $name);
            }
        }
        $count = \count($properties);

        return [...$errors, ...self::limits($count, $schema['minProperties'] ?? null, $schema['maxProperties'] ?? null, $place, 'properties')];
    }

    /**
     * Properties a schema describes, together with its references and alternatives.
     *
     * @param array<mixed> $schema
     *
     * @return array<mixed>|null null if any property is allowed
     */
    private function describedProperties(array $schema): ?array
    {
        if (($schema['additionalProperties'] ?? false) !== false) {
            return null;
        }
        $branches = [...$schema['allOf'] ?? [], ...$schema['anyOf'] ?? [], ...$schema['oneOf'] ?? []];
        if (isset($schema['$ref'])) {
            $branches[] = $this->target((string) $schema['$ref']);
        }
        $known = $schema['properties'] ?? null;
        foreach ($branches as $branch) {
            if (!\in_array('object', (array) ($this->resolve($branch)['type'] ?? 'object'), true)) {
                continue;
            }
            $more = $this->describedProperties($branch);
            if ($more === null) {
                return null;
            }
            $known = ($known ?? []) + $more;
        }

        // Without any described property the schema only says "an object"
        return $known;
    }

    /**
     * @param list<mixed>  $items
     * @param array<mixed> $schema
     *
     * @return list<string>
     */
    private function listViolations(array $items, array $schema, string $place): array
    {
        $errors = self::limits(\count($items), $schema['minItems'] ?? null, $schema['maxItems'] ?? null, $place, 'items');
        if (isset($schema['items'])) {
            foreach ($items as $index => $item) {
                $errors = [...$errors, ...$this->violations($item, $schema['items'], $place . '[' . $index . ']', !$this->openProperties)];
            }
        }
        if (($schema['uniqueItems'] ?? false) === true) {
            $encoded = array_map(self::encode(...), $items);
            if (\count(array_unique($encoded)) !== \count($encoded)) {
                $errors[] = $place . ': items are not unique';
            }
        }

        return $errors;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<string>
     */
    private function stringViolations(string $value, array $schema, string $place): array
    {
        $errors = self::limits(mb_strlen($value, 'UTF-8'), $schema['minLength'] ?? null, $schema['maxLength'] ?? null, $place, 'characters');
        if (isset($schema['pattern'])) {
            $match = preg_match('~' . str_replace('~', '\~', (string) $schema['pattern']) . '~uD', $value);
            if ($match === false) {
                throw new LogicException(sprintf('%s: invalid pattern "%s"', $place, $schema['pattern']));
            }
            if ($match === 0) {
                $errors[] = sprintf('%s: %s does not match the pattern %s', $place, self::json($value), $schema['pattern']);
            }
        }
        if (isset($schema['format']) && !self::hasFormat($value, (string) $schema['format'], $place)) {
            $errors[] = sprintf('%s: %s is not a valid %s', $place, self::json($value), $schema['format']);
        }

        return $errors;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<string>
     */
    private function numberViolations(int|float $value, array $schema, string $place): array
    {
        $errors = self::limits($value, $schema['minimum'] ?? null, $schema['maximum'] ?? null, $place, '');
        if (isset($schema['exclusiveMinimum']) && $value <= $schema['exclusiveMinimum']) {
            $errors[] = sprintf('%s: %s is not greater than %s', $place, $value, $schema['exclusiveMinimum']);
        }
        if (isset($schema['exclusiveMaximum']) && $value >= $schema['exclusiveMaximum']) {
            $errors[] = sprintf('%s: %s is not less than %s', $place, $value, $schema['exclusiveMaximum']);
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function limits(int|float $value, int|float|null $minimum, int|float|null $maximum, string $place, string $unit): array
    {
        $errors = [];
        if ($minimum !== null && $value < $minimum) {
            $errors[] = rtrim(sprintf('%s: %s is less than the minimum %s %s', $place, $value, $minimum, $unit));
        }
        if ($maximum !== null && $value > $maximum) {
            $errors[] = rtrim(sprintf('%s: %s is more than the maximum %s %s', $place, $value, $maximum, $unit));
        }

        return $errors;
    }

    private static function hasFormat(string $value, string $format, string $place): bool
    {
        switch ($format) {
            case 'date':
                return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $date) === 1 && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
            case 'date-time':
                // RFC 3339, i.e. with "T" and time zone
                return preg_match('/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d:([0-5]\d|60)(\.\d+)?(Z|[+-]\d{2}:\d{2})$/D', $value, $date) === 1
                    && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
            case 'uri':
                return preg_match('/^[a-z][a-z0-9+.-]*:\S+$/Di', $value) === 1;
            case 'binary':
            case 'password':
                return true;
        }

        throw new LogicException(sprintf('%s: SchemaChecker does not know the format "%s"', $place, $format));
    }

    /**
     * @param array<mixed> $types
     */
    private function hasType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $matches = match ($type) {
                'null' => $value === null,
                'boolean' => \is_bool($value),
                'string' => \is_string($value),
                // 1.0 is an integer in JSON Schema
                'integer' => \is_int($value) || (\is_float($value) && floor($value) === $value),
                'number' => \is_int($value) || \is_float($value),
                'array' => \is_array($value),
                'object' => $value instanceof stdClass,
                default => throw new LogicException(sprintf('SchemaChecker does not know the type %s', self::json($type))),
            };
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private static function typeOf(mixed $value): string
    {
        return match (true) {
            $value instanceof stdClass => 'object',
            \is_float($value) => 'number',
            \is_int($value) => 'integer',
            \is_bool($value) => 'boolean',
            $value === null => 'null',
            default => \gettype($value),
        };
    }

    /**
     * @param array<mixed> $allowed
     */
    private static function contains(array $allowed, mixed $value): bool
    {
        foreach ($allowed as $candidate) {
            $numbers = (\is_int($candidate) || \is_float($candidate)) && (\is_int($value) || \is_float($value));
            if ($numbers ? (float) $candidate === (float) $value : self::encode($candidate) === self::encode($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Complete, to compare values
     */
    private static function encode(mixed $value): string
    {
        return json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    }

    /**
     * Shortened, only for messages
     */
    private static function json(mixed $value): string
    {
        $json = self::encode($value);

        return mb_strlen($json, 'UTF-8') > 200 ? mb_substr($json, 0, 200, 'UTF-8') . '…' : $json;
    }

    /**
     * @return array<mixed>
     */
    private function target(string $reference): array
    {
        $part = str_starts_with($reference, '#/') ? $this->document : null;
        foreach (explode('/', substr($reference, 2)) as $key) {
            $part = \is_array($part) ? $part[$key] ?? null : null;
        }
        if (!\is_array($part)) {
            throw new LogicException(sprintf('Reference "%s" leads nowhere', $reference));
        }

        return $part;
    }
}
