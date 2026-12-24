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

namespace Shopware\Tests\Unit\Parallel;

use PHPUnit\Framework\TestCase;
use Shopware\Tests\Parallel\SuiteRunner;

/**
 * The parallel run (tests/phpunit-parallel.php) must not lose tests: distribution, comparison and reading of results.
 */
class SuiteRunnerTest extends TestCase
{
    public function testEveryFileGoesToExactlyOnePartInTheOriginalOrder(): void
    {
        $files = ['a', 'b', 'c', 'new', 'd', 'e'];
        $parts = SuiteRunner::distribute($files, 3, ['a' => 1.0, 'b' => 8.0, 'c' => 4.0, 'd' => 5.0, 'e' => 9.0, 'removed' => 50.0]);

        static::assertSame([['a', 'b'], ['c', 'new', 'd'], ['e']], $parts);
        static::assertSame([$files], SuiteRunner::distribute($files, 1, []));
        static::assertSame([['a'], ['b']], SuiteRunner::distribute(['a', 'b'], 4, []));
    }

    public function testFilesThatNeedEachOtherStayTogether(): void
    {
        static::assertSame([['a', 'd'], ['b', 'c']], SuiteRunner::distribute(['a', 'b', 'c', 'd'], 2, ['a' => 2.0, 'b' => 1.0, 'c' => 1.0], [['d', 'a', 'removed']]));
    }

    public function testMissingDoubledAndUnknownTestsAreReported(): void
    {
        static::assertSame([], SuiteRunner::compare(['A::x', 'A::y#0'], ['A::y#0', 'A::x']));
        static::assertSame(
            ['Mehrfach gelaufen: A::x', 'Nicht gelaufen: A::y', 'Nicht in der Liste der Testsuite: A::z'],
            SuiteRunner::compare(['A::x', 'A::y'], ['A::x', 'A::x', 'A::z'])
        );
    }

    public function testResultLinesOfAllPartsAreAddedUp(): void
    {
        static::assertSame(
            ['Tests' => 15, 'Assertions' => 40, 'Failures' => 1, 'PHPUnit Notices' => 2, 'Skipped' => 5, 'Risky' => 1],
            SuiteRunner::totals([
                "...\n\nOK (3 tests, 5 assertions)\n",
                "FAILURES!\nTests: 10, Assertions: 30, Failures: 1, PHPUnit Notices: 2, Skipped: 4.\n",
                "OK, but there were issues!\nTests: 2, Assertions: 5, Skipped: 1, Risky: 1.\n",
                'no result',
            ])
        );
    }

    /**
     * PHPUnit lists no tests of a file with a wrong class name; the run must load the file all the same.
     */
    public function testAllFilesOfTheSuiteAreKnown(): void
    {
        $files = SuiteRunner::configuredFiles(\dirname(__DIR__, 3), 'tests/phpunit.xml.dist');

        static::assertContains('tests/Unit/Parallel/SuiteRunnerTest.php', $files);
        static::assertContains('tests/Functional/Core/BasketTest.php', $files);
        static::assertNotContains('tests/Functional/Components/CheckoutTest.php', $files);
        static::assertNotContains('tests/Functional/bootstrap.php', $files);
        static::assertSame($files, array_values(array_unique($files)));
        static::assertNotContains('tests/Functional/Core/BasketTest.php', SuiteRunner::configuredFiles(\dirname(__DIR__, 3), 'tests/phpunit_unit.xml.dist'));
    }

    public function testCrashIsNoResult(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'n5');
        try {
            file_put_contents($file, '{"start":"A::x"}' . "\n" . '{"test":"A::x","status":"passed","assertions":1,"seconds":0.1}' . "\n" . '{"start":"A::y"}' . "\n");
            $results = SuiteRunner::readResults($file);
            static::assertFalse($results['complete']);
            static::assertSame('A::y', $results['running']);
            static::assertSame(['A::x'], array_column($results['tests'], 'test'));

            file_put_contents($file, '{"end":true}' . "\n", \FILE_APPEND);
            static::assertTrue(SuiteRunner::readResults($file)['complete']);
        } finally {
            unlink($file);
        }
        static::assertFalse(SuiteRunner::readResults($file)['complete']);
    }
}
