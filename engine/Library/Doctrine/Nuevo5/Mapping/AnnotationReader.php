<?php

declare(strict_types=1);

/*
 * Based on doctrine/orm 3.8.0 (src/Mapping/Driver/AttributeReader.php) and on the import
 * handling of doctrine/annotations 2.0.2 (AnnotationReader), Copyright (c) Doctrine Project,
 * MIT license (see engine/Library/Doctrine/LICENSE).
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors) since 2026-12-13:
 * reads the mapping from @ORM\... docblock annotations instead of PHP attributes and
 * returns the same structure as the attribute reader of Doctrine ORM 3 (bridge for plugin
 * models, see docs/handbuch/STICHPUNKTE.md). @ORM\JoinColumns and the options "indexes" and
 * "uniqueConstraints" of @ORM\Table are converted to the attributes of Doctrine ORM 3; join table definitions
 * on the inverse side of a many-to-many association are ignored as in Doctrine ORM 2.
 * The modifications are licensed under the MIT license as well.
 */

namespace Nuevo5\Doctrine\Mapping;

use Attribute;
use Doctrine\Common\Annotations\Annotation\Target;
use Doctrine\Common\Annotations\ImplicitlyIgnoredAnnotationNames;
use Doctrine\Common\Annotations\PhpParser;
use Doctrine\ORM\Mapping\Driver\RepeatableAttributeCollection;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\InverseJoinColumn;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\JoinColumns;
use Doctrine\ORM\Mapping\JoinTable;
use Doctrine\ORM\Mapping\ManyToMany;
use Doctrine\ORM\Mapping\MappingAttribute;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use LogicException;
use Nuevo5\Doctrine\Annotations\DocParser;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

use function array_merge;
use function sprintf;

/** @internal */
final class AnnotationReader
{
    /** @var array<class-string<MappingAttribute>, bool> */
    private array $isRepeatableAttribute = [];

    /** @var array<string, array<string, string>> */
    private array $imports = [];

    /** @var array<string, array<string, MappingAttribute|RepeatableAttributeCollection<MappingAttribute>>> */
    private array $propertyCache = [];

    private DocParser $parser;

    private PhpParser $phpParser;

    public function __construct()
    {
        $this->parser    = new DocParser();
        $this->phpParser = new PhpParser();
        $this->parser->setIgnoredAnnotationNames(ImplicitlyIgnoredAnnotationNames::LIST);
    }

    /**
     * Returns true if the doc comment of the class contains a mapping annotation of Doctrine ORM.
     */
    public function hasClassAnnotations(ReflectionClass $class): bool
    {
        return $this->getClassAttributes($class) !== [];
    }

    /** @return array<class-string, MappingAttribute|RepeatableAttributeCollection<MappingAttribute>> */
    public function getClassAttributes(ReflectionClass $class): array
    {
        $docComment = $class->getDocComment();
        if ($docComment === false) {
            return [];
        }

        $this->parser->setTarget(Target::TARGET_CLASS);
        $this->parser->setImports($this->getImports($class));

        return $this->convertToAttributeInstances(
            $this->parser->parse($docComment, 'class ' . $class->getName()),
        );
    }

    /** @return array<class-string, MappingAttribute|RepeatableAttributeCollection<MappingAttribute>> */
    public function getMethodAttributes(ReflectionMethod $method): array
    {
        $docComment = $method->getDocComment();
        if ($docComment === false) {
            return [];
        }

        $class = $method->getDeclaringClass();
        $this->parser->setTarget(Target::TARGET_METHOD);
        $this->parser->setImports($this->getMemberImports($class, $method->getName(), false));

        return $this->convertToAttributeInstances(
            $this->parser->parse($docComment, 'method ' . $class->getName() . '::' . $method->getName() . '()'),
        );
    }

    /** @return array<class-string, MappingAttribute|RepeatableAttributeCollection<MappingAttribute>> */
    public function getPropertyAttributes(ReflectionProperty $property): array
    {
        $class = $property->getDeclaringClass();
        $key   = $class->getName() . '::' . $property->getName();
        if (isset($this->propertyCache[$key])) {
            return $this->propertyCache[$key];
        }

        $docComment = $property->getDocComment();
        if ($docComment === false) {
            return $this->propertyCache[$key] = [];
        }

        $this->parser->setTarget(Target::TARGET_PROPERTY);
        $this->parser->setImports($this->getMemberImports($class, $property->getName(), true));

        $attributes = $this->convertToAttributeInstances(
            $this->parser->parse($docComment, 'property ' . $key),
        );

        // Doctrine ORM 2 ignored join table definitions on the inverse side of a many-to-many association,
        // Doctrine ORM 3 rejects them
        $manyToMany = $attributes[ManyToMany::class] ?? null;
        if ($manyToMany instanceof ManyToMany && $manyToMany->mappedBy !== null) {
            unset($attributes[JoinTable::class], $attributes[JoinColumn::class], $attributes[InverseJoinColumn::class]);
        }

        return $this->propertyCache[$key] = $attributes;
    }

