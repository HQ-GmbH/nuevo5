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

namespace Shopware\Tests\Unit\Components\Model;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Doctrine\Persistence\Proxy;
use Nuevo5\Components\Model\ClassUtils;
use Nuevo5\Components\Model\LegacyDoctrineClasses;
use Nuevo5\Components\Model\ModelMappingDriver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Shopware\Tests\Unit\Components\Model\Fixtures\AnnotationBridge\AnnotatedCategory;
use Shopware\Tests\Unit\Components\Model\Fixtures\AnnotationBridge\AnnotatedProduct;
use Shopware\Tests\Unit\Components\Model\Fixtures\AnnotationBridge\AttributeCategory;
use Shopware\Tests\Unit\Components\Model\Fixtures\AnnotationBridge\AttributeProduct;

/**
 * Doctrine ORM 3: plugin models with docblock annotations are read by the annotation bridge and must produce the
 * same metadata as the same model written with PHP attributes.
 */
class ModelMappingDriverTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function modelProvider(): array
    {
        return [
            'product (fields, indexes, ManyToOne, owning ManyToMany, lifecycle callback)' => [AnnotatedProduct::class, AttributeProduct::class],
            'category (repository, OneToMany, inverse ManyToMany with join table)' => [AnnotatedCategory::class, AttributeCategory::class],
        ];
    }

    /**
     * @param class-string $annotated
     * @param class-string $attributed
     */
    #[DataProvider('modelProvider')]
    public function testAnnotationBridgeMatchesAttributeMapping(string $annotated, string $attributed): void
    {
        $driver = new ModelMappingDriver();

        $expected = $this->normalize($this->loadMetadata($driver, $attributed));
        $actual = $this->normalize($this->loadMetadata($driver, $annotated));

        static::assertSame($expected, $actual);
    }

    public function testAnnotatedModelsAreEntities(): void
    {
        $driver = new ModelMappingDriver();

        static::assertFalse($driver->isTransient(AnnotatedProduct::class));
        static::assertFalse($driver->isTransient(AttributeProduct::class));
        static::assertTrue($driver->isTransient(self::class));
    }

    public function testLegacyClassNamesAreAliases(): void
    {
        LegacyDoctrineClasses::register();

        // the old names are aliases of their replacements (created eagerly, so they also work in type declarations)
        static::assertSame(LifecycleEventArgs::class, (new ReflectionClass('Doctrine\ORM\Event\LifecycleEventArgs'))->getName());
        static::assertSame(ClassMetadata::class, (new ReflectionClass('Doctrine\ORM\Mapping\ClassMetadataInfo'))->getName());
        static::assertSame(Proxy::class, (new ReflectionClass('Doctrine\ORM\Proxy\Proxy'))->getName());
        static::assertSame(ClassUtils::class, (new ReflectionClass('Doctrine\Common\Util\ClassUtils'))->getName());
    }

    public function testClassUtilsRemovesProxyNamespace(): void
    {
        static::assertSame(AnnotatedProduct::class, ClassUtils::getRealClass('Proxies\\__CG__\\' . AnnotatedProduct::class));
        static::assertSame(AnnotatedProduct::class, ClassUtils::getRealClass(AnnotatedProduct::class));
        static::assertSame(AnnotatedProduct::class, ClassUtils::getClass(new AnnotatedProduct()));
    }

    /**
     * @param class-string $className
     *
     * @return ClassMetadata<object>
     */
    private function loadMetadata(ModelMappingDriver $driver, string $className): ClassMetadata
    {
        $metadata = new ClassMetadata($className);
        $metadata->initializeReflection(new RuntimeReflectionService());
        $driver->loadMetadataForClass($className, $metadata);

        return $metadata;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return string the mapping as PHP code, for a readable difference
     */
    private function normalize(ClassMetadata $metadata): string
    {
        $data = [
            'table' => $metadata->table,
            'identifier' => $metadata->identifier,
            'generatorType' => $metadata->generatorType,
            'isMappedSuperclass' => $metadata->isMappedSuperclass,
            'repository' => $metadata->customRepositoryClassName,
            'lifecycleCallbacks' => $metadata->lifecycleCallbacks,
            'fields' => array_map(static fn ($mapping) => (array) $mapping, $metadata->fieldMappings),
            'associations' => array_map(static fn ($mapping) => $mapping->toArray(), $metadata->associationMappings),
        ];

        // compare the structure, not the class names of the two notations
        return str_replace(['Annotated', 'Attribute'], 'Model', var_export($data, true));
    }
}
