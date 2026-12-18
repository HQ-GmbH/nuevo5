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

use HQGmbHEnterpriseSearch\AdminApi\Index\IndexPlan;
use HQGmbHEnterpriseSearch\Components\CheckElasticsearch;
use Nuevo5\AdminApi\Http\ProblemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Steps of the index rebuild: one per shop and index type, and the checks of a single step.
 */
class IndexPlanTest extends TestCase
{
    private const SHOPS = [3 => 'English', 1 => 'Deutsch'];

    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testStepsPerShopAndType(): void
    {
        $steps = IndexPlan::steps(self::SHOPS);

        static::assertCount(2 * \count(CheckElasticsearch::CHECK_INDICES), $steps);
        static::assertSame(['shopId' => 1, 'shop' => 'Deutsch', 'index' => 'product'], $steps[0]);
        static::assertSame(['shopId' => 3, 'shop' => 'English', 'index' => 'blog'], $steps[\count($steps) - 1]);
    }

    public function testValidStep(): void
    {
        static::assertSame(['shopId' => 3, 'index' => 'category'], IndexPlan::step(['shopId' => 3, 'index' => 'category'], self::SHOPS));
    }

    /**
     * @param array<string, mixed>                     $body
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('invalidSteps')]
    public function testInvalidStep(array $body, array $errors): void
    {
        try {
            IndexPlan::step($body, self::SHOPS);
            static::fail('A ProblemException was expected.');
        } catch (ProblemException $problem) {
            static::assertSame(422, $problem->getStatus());
            static::assertSame($errors, $problem->toArray()['errors'] ?? null);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<array{field: string, code: string}>}>
     */
    public static function invalidSteps(): iterable
    {
        // Data providers run before setUpBeforeClass().
        PluginAutoloader::register();

        yield 'empty' => [[], [['field' => 'shopId', 'code' => 'required'], ['field' => 'index', 'code' => 'required']]];
        yield 'unknown shop' => [['shopId' => 2, 'index' => 'product'], [['field' => 'shopId', 'code' => 'option']]];
        yield 'shop as text' => [['shopId' => '1', 'index' => 'product'], [['field' => 'shopId', 'code' => 'type']]];
        yield 'unknown index' => [['shopId' => 1, 'index' => 'orders'], [['field' => 'index', 'code' => 'option']]];
        yield 'extra key' => [['shopId' => 1, 'index' => 'product', 'all' => true], [['field' => 'all', 'code' => 'unknown']]];
    }
}
