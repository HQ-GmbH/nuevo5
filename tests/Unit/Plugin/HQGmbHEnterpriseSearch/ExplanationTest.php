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

use HQGmbHEnterpriseSearch\AdminApi\Preview\Explanation;
use PHPUnit\Framework\TestCase;

/**
 * The score explanation of the preview is bounded in depth and width.
 */
class ExplanationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testKeepsValuesAndStructure(): void
    {
        $result = Explanation::normalize([
            'value' => 3,
            'description' => 'sum of:',
            'details' => [
                ['value' => 1.5, 'description' => 'weight(name:hose)', 'details' => []],
                ['value' => 1.5, 'description' => 'weight(keywords:hose)'],
                'not a node',
                ['description' => 'without value'],
            ],
        ]);

        static::assertNotNull($result);
        static::assertSame(3.0, $result['value']);
        static::assertSame('sum of:', $result['description']);
        static::assertCount(2, $result['details']);
        static::assertSame('weight(keywords:hose)', $result['details'][1]['description']);
        static::assertSame(0, $result['omitted']);
    }

    public function testWithoutValue(): void
    {
        static::assertNull(Explanation::normalize(['description' => 'x']));
        static::assertNull(Explanation::normalize(['value' => '1.0']));
    }

    public function testLimitsWidthAndDescription(): void
    {
        $result = Explanation::normalize([
            'value' => 1,
            'description' => str_repeat('x', Explanation::MAX_DESCRIPTION + 50),
            'details' => array_fill(0, Explanation::MAX_DETAILS + 5, ['value' => 0.1, 'description' => 'd']),
        ]);

        static::assertNotNull($result);
        static::assertCount(Explanation::MAX_DETAILS, $result['details']);
        static::assertSame(5, $result['omitted']);
        static::assertSame(Explanation::MAX_DESCRIPTION, mb_strlen($result['description']));
    }

    public function testLimitsDepth(): void
    {
        $node = ['value' => 1, 'description' => 'leaf'];
        for ($i = 0; $i < Explanation::MAX_DEPTH + 3; ++$i) {
            $node = ['value' => 1, 'description' => 'level', 'details' => [$node]];
        }

        $depth = 0;
        $current = Explanation::normalize($node);
        while ($current !== null && $current['details'] !== []) {
            ++$depth;
            $current = $current['details'][0];
        }

        static::assertNotNull($current);
        static::assertSame(Explanation::MAX_DEPTH - 1, $depth);
        static::assertSame(1, $current['omitted']);
    }
}