    /**
     * @param class-string<T> $attributeName The name of the annotation.
     *
     * @return T|null
     *
     * @template T of MappingAttribute
     */
    public function getPropertyAttribute(ReflectionProperty $property, string $attributeName)
    {
        if ($this->isRepeatable($attributeName)) {
            throw new LogicException(sprintf(
                'The attribute "%s" is repeatable. Call getPropertyAttributeCollection() instead.',
                $attributeName,
            ));
        }

        /** @var T|null $attribute */
        $attribute = $this->getPropertyAttributes($property)[$attributeName] ?? null;

        return $attribute;
    }

    /**
     * @param class-string<T> $attributeName The name of the annotation.
     *
     * @return RepeatableAttributeCollection<T>
     *
     * @template T of MappingAttribute
     */
    public function getPropertyAttributeCollection(
        ReflectionProperty $property,
        string $attributeName,
    ): RepeatableAttributeCollection {
        if (! $this->isRepeatable($attributeName)) {
            throw new LogicException(sprintf(
                'The attribute "%s" is not repeatable. Call getPropertyAttribute() instead.',
                $attributeName,
            ));
        }

        /** @var RepeatableAttributeCollection<T> $collection */
        $collection = $this->getPropertyAttributes($property)[$attributeName] ?? new RepeatableAttributeCollection();

        return $collection;
    }

    /**
     * @param array<object> $annotations
     *
     * @return array<class-string, MappingAttribute|RepeatableAttributeCollection<MappingAttribute>>
     */
    private function convertToAttributeInstances(array $annotations): array
    {
        $instances = [];

        foreach ($this->normalize($annotations) as $instance) {
            $attributeName = $instance::class;

            if ($this->isRepeatable($attributeName)) {
                if (! isset($instances[$attributeName])) {
                    $instances[$attributeName] = new RepeatableAttributeCollection();
                }

                $collection = $instances[$attributeName];
                \assert($collection instanceof RepeatableAttributeCollection);
                $collection[] = $instance;
            } else {
                $instances[$attributeName] = $instance;
            }
        }

        return $instances;
    }

    /**
     * Keeps only mapping attributes and converts annotations of Doctrine ORM 2 that have no
     * direct counterpart as attribute in Doctrine ORM 3.
     *
     * @param array<object> $annotations
     *
     * @return list<MappingAttribute>
     */
    private function normalize(array $annotations): array
    {
        $result = [];
        foreach ($annotations as $annotation) {
            if ($annotation instanceof JoinColumns) {
                foreach ($annotation->value as $joinColumn) {
                    if ($joinColumn instanceof JoinColumn) {
                        $result[] = $joinColumn;
                    }
                }

                continue;
            }

            if ($annotation instanceof Table && ($annotation->indexes !== null || $annotation->uniqueConstraints !== null)) {
                foreach ($annotation->indexes ?? [] as $index) {
                    if ($index instanceof Index) {
                        $result[] = $index;
                    }
                }
                foreach ($annotation->uniqueConstraints ?? [] as $uniqueConstraint) {
                    if ($uniqueConstraint instanceof UniqueConstraint) {
                        $result[] = $uniqueConstraint;
                    }
                }
                $result[] = new Table($annotation->name, $annotation->schema, null, null, $annotation->options);

                continue;
            }

            if ($annotation instanceof MappingAttribute) {
                $result[] = $annotation;
            }
        }

        return $result;
    }

    /** @return array<string, string> */
    private function getImports(ReflectionClass $class): array
    {
        $name = $class->getName();
        if (!isset($this->imports[$name])) {
            $this->imports[$name] = array_merge(
                $this->phpParser->parseUseStatements($class),
                [
                    '__NAMESPACE__' => $class->getNamespaceName(),
                    'self' => $name,
                ],
            );
        }

        return $this->imports[$name];
    }

    /** @return array<string, string> */
    private function getMemberImports(ReflectionClass $class, string $member, bool $isProperty): array
    {
        $imports = $this->getImports($class);
        foreach ($class->getTraits() as $trait) {
            $hasMember = $isProperty ? $trait->hasProperty($member) : $trait->hasMethod($member);
            if (!$hasMember) {
                continue;
            }

            $imports = array_merge($imports, $this->phpParser->parseUseStatements($trait));
        }

        return $imports;
    }

    /** @param class-string<MappingAttribute> $attributeClassName */
    private function isRepeatable(string $attributeClassName): bool
    {
        if (isset($this->isRepeatableAttribute[$attributeClassName])) {
            return $this->isRepeatableAttribute[$attributeClassName];
        }

        $reflectionClass = new ReflectionClass($attributeClassName);
        $attributes      = $reflectionClass->getAttributes(Attribute::class);
        $flags           = $attributes !== [] ? $attributes[0]->newInstance()->flags : 0;

        return $this->isRepeatableAttribute[$attributeClassName] = ($flags & Attribute::IS_REPEATABLE) > 0;
    }
}
