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

namespace Shopware\Tests\Unit\Components\Model;

use Nuevo5\Components\Model\AttributeModelLoader;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Model\Generator;
use Symfony\Component\Filesystem\Filesystem;

class AttributeModelLoaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/attribute_models_' . bin2hex(random_bytes(6)) . '/';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testGeneratesAMissingModel(): void
    {
        $class = 'Shopware\\Models\\Attribute\\LoaderTestOne';
        $this->loader('LoaderTestOne', true)->load($class);

        static::assertTrue(class_exists($class, false));
        static::assertFileExists($this->directory . 'LoaderTestOne.php');
    }

    public function testLoadsTheModelEvenIfItsFileIsGoneAgain(): void
    {
        $class = 'Shopware\\Models\\Attribute\\LoaderTestTwo';
        $this->loader('LoaderTestTwo', false)->load($class);

        static::assertTrue(class_exists($class, false));
        static::assertSame([], glob($this->directory . '*'));
    }

    public function testDoesNothingForOtherClasses(): void
    {
        $loader = new AttributeModelLoader($this->directory, static function (): Generator {
            static::fail('No generator needed');
        });

        $loader->load('Shopware\\Models\\Article\\LoaderTest');
        $loader->load('Shopware\\Models\\Attribute\\Sub\\LoaderTest');
        // Its absence tells the request to generate all models
        $loader->load('Shopware\\Models\\Attribute\\CustomerGroup');

        static::assertDirectoryDoesNotExist($this->directory);
    }

    public function testDoesNothingWithoutATable(): void
    {
        $this->loader('LoaderTestThree', true)->load('Shopware\\Models\\Attribute\\LoaderTestFour');

        static::assertDirectoryDoesNotExist($this->directory);
    }

    private function loader(string $model, bool $writes): AttributeModelLoader
    {
        $source = '<?php namespace Shopware\\Models\\Attribute; class ' . $model . ' {}';
        $generator = static::createStub(Generator::class);
        $generator->method('getAttributeTableName')->willReturnCallback(static fn (string $name): ?string => $name === $model ? 's_test_attributes' : null);
        $generator->method('getSourceCodeForTable')->willReturn($source);
        $generator->method('generateAttributeModels')->willReturnCallback(function () use ($model, $source, $writes): array {
            if ($writes) {
                mkdir($this->directory);
                file_put_contents($this->directory . $model . '.php', $source);
            }

            return ['success' => true, 'errors' => []];
        });

        return new AttributeModelLoader($this->directory, static fn (): Generator => $generator);
    }
}
