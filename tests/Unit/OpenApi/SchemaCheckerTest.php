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

namespace Shopware\Tests\Unit\OpenApi;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\OpenApi\OpenApiDescription;
use Shopware\Tests\OpenApi\SchemaChecker;
use Symfony\Component\Yaml\Yaml;

class SchemaCheckerTest extends TestCase
{
    /**
     * @param list<string> $violations
     */
    #[DataProvider('values')]
    public function testCheck(string $schema, string $json, array $violations): void
    {
        static::assertSame($violations, $this->check($schema, $json));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: list<string>}> schema as YAML, value as JSON, violations
     */
    public static function values(): iterable
    {
        yield 'type' => ['{type: string}', '1', ['$: integer instead of string']];
        yield 'several types' => ["{type: [string, 'null']}", 'null', []];
        yield 'none of several types' => ["{type: [string, 'null']}", 'true', ['$: boolean instead of string|null']];
        yield 'integer as number' => ['{type: number}', '3', []];
        yield 'number without fraction is an integer' => ['{type: integer}', '3.0', []];
        yield 'fraction is no integer' => ['{type: integer}', '3.5', ['$: number instead of integer']];
        yield 'number as string' => ['{type: number}', '"3"', ['$: string instead of number']];
        yield 'empty list is no object' => ['{type: object}', '[]', ['$: array instead of object']];
        yield 'empty object is no list' => ['{type: array}', '{}', ['$: object instead of array']];
        yield 'empty schema allows everything' => ['{description: anything}', '{"a": [1]}', []];

        $object = '{type: object, required: [id], properties: {id: {type: integer}, name: {type: string}}}';
        yield 'object' => [$object, '{"id": 1, "name": "x"}', []];
        yield 'missing property' => [$object, '{"name": "x"}', ['$: "id" is missing']];
        yield 'required property with null' => [$object, '{"id": null}', ['$.id: null instead of integer']];
        yield 'property not described' => [$object, '{"id": 1, "nmae": "x"}', ['$.nmae: property is not described']];
        yield 'object without described properties' => ['{type: object}', '{"a": 1}', []];
        yield 'further properties allowed' => ['{type: object, properties: {id: {type: integer}}, additionalProperties: true}', '{"a": 1}', []];
        yield 'further properties forbidden' => ['{type: object, properties: {id: {type: integer}}, additionalProperties: false}', '{"a": 1}', ['$.a: property is not allowed']];
        yield 'further properties with schema' => ['{type: object, additionalProperties: {type: integer}}', '{"a": 1, "b": "x"}', ['$.b: string instead of integer']];
        yield 'number of properties' => ['{type: object, minProperties: 1}', '{}', ['$: 0 is less than the minimum 1 properties']];

        yield 'place in lists' => ['{type: array, items: ' . $object . '}', '[{"id": 1}, {"id": "2"}]', ['$[1].id: string instead of integer']];
        yield 'length of lists' => ['{type: array, minItems: 1, maxItems: 2}', '[1, 2, 3]', ['$: 3 is more than the maximum 2 items']];
        yield 'unique items' => ['{type: array, uniqueItems: true}', '[1, 2, 1]', ['$: items are not unique']];

        $long = str_repeat('x', 300);
        yield 'unique items compares long values completely' => ['{type: array, uniqueItems: true}', sprintf('["%1$sa", "%1$sb"]', $long), []];

        yield 'enum' => ['{type: string, enum: [a, b]}', '"c"', ['$: "c" is not one of ["a","b"]']];
        yield 'enum with null' => ["{type: [string, 'null'], enum: [a, null]}", 'null', []];
        yield 'enum compares the type' => ['{enum: [1]}', '"1"', ['$: "1" is not one of [1]']];
        yield 'enum compares numbers by value' => ['{enum: [1]}', '1.0', []];
        yield 'enum compares long values completely' => [sprintf('{enum: [%sa]}', $long), sprintf('"%sb"', $long), [sprintf('$: "%1$s… is not one of ["%2$s…', substr($long, 0, 199), substr($long, 0, 198))]];
        yield 'const' => ['{const: false}', '0', ['$: 0 is not false']];
        yield 'minimum and maximum' => ['{type: array, items: {type: number, minimum: 1, maximum: 2}}', '[0.5, 1, 2, 3]', ['$[0]: 0.5 is less than the minimum 1', '$[3]: 3 is more than the maximum 2']];
        yield 'exclusive minimum' => ['{type: number, exclusiveMinimum: 0}', '0', ['$: 0 is not greater than 0']];
        yield 'exclusive maximum' => ['{type: number, exclusiveMaximum: 5}', '5', ['$: 5 is not less than 5']];

        yield 'length counts characters' => ['{type: string, maxLength: 3}', '"äöü"', []];
        yield 'too short' => ['{type: string, minLength: 2}', '"ä"', ['$: 1 is less than the minimum 2 characters']];
        yield 'pattern' => ["{type: string, pattern: '^[0-9]{4}-[0-9]{2}$'}", '"2026-1"', ['$: "2026-1" does not match the pattern ^[0-9]{4}-[0-9]{2}$']];
        yield 'pattern up to the end, not before a line break' => ["{type: string, pattern: '^a$'}", '"a\n"', ['$: "a\n" does not match the pattern ^a$']];
        yield 'pattern with delimiter' => ["{type: string, pattern: '^/a~b$'}", '"/a~b"', []];
        yield 'date' => ['{type: string, format: date}', '"2026-02-30"', ['$: "2026-02-30" is not a valid date']];
        yield 'date and time with zone' => ['{type: string, format: date-time}', '"2026-12-21T08:00:00+01:00"', []];
        yield 'date and time of the database' => ['{type: string, format: date-time}', '"2026-12-21 08:00:00"', ['$: "2026-12-21 08:00:00" is not a valid date-time']];
        yield 'format only for strings' => ["{type: [string, 'null'], format: date}", 'null', []];
        yield 'uri' => ['{type: string, format: uri}', '"/path"', ['$: "/path" is not a valid uri']];

        yield 'reference' => ["{\$ref: '#/components/schemas/IdName'}", '{"id": 1}', ['$: "name" is missing']];
        yield 'reference with property not described' => ["{\$ref: '#/components/schemas/IdName'}", '{"id": 1, "name": "x", "a": 1}', ['$.a: property is not described']];
        $all = "{allOf: [{\$ref: '#/components/schemas/IdName'}, {type: object, properties: {active: {type: boolean}}}]}";
        yield 'allOf' => [$all, '{"id": 1, "name": "x", "active": true}', []];
        yield 'allOf reports every part' => [$all, '{"id": 1, "active": 1, "a": 1}', ['$: "name" is missing', '$.active: integer instead of boolean', '$.a: property is not described']];
        $one = "{oneOf: [{type: 'null'}, {\$ref: '#/components/schemas/IdName'}]}";
        yield 'oneOf' => [$one, 'null', []];
        yield 'oneOf names the mistake of the fitting alternative' => [$one, '{"id": 1}', ['$: "name" is missing']];
        yield 'oneOf with property not described' => [$one, '{"id": 1, "name": "x", "a": 1}', ['$.a: property is not described']];
        yield 'oneOf with two matches' => ['{oneOf: [{type: integer}, {type: number}]}', '1', ['$: matches 2 alternatives of oneOf']];
        yield 'anyOf with two matches' => ['{anyOf: [{type: integer}, {type: number}]}', '1', []];
    }

