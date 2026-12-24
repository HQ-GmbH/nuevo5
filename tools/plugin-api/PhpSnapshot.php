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

namespace Nuevo5\Tools\PluginApi;

use Closure;
use DOMDocument;
use DOMNode;
use DOMXPath;
use Nuevo5\PluginSdk\PluginApi;
use PhpParser\ErrorHandler\Throwing;
use PhpParser\Modifiers;
use PhpParser\NameContext;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\PhpDocParser\Ast\NodeTraverser as DocTraverser;
use PHPStan\PhpDocParser\Ast\NodeVisitor\CloningVisitor;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;
use PHPStan\PhpDocParser\Printer\Printer;
use ReflectionClass;
use RuntimeException;

/**
 * Describes the classes with #[PluginApi]: everything a plugin can use or has to implement, without comments and in a
 * fixed order. The source is only parsed, no class is loaded. Members with "@internal" and the protected members of
 * final classes are left out.
 */
final class PhpSnapshot
{
    /**
     * Types of others that public signatures may contain.
     */
    private const FOREIGN = [
        'Symfony\Component\HttpFoundation\Request',
        'Symfony\Component\HttpFoundation\Response',
        'Doctrine\DBAL\Connection',
        'Doctrine\DBAL\Query\QueryBuilder',
        'Enlight_Components_Session_Namespace',
        'Shopware\Models\User\Role',
    ];

    private const TARGETS = ['TARGET_CLASS' => 'class', 'TARGET_METHOD' => 'method', 'TARGET_PROPERTY' => 'property', 'TARGET_PARAMETER' => 'parameter'];

    /**
     * @var array<string, array{node: Stmt\ClassLike, names: NameContext, aliases: array<string, TypeNode>}|null>
     */
    private array $classes = [];

    /**
     * @var array<string, string> type => first place that uses it
     */
    private array $used = [];

    /**
     * @var array<string, TypeNode> type variables (@template) of the method at hand
     */
    private array $templates = [];

    private readonly PhpDocParser $docParser;

    private readonly Lexer $docLexer;

    /**
     * @param Closure(string): ?string $source PHP code of the file of a class, null if it is not part of nuevo5
     */
    public function __construct(private readonly Closure $source)
    {
        $config = new ParserConfig([]);
        $expressions = new ConstExprParser($config);
        $this->docLexer = new Lexer($config);
        $this->docParser = new PhpDocParser($config, new TypeParser($config, $expressions), $expressions);
    }

    /**
     * @param list<string> $names classes to look at; those without the attribute are left out
     *
     * @return array<string, array<string, mixed>>
     */
    public function describe(array $names): array
    {
        $this->used = [];
        sort($names);
        $result = [];
        foreach ($names as $name) {
            if ($this->isPublic($name)) {
                $result[$name] = $this->describeClass($name);
            }
        }

        return $result;
    }

    /**
     * Types in the signatures of the last describe() that a plugin may not rely on.
     *
     * @return array<string, string> type => first place that uses it
     */
    public function internalTypes(): array
    {
        return array_filter($this->used, function (string $type): bool {
            return !\in_array($type, self::FOREIGN, true) && !self::isBuiltIn($type) && !$this->isPublic($type);
        }, \ARRAY_FILTER_USE_KEY);
    }

    /**
     * Checksum of an XML schema that ignores comments, annotations and indentation.
     */
    public static function schema(string $xml): string
    {
        $document = self::document($xml);
        foreach (iterator_to_array((new DOMXPath($document))->query('//comment() | //*[local-name() = "annotation"]') ?: []) as $node) {
            if ($node instanceof DOMNode) {
                $node->parentNode?->removeChild($node);
            }
        }
        // Without the removed nodes the text around them is left
        $document = self::document((string) $document->saveXML());

        return substr(hash('sha256', (string) $document->C14N()), 0, 16);
    }

    private static function document(string $xml): DOMDocument
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        if ($xml === '' || !$document->loadXML($xml, \LIBXML_NONET)) {
            throw new RuntimeException('The XML schema cannot be read.');
        }

