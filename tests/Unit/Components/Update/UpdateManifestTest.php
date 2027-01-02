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

namespace Shopware\Tests\Unit\Components\Update;

use Nuevo5\Components\Update\Nuevo5Version;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Description of an update and its version (docs/backend/software-updates.md).
 */
class UpdateManifestTest extends TestCase
{
    public function testReadsADescription(): void
    {
        $manifest = UpdateManifest::fromJson(UpdateWorld::manifest());
        static::assertSame(['1.2.0', 'nuevo5-1.2.0.zip', false, 'Neu', '2027-01-15'], [$manifest->version, $manifest->package, $manifest->security, $manifest->notes['de'], $manifest->released->format('Y-m-d')]);
    }

    public function testRefusesWhatIsNoDescription(): void
    {
        // The last one is what the tool wrote before 2027: bytes with signatures
        foreach (['', '<html>', '[]', 'null', '{"manifest":"e30=","signatures":[]}'] as $json) {
            $this->assertInvalid($json);
        }
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('invalidProvider')]
    public function testRefusesFieldsThatAreNotValid(array $changes): void
    {
        $this->assertInvalid(UpdateWorld::manifest('package', $changes));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'format' => [['format' => 2]];
        yield 'product' => [['product' => 'other']];
        yield 'version' => [['version' => '1.2.0/../..']];
        yield 'version with line break' => [['version' => "1.2.0\n"]];
        yield 'package with path' => [['package' => '../nuevo5.zip']];
        yield 'package with address' => [['package' => 'https://example.org/a.zip']];
        yield 'no size' => [['size' => 0]];
        yield 'too large' => [['size' => UpdateManifest::MAX_PACKAGE_BYTES + 1]];
        yield 'size as text' => [['size' => '100']];
        yield 'check sum' => [['sha256' => 'abc']];
        yield 'date' => [['released' => '2027-01-01']];
        yield 'security' => [['security' => 'yes']];
        yield 'notes' => [['notes' => ['de' => 'Neu']]];
        yield 'php' => [['minimumPhp' => null]];
    }

    /**
     * A later version may add fields.
     */
    public function testIgnoresUnknownFields(): void
    {
        static::assertSame('1.2.0', UpdateManifest::fromJson(UpdateWorld::manifest('package', ['later' => true]))->version);
    }

    public function testKnowsVersions(): void
    {
        foreach (['1.0', '1.2.3', '1.2.3.4', '2.0.0-rc1', '2.0.0-beta.2'] as $version) {
            static::assertSame($version, Nuevo5Version::installed($version));
        }
        foreach (['', '1', '01.2', 'v1.2.0', '1.2.0 ', '1.2.0-dev', '___NUEVO5_VERSION___'] as $version) {
            static::assertNull(Nuevo5Version::installed($version), $version);
        }
    }

    /**
     * The way of a shop from the first beta to later releases, as the search and the checks compare versions.
     */
    public function testPreReleasesComeBeforeTheirRelease(): void
    {
        $order = ['0.9.9', '1.0.0-alpha.1', '1.0.0-beta.1', '1.0.0-beta.2', '1.0.0-beta.10', '1.0.0-rc.1', '1.0.0', '1.0.1-beta.1', '1.0.1'];
        for ($i = 1; $i < \count($order); ++$i) {
            static::assertTrue(Nuevo5Version::isValid($order[$i]), $order[$i]);
            static::assertTrue(version_compare($order[$i - 1], $order[$i], '<'), $order[$i]);
            static::assertSame(str_contains($order[$i], '-'), Nuevo5Version::isPreRelease($order[$i]), $order[$i]);
        }
        static::assertFalse(Nuevo5Version::isPreRelease(Nuevo5Version::VERSION));
    }

    private function assertInvalid(string $json): void
    {
        try {
            UpdateManifest::fromJson($json);
        } catch (UpdateException $exception) {
            static::assertSame(UpdateException::INVALID, $exception->reason);

            return;
        }
        static::fail('Accepted: ' . $json);
    }
}