    #[DataProvider('unsupported')]
    public function testUnsupportedPartsAreNotSkipped(string $schema, string $json, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        $this->check($schema, $json);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function unsupported(): iterable
    {
        yield 'keyword' => ['{type: string, patternProperties: {}}', '"x"', 'keyword "patternProperties"'];
        yield 'keyword of OpenAPI 3.0' => ['{type: string, nullable: true}', '"x"', 'keyword "nullable"'];
        yield 'format' => ['{type: string, format: ipv4}', '"x"', 'format "ipv4"'];
        yield 'type' => ['{type: text}', '"x"', 'type "text"'];
        yield 'null instead of the type "null"' => ['{type: null}', '"x"', 'keyword "type" has no value'];
        yield 'reference' => ["{\$ref: '#/components/schemas/Unknown'}", '1', 'Reference "#/components/schemas/Unknown"'];
    }

    /**
     * No schema of the description uses a part the checker does not support, also in endpoints without a test.
     */
    public function testKnowsAllPartsOfTheDescription(): void
    {
        $document = Yaml::parseFile(OpenApiDescription::CORE_FILE);
        static::assertIsArray($document);
        $checker = new SchemaChecker($document);
        $checked = 0;
        $this->visitSchemas($document, static function (array $schema) use ($checker, &$checked): void {
            ++$checked;
            // Values of all types, so that the rules of every type are read; only an exception counts
            foreach (['x', 1, null, [], (object) []] as $value) {
                $checker->check($value, ['$ref' => $schema['$ref'] ?? null] === $schema ? $schema : array_diff_key($schema, isset($schema['type']) ? ['type' => 1] : []));
            }
            foreach ((array) ($schema['type'] ?? []) as $type) {
                static::assertContains($type, ['string', 'integer', 'number', 'boolean', 'object', 'array', 'null']);
            }
        });
        static::assertGreaterThan(1000, $checked);
    }

    /**
     * @return list<string>
     */
    private function check(string $schema, string $json): array
    {
        $document = Yaml::parse('components: {schemas: {IdName: {type: object, required: [id, name], properties: {id: {type: integer}, name: {type: string}}}}}');
        static::assertIsArray($document);
        $parsed = Yaml::parse($schema);
        static::assertIsArray($parsed);

        return (new SchemaChecker($document))->check(json_decode($json, false, 512, \JSON_THROW_ON_ERROR), $parsed);
    }

    /**
     * @param array<mixed>                 $part
     * @param callable(array<mixed>): void $visit
     */
    private function visitSchemas(array $part, callable $visit): void
    {
        foreach ($part as $key => $value) {
            if (!\is_array($value)) {
                continue;
            }
            if ($key === 'schema') {
                $this->visitSchema($value, $visit);
            } elseif ($key === 'schemas') {
                foreach ($value as $schema) {
                    $this->visitSchema($schema, $visit);
                }
            } else {
                $this->visitSchemas($value, $visit);
            }
        }
    }

    /**
     * @param array<mixed>                 $schema
     * @param callable(array<mixed>): void $visit
     */
    private function visitSchema(array $schema, callable $visit): void
    {
        $visit($schema);
        $inner = [...array_values($schema['properties'] ?? []), ...$schema['allOf'] ?? [], ...$schema['anyOf'] ?? [], ...$schema['oneOf'] ?? []];
        foreach ([$schema['items'] ?? null, $schema['additionalProperties'] ?? null] as $single) {
            if (\is_array($single)) {
                $inner[] = $single;
            }
        }
        foreach ($inner as $child) {
            $this->visitSchema($child, $visit);
        }
    }
}
