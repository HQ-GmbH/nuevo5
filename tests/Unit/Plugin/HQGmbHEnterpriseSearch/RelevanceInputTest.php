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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

use HQGmbHEnterpriseSearch\AdminApi\Input\RelevanceInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Input checks of the relevance entries: fields of the product mapping, query types and boost.
 */
class RelevanceInputTest extends TestCase
{
    private const FIELDS = ['name', 'keywords', 'attributes.core.hq_keywords'];

    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testValidEntry(): void
    {
        $result = RelevanceInput::validate(
            ['id' => 4, 'name' => ' Name ', 'boost' => 20, 'field' => 'attributes.core.hq_keywords', 'queryType' => 'prefix', 'active' => false],
            self::FIELDS,
            static fn (int $id): bool => $id === 1
        );

        static::assertSame([], $result['errors']);
        static::assertSame(['name' => 'Name', 'boost' => 20.0, 'field' => 'attributes.core.hq_keywords', 'queryType' => 'prefix', 'shopId' => 1, 'active' => 0], $result['row']);
    }

    public function testUnknownMappingOnlyChecksTheForm(): void
    {
        $body = ['name' => 'Neu', 'boost' => 1.5, 'field' => 'customField', 'queryType' => 'match'];

        static::assertSame([], RelevanceInput::validate($body, null, static fn (int $id): bool => true)['errors']);
        static::assertSame(
            [['field' => 'field', 'code' => 'option']],
            RelevanceInput::validate($body, self::FIELDS, static fn (int $id): bool => true)['errors']
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidInput(array $body, string $field, string $code): void
    {
        $body += ['name' => 'Name', 'boost' => 1, 'field' => 'name', 'queryType' => 'fuzzy'];
        $result = RelevanceInput::validate($body, self::FIELDS, static fn (int $id): bool => $id === 1);

        static::assertSame([['field' => $field, 'code' => $code]], $result['errors']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidBodies(): iterable
    {
        // Data providers run before setUpBeforeClass().
        PluginAutoloader::register();

        yield 'unknown field' => [['weight' => 1], 'weight', 'unknown'];
        yield 'empty name' => [['name' => ' '], 'name', 'required'];
        yield 'boost as text' => [['boost' => '5'], 'boost', 'type'];
        yield 'negative boost' => [['boost' => -0.5], 'boost', 'min'];
        yield 'huge boost' => [['boost' => 10001], 'boost', 'max'];
        yield 'field not in the mapping' => [['field' => 'price'], 'field', 'option'];
        yield 'field with script syntax' => [['field' => 'name^3'], 'field', 'option'];
        yield 'unknown query type' => [['queryType' => 'wildcard'], 'queryType', 'option'];
        yield 'unknown shop' => [['shopId' => 2], 'shopId', 'option'];
        yield 'active as text' => [['active' => 'yes'], 'active', 'type'];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function fieldNames(): iterable
    {
        // Data providers run before setUpBeforeClass().
        PluginAutoloader::register();

        yield 'simple' => ['name', true];
        yield 'nested' => ['attributes.core.hq_keywords', true];
        yield 'empty segment' => ['attributes..x', false];
        yield 'leading digit' => ['1name', false];
        yield 'wildcard' => ['name*', false];
        yield 'boost syntax' => ['name^2', false];
        yield 'too deep' => ['a.b.c.d.e.f.g', false];
    }

    #[DataProvider('fieldNames')]
    public function testFieldNames(string $name, bool $valid): void
    {
        static::assertSame($valid, RelevanceInput::isFieldName($name));
    }
}
