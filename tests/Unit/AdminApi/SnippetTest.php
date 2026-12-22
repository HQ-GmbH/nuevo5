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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\ImportExport\TableFormula;
use Nuevo5\AdminApi\Snippet\SnippetCaches;
use Nuevo5\AdminApi\Snippet\SnippetList;
use Nuevo5\AdminApi\Snippet\SnippetTable;
use PHPUnit\Framework\TestCase;

/**
 * Rules of the text snippets that need no database.
 */
class SnippetTest extends TestCase
{
    public function testPagesAreOnlyClearedForTextsOnThem(): void
    {
        static::assertSame([CacheCleaner::TEMPLATE], SnippetCaches::needed(['backend/index', 'documents/index', 'newsletter/index']));
        static::assertSame([CacheCleaner::TEMPLATE, CacheCleaner::HTTP], SnippetCaches::needed(['backend/index', 'frontend/index']));
        static::assertSame([CacheCleaner::TEMPLATE, CacheCleaner::HTTP], SnippetCaches::needed(['my_plugin/texts']));
    }

    public function testColumnsAreThoseOfTheExtJsBackend(): void
    {
        $sets = [['shopId' => 1, 'localeId' => 1, 'shop' => 'Demo', 'locale' => 'de_DE', 'language' => 'Deutsch', 'shopLanguage' => true]];
        static::assertSame(['namespace', 'name', 'value-de_DE-1', 'dirty-de_DE-1'], SnippetTable::header($sets));
        static::assertSame(['locale' => 'de_DE', 'shopId' => 1], SnippetTable::column('value-de_DE-1'));
        static::assertNull(SnippetTable::column('dirty-de_DE-1'));
        static::assertNull(SnippetTable::column('value-de_DE'));
    }

    public function testCellsAreReadAsText(): void
    {
        static::assertSame('=1+1', SnippetTable::cell("'=1+1"));
        static::assertSame("a\nb ", SnippetTable::cell("a\r\nb "));
        static::assertSame('12', SnippetTable::cell(12));
        static::assertSame('', SnippetTable::cell(null));
        static::assertNull(SnippetTable::cell(new TableFormula('1+1')));
    }

    public function testRowsNameWhereTheTextComesFrom(): void
    {
        $chain = [['shopId' => 2, 'localeId' => 2], ['shopId' => 1, 'localeId' => 1]];
        $row = SnippetList::present(['id' => '7', 'namespace' => 'a', 'name' => 'b', 'own' => null, 'inherited' => 'Text', 'dirty' => null, 'source' => '1', 'updated' => null], $chain);
        static::assertSame(['Text', false, false, false, $chain[1]], [$row['text'], $row['empty'], $row['translated'], $row['customized'], $row['source']]);
        $row = SnippetList::present(['id' => '7', 'namespace' => 'a', 'name' => 'b', 'own' => '', 'inherited' => 'Text', 'dirty' => '1', 'source' => '0', 'updated' => null], $chain);
        static::assertSame(['', true, false, true], [$row['text'], $row['empty'], $row['translated'], $row['customized']]);
    }
}
