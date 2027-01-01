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
use DateTimeInterface;
use FilesystemIterator;
use Nuevo5\AdminApi\Form\ConditionValues;
use Nuevo5\AdminApi\Form\DateInput;
use Nuevo5\AdminApi\Voucher\VoucherInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class DateInputTest extends TestCase
{
    public function testReadsDaysAndTimes(): void
    {
        static::assertSame('2026-02-28 00:00:00', DateInput::exact('2026-02-28')?->format('Y-m-d H:i:s'));
        static::assertSame('2026-02-28 10:11:12', DateInput::exact('2026-02-28 10:11:12', DateInput::DAY_TIME)?->format('Y-m-d H:i:s'));
        static::assertSame('1970-01-01 10:11:12', DateInput::exact('10:11:12', 'H:i:s')?->format('Y-m-d H:i:s'));
        static::assertEquals(new DateTimeImmutable('2026-02-28T10:11:12+00:00'), DateInput::read('2026-02-28T10:11:12Z', DateTimeInterface::ATOM));
        static::assertSame('2026-03-02', DateInput::read('2026-02-30', DateInput::DAY)?->format('Y-m-d'));
    }

    #[DataProvider('invalid')]
    public function testAnswersToEveryOtherValue(mixed $value): void
    {
        static::assertNull(DateInput::exact($value));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalid(): iterable
    {
        yield 'null' => [null];
        yield 'number' => [20260228];
        yield 'list' => [['2026-02-28']];
        yield 'empty' => [''];
        yield 'control character behind' => ["2026-02-28\x00"];
        yield 'control character in front' => ["\x002026-02-28"];
        yield 'control character only' => ["\x00"];
        yield 'tab' => ["2026-02-28\t"];
        yield 'line break' => ["2026-02-28\n"];
        yield 'unknown day' => ['2026-02-30'];
        yield 'short' => ['2026-2-28'];
        yield 'with time' => ['2026-02-28 00:00:00'];
    }

    public function testFormsNameTheField(): void
    {
        static::assertSame(['validFrom' => 'type'], array_column(VoucherInput::check(['validFrom' => "2026-02-28\x00"], false)['errors'], 'code', 'field'));
        static::assertFalse(ConditionValues::isDate("2026-02-28\x00"));
    }

    /**
     * Values of a request go through DateInput. The files named here read what the shop has stored itself.
     */
    public function testOtherClassesDoNotReadDatesThemselves(): void
    {
        $directory = __DIR__ . '/../../../engine/Nuevo5/AdminApi';
        $found = [];
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), '::createFromFormat(')) {
                $found[] = str_replace($directory . '/', '', $file->getPathname());
            }
        }
        sort($found);

        static::assertSame(['Form/DateInput.php', 'MailLog/MailLogReader.php', 'Order/OrderDocuments.php', 'Review/ReviewStore.php', 'StockNotification/NotificationReader.php'], $found);
    }
}