        return $document;
    }

    private function isPublic(string $name): bool
    {
        $class = $this->load($name);

        return $class !== null && self::attribute($class['node'], PluginApi::class) !== null;
    }

    private static function isBuiltIn(string $name): bool
    {
        return (class_exists($name, false) || interface_exists($name, false)) && (new ReflectionClass($name))->isInternal();
    }

    /**
     * @return array<string, mixed>
     */
    private function describeClass(string $name): array
    {
        ['node' => $node] = $this->load($name) ?? throw new RuntimeException(sprintf('No source of %s.', $name));
        $result = ['kind' => match (true) {
            $node instanceof Stmt\Interface_ => 'interface',
            $node instanceof Stmt\Enum_ => 'enum' . ($node->scalarType !== null ? ': ' . self::nativeType($node->scalarType) : ''),
            $node instanceof Stmt\Trait_ => 'trait',
            $node instanceof Stmt\Class_ => ($node->isAbstract() ? 'abstract ' : '') . ($node->isFinal() ? 'final ' : '') . ($node->isReadonly() ? 'readonly ' : '') . 'class',
            default => throw new RuntimeException(sprintf('%s is not a class.', $name)),
        }];
        $final = $node instanceof Stmt\Enum_ || ($node instanceof Stmt\Class_ && $node->isFinal());

        $parents = [];
        if ($node instanceof Stmt\Class_ && $node->extends !== null) {
            $result['extends'] = $this->uses($node->extends->toString(), $name);
        }
        $interfaces = match (true) {
            $node instanceof Stmt\Interface_ => $node->extends,
            $node instanceof Stmt\Class_, $node instanceof Stmt\Enum_ => $node->implements,
            default => [],
        };
        foreach ($interfaces as $interface) {
            $parents[] = $this->uses($interface->toString(), $name);
        }
        sort($parents);
        $result += array_filter(['implements' => $parents]);
        // Members of a trait count as well, so it has to be public itself
        $traits = [];
        foreach ($node->getTraitUses() as $use) {
            foreach ($use->traits as $trait) {
                $traits[] = $this->uses($trait->toString(), $name);
            }
        }
        sort($traits);
        $result += array_filter(['uses' => $traits]);
        $attribute = self::attribute($node, 'Attribute');
        if ($attribute !== null) {
            $result['attribute'] = $this->targets($attribute);
        }

        $marker = self::attribute($node, PluginApi::class);
        $withConstructor = $marker === null || (new NodeFinder())->findFirst($marker->args, static fn (Node $value): bool => $value instanceof Expr\ConstFetch && $value->name->toLowerString() === 'false') === null;
        $sections = ['cases' => [], 'constants' => [], 'properties' => [], 'methods' => []];
        foreach ($node->stmts as $member) {
            $doc = $this->doc($member);
            if ($member instanceof Stmt\EnumCase) {
                $sections['cases'][$member->name->toString()] = $member->expr !== null ? $this->value($member->expr, $name) : '';
            }
            $visible = ($member instanceof Stmt\ClassConst || $member instanceof Stmt\Property || $member instanceof Stmt\ClassMethod)
                && self::isVisible($member->flags, $final) && !self::isInternal($doc);
            if ($member instanceof Stmt\ClassMethod && $member->name->toString() === '__construct') {
                $sections['properties'] += $this->promoted($member, $doc, $name, $final);
                $visible = $visible && $withConstructor;
            }
            if (!$visible) {
                continue;
            }
            if ($member instanceof Stmt\ClassConst) {
                foreach ($member->consts as $constant) {
                    $sections['constants'][$constant->name->toString()] = self::visibility($member->flags) . $this->value($constant->value, $name);
                }
            } elseif ($member instanceof Stmt\Property) {
                foreach ($member->props as $property) {
                    $place = $name . '::$' . $property->name->toString();
                    $sections['properties']['$' . $property->name->toString()] = self::modifiers($member->flags)
                        . $this->type($member->type, ($doc?->getVarTagValues()[0] ?? null)?->type, $name, $place)
                        . ($property->default !== null ? ' = ' . $this->value($property->default, $name) : '');
                }
            } elseif ($member instanceof Stmt\ClassMethod) {
                $sections['methods'][$member->name->toString()] = $this->describeMethod($member, $doc, $name);
            }
        }
        foreach ($sections as $section => $members) {
            ksort($members);
            if ($members !== []) {
                $result[$section] = $members;
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function describeMethod(Stmt\ClassMethod $method, ?PhpDocNode $doc, string $class): array
    {
        $place = $class . '::' . $method->name->toString() . '()';
        $result = [];
        $modifiers = trim(self::modifiers($method->flags));
        if ($modifiers !== '') {
            $result['modifiers'] = $modifiers;
        }
        $this->templates = [];
        foreach ($doc?->getTemplateTagValues() ?? [] as $template) {
            $this->templates[$template->name] = new IdentifierTypeNode($template->name);
        }
        $types = self::parameterTypes($doc);
        $parameters = [];
        foreach ($method->params as $parameter) {
            $name = self::parameterName($parameter);
            $parameters[($parameter->byRef ? '&' : '') . ($parameter->variadic ? '...' : '') . $name]
                = $this->type($parameter->type, $types[$name] ?? null, $class, $place)
                . ($parameter->default !== null ? ' = ' . $this->value($parameter->default, $class) : '');
        }
        if ($parameters !== []) {
            $result['parameters'] = $parameters;
        }
        if ($method->returnType !== null || $doc?->getReturnTagValues()) {
            $result['return'] = $this->type($method->returnType, ($doc?->getReturnTagValues()[0] ?? null)?->type, $class, $place);
        }
        $this->templates = [];

        return $result;
    }

    /**
     * Properties in the parameters of the constructor; they are public even if the constructor is not.
     *
     * @return array<string, string>
     */
    private function promoted(Stmt\ClassMethod $constructor, ?PhpDocNode $doc, string $class, bool $final): array
    {
        $types = self::parameterTypes($doc);
        $properties = [];
        foreach ($constructor->params as $parameter) {
            if ($parameter->flags !== 0 && self::isVisible($parameter->flags, $final)) {
                $name = self::parameterName($parameter);
                $properties[$name] = self::modifiers($parameter->flags) . $this->type($parameter->type, $types[$name] ?? null, $class, $class . '::' . $name);
            }
        }

        return $properties;
    }

    /**
     * Native type and, if it says more, the one of the comment: "array: list<string>".
     */
    private function type(?Node $native, ?TypeNode $documented, string $class, string $place): string
    {
        $text = $native !== null ? self::nativeType($native) : 'mixed';
        if ($native !== null) {
            foreach ((new NodeFinder())->findInstanceOf([$native], Node\Name::class) as $name) {
                $this->uses($name->toString(), $place);
            }
        }
        if ($documented === null) {
            return $text;
        }
        $documented = (new Printer())->print($this->resolve($documented, $class, $place));
        $plain = str_starts_with($text, '?') ? [substr($text, 1) . '|null', 'null|' . substr($text, 1)] : [$text];

        return \in_array($documented, [$text, ...$plain], true) ? $text : $text . ': ' . $documented;
    }

    private static function nativeType(Node $type): string
    {
        return match (true) {
            $type instanceof Node\NullableType => '?' . self::nativeType($type->type),
            $type instanceof Node\UnionType => implode('|', array_map(self::nativeType(...), $type->types)),
            $type instanceof Node\IntersectionType => implode('&', array_map(self::nativeType(...), $type->types)),
            $type instanceof Node\Name, $type instanceof Node\Identifier => $type->toString(),
            default => throw new RuntimeException('Unknown kind of type.'),
        };
    }

    /**
     * Type of a comment with full class names and with the types named by @phpstan-type and @phpstan-import-type.
     */
    private function resolve(TypeNode $type, string $class, string $place): TypeNode
    {
        $loaded = $this->load($class);
        if ($loaded === null) {
            return $type;
        }
        $visitor = new DocTypeVisitor(
            $this->templates + $loaded['aliases'],
            static fn (string $name): string => $loaded['names']->getResolvedClassName(str_starts_with($name, '\\') ? new Node\Name\FullyQualified(substr($name, 1)) : new Node\Name($name))->toString(),
        );
        // On a copy: the type of a parameter that is a property as well is needed twice
        [$result] = (new DocTraverser([new CloningVisitor()]))->traverse([$type]);
        [$result] = (new DocTraverser([$visitor]))->traverse([$result]);
        foreach ($visitor->classes as $name) {
            $this->uses($name, $place);
        }

        return $result instanceof TypeNode ? $result : $type;
    }

    private function uses(string $type, string $place): string
    {
        if (!\in_array(strtolower($type), ['self', 'static', 'parent'], true)) {
            $this->used[$type] ??= $place;
        }

        return $type;
    }

    /**
     * Value as PHP code; constants of classes are replaced by their value, because that is what a plugin gets.
     */
    private function value(Expr $value, string $class): string
    {
        if ($value instanceof Expr\Array_) {
            $items = [];
            foreach ($value->items as $item) {
                $items[] = ($item->key !== null ? $this->value($item->key, $class) . ' => ' : '') . $this->value($item->value, $class);
            }

            return '[' . implode(', ', $items) . ']';
        }
        if ($value instanceof Expr\ClassConstFetch && $value->class instanceof Node\Name && $value->name instanceof Node\Identifier) {
            $owner = \in_array($value->class->toString(), ['self', 'static'], true) ? $class : $value->class->toString();
            $constant = $value->name->toString();
            foreach (($this->load($owner)['node'] ?? null)?->getConstants() ?? [] as $statement) {
                foreach ($statement->consts as $candidate) {
                    if ($candidate->name->toString() === $constant) {
                        return $this->value($candidate->value, $owner);
                    }
                }
            }

            return $owner . '::' . $constant;
        }

        return (new Standard())->prettyPrintExpr($value);
    }

    /**
     * @return array{node: Stmt\ClassLike, names: NameContext, aliases: array<string, TypeNode>}|null
     */
    private function load(string $name): ?array
    {
        if (\array_key_exists($name, $this->classes)) {
            return $this->classes[$name];
        }
        $this->classes[$name] = null;
        $code = ($this->source)($name);
        if ($code === null) {
            return null;
        }
        $resolver = new NameResolver(new Throwing());
        $statements = (new NodeTraverser($resolver))->traverse(
            (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 3))->parse($code) ?? []
        );
        $node = (new NodeFinder())->findFirst($statements, static fn (Node $node): bool => $node instanceof Stmt\ClassLike && $node->namespacedName?->toString() === $name);
        if (!$node instanceof Stmt\ClassLike) {
            return null;
        }
        $this->classes[$name] = ['node' => $node, 'names' => $resolver->getNameContext(), 'aliases' => []];
        $aliases = [];
        $doc = $this->doc($node);
        foreach ($doc?->getTypeAliasTagValues() ?? [] as $alias) {
            $aliases[$alias->alias] = $this->resolve($alias->type, $name, $name);
        }
        foreach ($doc?->getTypeAliasImportTagValues() ?? [] as $import) {
            $from = $this->load($resolver->getNameContext()->getResolvedClassName(new Node\Name((string) $import->importedFrom))->toString());
            if (isset($from['aliases'][$import->importedAlias])) {
                $aliases[$import->importedAs ?? $import->importedAlias] = $from['aliases'][$import->importedAlias];
            }
        }

        return $this->classes[$name] = ['node' => $node, 'names' => $resolver->getNameContext(), 'aliases' => $aliases];
    }

    private function doc(Node $node): ?PhpDocNode
    {
        $comment = $node->getDocComment();

        return $comment === null ? null : $this->docParser->parse(new TokenIterator($this->docLexer->tokenize($comment->getText())));
    }

    private static function isInternal(?PhpDocNode $doc): bool
    {
        return $doc !== null && $doc->getTagsByName('@internal') !== [];
    }

    /**
     * @return array<string, TypeNode>
     */
    private static function parameterTypes(?PhpDocNode $doc): array
    {
        $types = [];
        foreach ($doc?->getParamTagValues() ?? [] as $tag) {
            $types[$tag->parameterName] = $tag->type;
        }

        return $types;
    }

    private static function parameterName(Node\Param $parameter): string
    {
        return $parameter->var instanceof Expr\Variable && \is_string($parameter->var->name) ? '$' . $parameter->var->name : '$';
    }

    private static function isVisible(int $flags, bool $final): bool
    {
        return ($flags & Modifiers::PRIVATE) === 0 && (!$final || ($flags & Modifiers::PROTECTED) === 0);
    }

    private static function visibility(int $flags): string
    {
        return ($flags & Modifiers::PROTECTED) !== 0 ? 'protected ' : '';
    }

    private static function modifiers(int $flags): string
    {
        $modifiers = self::visibility($flags);
        foreach ([Modifiers::ABSTRACT => 'abstract ', Modifiers::FINAL => 'final ', Modifiers::STATIC => 'static ', Modifiers::READONLY => 'readonly '] as $flag => $text) {
            $modifiers .= ($flags & $flag) !== 0 ? $text : '';
        }

        return $modifiers;
    }

    private static function attribute(Stmt\ClassLike $node, string $name): ?Node\Attribute
    {
        foreach ($node->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($attribute->name->toString() === $name) {
                    return $attribute;
                }
            }
        }

        return null;
    }

    /**
     * What an attribute may stand at, e.g. "method".
     */
    private function targets(Node\Attribute $attribute): string
    {
        $targets = [];
        foreach ((new NodeFinder())->findInstanceOf($attribute->args, Node\Identifier::class) as $constant) {
            $targets[] = self::TARGETS[$constant->toString()] ?? strtolower($constant->toString());
        }

        return $targets === [] ? 'all' : implode('|', $targets);
    }
}
