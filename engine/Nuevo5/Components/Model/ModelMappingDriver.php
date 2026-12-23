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

namespace Nuevo5\Components\Model;

use Doctrine\ORM\Mapping\ClassMetadata as OrmClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\MappingAttribute;
use Doctrine\Persistence\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\Driver\ColocatedMappingDriver;
use Doctrine\Persistence\Mapping\Driver\MappingDriver;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\Cache\CacheDirectory;
use Nuevo5\Doctrine\Mapping\AnnotationDriver;
use ReflectionAttribute;
use ReflectionClass;
use Throwable;
use UnexpectedValueException;

/**
 * Mapping driver of the core (service "modelannotations").
 *
 * Doctrine ORM 3 reads the mapping only from PHP attributes or XML files. The core models use PHP attributes
 * (#[ORM\Entity], #[ORM\Column], ...). Many plugin models still use docblock annotations of Doctrine ORM 2
 * (ORM\Entity, ORM\Column, ... written with a leading at sign). This driver reads every class whose class declaration carries mapping attributes
 * with the attribute driver of Doctrine ORM and all other classes with the annotation bridge of the core
 * (Nuevo5\Doctrine\Mapping\AnnotationDriver), which builds the same metadata from the docblocks. Classes read via the
 * bridge are reported as Doctrine deprecation (package nuevo5/nuevo5).
 *
 * The paths (addPaths(), getPaths()) are only used to list all classes (getAllClassNames()), e.g. for the attribute
 * models and the proxy generation; entity classes of plugins are loaded on demand by their class name.
 */
class ModelMappingDriver implements MappingDriver
{
    use ColocatedMappingDriver {
        getAllClassNames as private readClassNames;
    }

    private AttributeDriver $attributeDriver;

    private AnnotationDriver $annotationDriver;

    /**
     * @var array<class-string, bool>
     */
    private array $usesAttributes = [];

    /**
     * @param string[] $paths
     */
    public function __construct(array $paths = [])
    {
        $this->attributeDriver = new AttributeDriver([]);
        $this->annotationDriver = new AnnotationDriver([]);
        $this->addPaths($paths);
    }

    public function loadMetadataForClass(string $className, ClassMetadata $metadata): void
    {
        \assert($metadata instanceof OrmClassMetadata);

        if ($this->usesAttributes($className)) {
            $this->attributeDriver->loadMetadataForClass($className, $metadata);

            return;
        }

        // Reported after loading: classes that are no entity (e.g. \DateTime) fail with a mapping exception
        $this->annotationDriver->loadMetadataForClass($className, $metadata);

        BridgeDeprecation::trigger(
            'orm-annotations-' . strtolower(str_replace('\\', '-', $className)),
            'The mapping of %s is read from docblock annotations (@ORM\...), which Doctrine ORM 3 no longer supports. nuevo5 reads them via a bridge; please switch the model to PHP attributes (#[ORM\...]).',
            $className
        );
    }

    /**
     * The attribute models can disappear and come back while the directories are read, when the cache is cleared.
     *
     * @return list<class-string>
     */
    public function getAllClassNames(): array
    {
        for ($attempt = 1;; ++$attempt) {
            try {
                return $this->readClassNames();
            } catch (Throwable $exception) {
                if ($attempt === 3 || !$this->isPathMissing($exception)) {
                    throw $exception;
                }
            }
        }
    }

    public function isTransient(string $className): bool
    {
        if ($this->usesAttributes($className)) {
            return $this->attributeDriver->isTransient($className);
        }

        return $this->annotationDriver->isTransient($className);
    }

    /**
     * Also creates missing directories again.
     */
    private function isPathMissing(Throwable $exception): bool
    {
        $missing = array_filter($this->paths, static fn (string $path): bool => !is_dir($path));
        array_map(CacheDirectory::ensure(...), $missing);

        return $missing !== []
            || $exception instanceof UnexpectedValueException
            || str_starts_with($exception->getMessage(), 'Failed opening required');
    }

    /**
     * @param class-string $className
     */
    private function usesAttributes(string $className): bool
    {
        if (!isset($this->usesAttributes[$className])) {
            $attributes = (new ReflectionClass($className))->getAttributes(MappingAttribute::class, ReflectionAttribute::IS_INSTANCEOF);
            $this->usesAttributes[$className] = $attributes !== [];
        }

        return $this->usesAttributes[$className];
    }
}
