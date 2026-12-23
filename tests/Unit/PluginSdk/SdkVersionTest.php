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

namespace Shopware\Tests\Unit\PluginSdk;

use InvalidArgumentException;
use Nuevo5\PluginSdk\Internal\SdkStatus;
use Nuevo5\PluginSdk\SdkVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SdkVersionTest extends TestCase
{
    public function testTheTypesOfTheBackendHaveTheSameVersion(): void
    {
        $package = json_decode((string) file_get_contents(__DIR__ . '/../../../plugin-sdk/admin/package.json'), true, 16, JSON_THROW_ON_ERROR);

        static::assertStringStartsWith(SdkVersion::current() . '.', $package['version']);
    }

    public function testTheBackendHasTheSameVersion(): void
    {
        $file = (string) file_get_contents(__DIR__ . '/../../../admin-app/src/extensions/version.ts');

        static::assertStringContainsString(sprintf("export const SDK_VERSION = '%s';", SdkVersion::current()), $file);
    }

    /**
     * @param string|list<string> $versions
     */
    #[DataProvider('versions')]
    public function testStatus(string|array $versions, string $status): void
    {
        static::assertSame($status, SdkStatus::of($versions));
    }

    /**
     * @return iterable<string, array{0: string|list<string>, 1: string}>
     */
    public static function versions(): iterable
    {
        $older = (SdkVersion::MAJOR - 1) . '.0';
        $newer = (SdkVersion::MAJOR + 1) . '.0';
        $nextMinor = SdkVersion::MAJOR . '.' . (SdkVersion::MINOR + 1);

        yield 'same version' => [SdkVersion::current(), SdkStatus::OK];
        yield 'first version of this major version' => [SdkVersion::MAJOR . '.0', SdkStatus::OK];
        yield 'needs a newer minor version' => [$nextMinor, SdkStatus::TOO_OLD];
        yield 'needs a newer major version' => [$newer, SdkStatus::TOO_OLD];
        yield 'made for an older major version' => [$older, SdkStatus::TOO_NEW];
        yield 'one of several fits' => [[$older, SdkVersion::current(), $newer], SdkStatus::OK];
        yield 'none fits, an update helps' => [[$newer, $older], SdkStatus::TOO_OLD];
        yield 'a high minor version is a number, not a text' => [SdkVersion::MAJOR . '.10', SdkStatus::TOO_OLD];
    }

    /**
     * @param string|list<string> $versions
     */
    #[DataProvider('invalidVersions')]
    public function testInvalidVersions(string|array $versions): void
    {
        $this->expectException(InvalidArgumentException::class);
        SdkStatus::of($versions);
    }

    /**
     * @return iterable<string, array{0: string|list<string>}>
     */
    public static function invalidVersions(): iterable
    {
        yield 'only the major version' => ['1'];
        yield 'three parts' => ['1.0.0'];
        yield 'range' => ['^1.0'];
        yield 'leading zero' => ['1.01'];
        yield 'line break' => ["1.0\n"];
        yield 'empty text' => [''];
        yield 'empty list' => [[]];
    }
}
