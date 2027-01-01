<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Unit\Components;

use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\AdminApi\Usage\UsageProvider;
use Nuevo5\Components\ClassOrigin;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * PHP names an anonymous class after its parent class or interface. An object of a plugin must not count as one of the
 * shop because of that.
 */
class ClassOriginTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-class-origin-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testClassesOfTheShop(): void
    {
        static::assertTrue(ClassOrigin::isIn(new Usage('form', 1, Usage::EFFECT_BLOCKS), 'Nuevo5\AdminApi'));
        static::assertFalse(ClassOrigin::isIn(new Usage('form', 1, Usage::EFFECT_BLOCKS), 'Nuevo5\Admin'));
        static::assertNull(ServiceClasses::pluginOf(Usage::class));
        static::assertSame('AcmeUsages', ServiceClasses::pluginOf('AcmeUsages\Provider'));
    }

    public function testAnonymousClassBelongsToItsPlugin(): void
    {
        $provider = self::provider();
        static::assertStringStartsWith('Nuevo5\AdminApi\\', $provider::class);
        static::assertFalse(ClassOrigin::isIn($provider, 'Nuevo5\AdminApi'));
        static::assertSame('', ServiceClasses::pluginOf($provider::class), 'of a plugin, but not known of which');

        foreach (['custom/plugins/AcmeUsages', 'engine/Shopware/Plugins/Community/Backend/AcmeUsages'] as $folder) {
            (new Filesystem())->dumpFile($this->directory . '/' . $folder . '/service.php', '<?php return [new class() implements ' . UsageProvider::class . ' {
                public function recordType(): string { return "form"; }
                public function usages(array $ids): array { return []; }
            }, new class() implements Countable { public function count(): int { return 0; } }];');
            foreach (require $this->directory . '/' . $folder . '/service.php' as $object) {
                static::assertSame('AcmeUsages', ServiceClasses::pluginOf($object::class));
            }
        }
    }

    public function testUsagesOfAnAnonymousProviderAreReported(): void
    {
        $check = new UsageCheck([self::provider()], new EntityTypeRegistry([], []));

        static::assertSame([7], array_keys($check->fromPlugins('form', [7, 8])));
    }

    private static function provider(): UsageProvider
    {
        return new class() implements UsageProvider {
            public function recordType(): string
            {
                return 'form';
            }

            public function usages(array $ids): array
            {
                return [7 => [new Usage('acme', 1, Usage::EFFECT_BLOCKS)]];
            }
        };
    }
}
