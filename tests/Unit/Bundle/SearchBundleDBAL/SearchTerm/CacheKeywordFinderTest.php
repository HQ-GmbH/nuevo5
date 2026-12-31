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

namespace Shopware\Tests\Unit\Bundle\SearchBundleDBAL\SearchTerm;

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundleDBAL\KeywordFinderInterface;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\CacheKeywordFinder;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\Keyword;
use Shopware\Bundle\StoreFrontBundle\Service\CacheInterface;
use Shopware_Components_Config;

class CacheKeywordFinderTest extends TestCase
{
    public function testNothingFoundIsNotRemembered(): void
    {
        static::assertSame(0, $this->countSaves([]));
        static::assertSame(1, $this->countSaves([new Keyword(1, 100, 'hut', 'hut')]));
    }

    /**
     * @param Keyword[] $keywords
     */
    private function countSaves(array $keywords): int
    {
        $saves = 0;
        $cache = static::createStub(CacheInterface::class);
        $cache->method('fetch')->willReturn(false);
        $cache->method('save')->willReturnCallback(static function () use (&$saves): bool {
            ++$saves;

            return true;
        });
        $finder = static::createStub(KeywordFinderInterface::class);
        $finder->method('getKeywordsOfTerm')->willReturn($keywords);

        static::assertSame($keywords, (new CacheKeywordFinder($cache, static::createStub(Shopware_Components_Config::class), $finder))->getKeywordsOfTerm('hut'));

        return $saves;
    }
}
