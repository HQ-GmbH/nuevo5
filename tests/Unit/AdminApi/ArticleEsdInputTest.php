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

use DateTimeImmutable;
use Nuevo5\AdminApi\Controller\ArticleStatisticController;
use Nuevo5\AdminApi\Form\ArticleEsdInput;
use Nuevo5\AdminApi\Http\ProblemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks of the ESD tab and the month range of the statistic of the article page (C3c11).
 */
class ArticleEsdInputTest extends TestCase
{
    public function testSerialsAreTrimmedAndDeduplicated(): void
    {
        $result = ArticleEsdInput::serials([' AB-1 ', 'ab-1', '', '   ', 'CD-2', 'AB-1']);
        static::assertSame(['AB-1', 'CD-2'], $result['values']);
        static::assertSame([], $result['errors']);
    }

    public function testInvalidSerialsAreReportedWithoutTheirValue(): void
    {
        $result = ArticleEsdInput::serials(['ok', str_repeat('x', 256), 5, "a\tb"]);
        static::assertSame([
            ['field' => 'serials.1', 'code' => 'too_long'],
            ['field' => 'serials.2', 'code' => 'type'],
            ['field' => 'serials.3', 'code' => 'invalid'],
        ], $result['errors']);

        static::assertSame([['field' => 'serials', 'code' => 'required']], ArticleEsdInput::serials(['', ' '])['errors']);
        static::assertSame([['field' => 'serials', 'code' => 'type']], ArticleEsdInput::serials('AB-1')['errors']);
        static::assertSame([['field' => 'serials', 'code' => 'type']], ArticleEsdInput::serials(['a' => 'AB-1'])['errors']);
        static::assertSame([['field' => 'serials', 'code' => 'too_many']], ArticleEsdInput::serials(array_fill(0, ArticleEsdInput::MAX_SERIALS + 1, 'x'))['errors']);
    }

    public function testIdsToDelete(): void
    {
        static::assertSame([3, 5], ArticleEsdInput::ids([3, 5, 3]));
        static::assertNull(ArticleEsdInput::ids([]));
        static::assertNull(ArticleEsdInput::ids([0]));
        static::assertNull(ArticleEsdInput::ids(['3']));
        static::assertNull(ArticleEsdInput::ids(range(1, ArticleEsdInput::MAX_DELETE + 1)));
    }

    /**
     * @return iterable<string, array{0: string, 1: string|null}>
     */
    public static function fileNames(): iterable
    {
        yield 'plain' => ['handbuch.pdf', 'handbuch.pdf'];
        yield 'leading dots as the Ext JS upload' => ['..handbuch.pdf', 'handbuch.pdf'];
        yield 'folder' => ['../config.php', null];
        yield 'windows folder' => ['a\\b.zip', null];
        yield 'control character' => ["a\nb.zip", null];
        yield 'control character of Unicode' => ["a\u{85}b.zip", null];
        yield 'changed text direction' => ["a\u{202E}piz.exe", null];
        yield 'emoji and umlaut' => ['Übung 😀.zip', 'Übung 😀.zip'];
        yield 'empty' => ['...', null];
        yield 'too long' => [str_repeat('a', 252) . '.zip', null];
    }

    #[DataProvider('fileNames')]
    public function testFileNames(string $name, ?string $expected): void
    {
        static::assertSame($expected, ArticleEsdInput::fileName($name));
    }

    public function testBlockedExtensionsAsTheExtJsUpload(): void
    {
        static::assertTrue(ArticleEsdInput::isBlocked('shell.PHP', ArticleEsdInput::BLOCKED_EXTENSIONS));
        static::assertTrue(ArticleEsdInput::isBlocked('README', ArticleEsdInput::BLOCKED_EXTENSIONS), 'no extension');
        foreach (['php8', 'phps', 'pht', 'phar', 'shtml'] as $extension) {
            static::assertTrue(ArticleEsdInput::isBlocked('datei.' . $extension, ArticleEsdInput::BLOCKED_EXTENSIONS), $extension);
        }
        static::assertFalse(ArticleEsdInput::isBlocked('software.zip', ArticleEsdInput::BLOCKED_EXTENSIONS));
        static::assertSame('software-2.zip', ArticleEsdInput::numbered('software.zip', 2));
        static::assertSame('archive.tar-1.gz', ArticleEsdInput::numbered('archive.tar.gz', 1));
    }

    public function testMonthsOfTheStatistic(): void
    {
        static::assertSame(
            ['2026-11', '2026-12', '2027-01'],
            ArticleStatisticController::months(new DateTimeImmutable('2026-11-30'), new DateTimeImmutable('2027-01-01'))
        );
        static::assertCount(120, ArticleStatisticController::months(new DateTimeImmutable('2017-01-15'), new DateTimeImmutable('2026-12-01')));

        $this->expectException(ProblemException::class);
        ArticleStatisticController::months(new DateTimeImmutable('2016-12-31'), new DateTimeImmutable('2026-12-01'));
    }

    public function testReversedRangeIsRefused(): void
    {
        $this->expectException(ProblemException::class);
        ArticleStatisticController::months(new DateTimeImmutable('2026-12-02'), new DateTimeImmutable('2026-12-01'));
    }
}
