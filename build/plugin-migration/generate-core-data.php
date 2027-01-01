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

/*
 * Generates data files of the plugin migration tool from the source code of nuevo5 and its libraries. The files are
 * only parsed (nikic/php-parser, DOM), nothing is loaded or executed:
 *  - engine/Nuevo5/PluginMigration/Resources/signatures.php: native return types and parameter counts of the methods a
 *    plugin class can override, with the parents of their classes. A plugin class that overrides such a method without
 *    a return type ends with a fatal error (rules "library-return-type" and "library-return-type-manual").
 *  - engine/Nuevo5/PluginMigration/Resources/core-services.php: service IDs of the core (rule
 *    "nuevo5-core-service-override").
 *  - engine/Nuevo5/PluginMigration/Resources/core-entities.php: Doctrine entities of the core without an inheritance type
 *    (rule "orm-entity-extends-entity").
 *
 * Run it again after updating Composer packages and after changing services or signatures of the core:
 * php build/plugin-migration/generate-core-data.php. With --check it only compares; CoreDataTest does that.
 */

use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

/**
 * Packages whose classes and interfaces plugins extend or implement.
 */
const VENDORS = ['symfony', 'doctrine', 'psr', 'monolog', 'league', 'laminas'];
const ENGINE = ['engine/Shopware', 'engine/Library/Enlight', 'engine/Library/Zend'];
const EXCLUDED = '#/(Tests?|tests?|Shopware/Models|Plugins/Community|Plugins/Local|Extension/[A-Za-z]+/(Type|DataMapper|EventListener)|DataCollector|ORM/(Query/(AST|Exec)|Tools/Console|Mapping|Persisters|Cache|Internal)|dbal/src/(Platforms|Schema)|symfony/(type-info|string|mime|property-info|error-handler|dotenv|var-exporter)|ContentTypeBundle/Structs)/#';

$entities = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/engine/Shopware/Models', FilesystemIterator::SKIP_DOTS)) as $file) {
    $code = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
    if (preg_match('/^namespace (\S+);/m', $code, $namespace) && preg_match('/^(?:final )?class (\w+)/m', $code, $class)
        && preg_match('/^(?: \* @|#\[)ORM\\\\Entity\b/m', $code) && !str_contains($code, 'InheritanceType')) {
        $entities[] = $namespace[1] . '\\' . $class[1];
    }
}
sort($entities);

$directories = array_map(static fn (string $directory): string => $root . '/' . $directory, ENGINE);
$lock = json_decode((string) file_get_contents($root . '/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
foreach ($lock['packages'] as $package) {
    $name = (string) $package['name'];
    if (in_array(explode('/', $name)[0], VENDORS, true) && !str_contains($name, 'polyfill') && is_dir($root . '/vendor/' . $name)) {
        $directories[] = $root . '/vendor/' . $name;
    }
}

$typeText = static function (?Node $type) use (&$typeText): string {
    return match (true) {
        $type instanceof Node\NullableType => '?' . $typeText($type->type),
        $type instanceof Node\UnionType => implode('|', array_map($typeText, $type->types)),
        $type instanceof Node\IntersectionType => implode('&', array_map($typeText, $type->types)),
        $type instanceof Node\Name, $type instanceof Node\Identifier => $type->toString(),
        default => '',
    };
};

$parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 3));
$finder = new NodeFinder();
$classes = [];
$services = [];
foreach ($directories as $directory) {
    $paths = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        $paths[] = str_replace('\\', '/', $file->getPathname());
    }
    // Of two files with the same class the last one counts, on every file system the same
    sort($paths, SORT_STRING);
    foreach ($paths as $path) {
        if (preg_match(EXCLUDED, substr($path, strlen($root)))) {
            continue;
        }
        if (str_ends_with($path, '.xml') && str_starts_with($path, $root . '/engine/')) {
            $document = new DOMDocument();
            if (@$document->loadXML((string) file_get_contents($path), LIBXML_NONET) && $document->documentElement?->localName === 'container') {
                foreach ($document->getElementsByTagName('service') as $service) {
                    if ($service->getAttribute('id') !== '') {
                        $services[$service->getAttribute('id')] = true;
                    }
                }
            }
            continue;
        }
        if (!str_ends_with($path, '.php')) {
            continue;
        }
        try {
            $statements = $parser->parse((string) file_get_contents($path)) ?? [];
        } catch (PhpParser\Error) {
            continue;
        }
        $statements = (new NodeTraverser(new NameResolver()))->traverse($statements);
        foreach ($finder->findInstanceOf($statements, Stmt\ClassLike::class) as $class) {
            if (!$class->namespacedName instanceof Node\Name || $class instanceof Stmt\Enum_) {
                continue;
            }
            $name = $class->namespacedName->toString();
            if (str_contains((string) $class->getDocComment()?->getText(), '@internal')) {
                continue;
            }
            $parents = $traits = $methods = [];
            if ($class instanceof Stmt\Class_) {
                $parents = array_merge($class->extends === null ? [] : [$class->extends], $class->implements);
            } elseif ($class instanceof Stmt\Interface_) {
                $parents = $class->extends;
            }
            foreach ($class->getTraitUses() as $use) {
                $traits = array_merge($traits, array_map(static fn (Node\Name $trait): string => $trait->toString(), $use->traits));
            }
            foreach ($class->getMethods() as $method) {
                $type = $typeText($method->returnType);
                if ($type === '' || $method->isPrivate() || ($method->isStatic() && !$class instanceof Stmt\Interface_) || $method->isFinal() || $method->name->toLowerString() === '__construct') {
                    continue;
                }
                $type = preg_replace('/\bself\b/', addcslashes($name, '\\$'), $type);
                $methods[$method->name->toString()] = count($method->params) . ' ' . $type;
            }
            $classes[$name] = [
                'parents' => array_map(static fn (Node\Name $parent): string => $parent->toString(), $parents),
                'traits' => $traits,
                'methods' => $methods,
                'trait' => $class instanceof Stmt\Trait_,
                'final' => $class instanceof Stmt\Class_ && $class->isFinal(),
            ];
        }
    }
}

$methodsOf = static function (string $name) use (&$methodsOf, $classes): array {
    $methods = $classes[$name]['methods'] ?? [];
    foreach ($classes[$name]['traits'] ?? [] as $trait) {
        $methods += $methodsOf($trait);
    }

    return $methods;
};
$ancestorsOf = static function (string $name) use (&$ancestorsOf, $classes): array {
    $ancestors = [];
    foreach ($classes[$name]['parents'] ?? [] as $parent) {
        $ancestors = array_merge($ancestors, [$parent], $ancestorsOf($parent));
    }

    return $ancestors;
};
// Only what differs from the ancestors: the scanner looks a method up in the class and then in its ancestors
$ownMethodsOf = static function (string $name) use ($methodsOf, $ancestorsOf): array {
    $methods = $methodsOf($name);
    foreach (array_reverse($ancestorsOf($name)) as $ancestor) {
        $inherited = $methodsOf($ancestor);
        $methods = array_filter($methods, static fn (string $signature, string $method): bool => ($inherited[$method] ?? null) !== $signature, ARRAY_FILTER_USE_BOTH);
    }

    return $methods;
};
ksort($classes, SORT_STRING | SORT_FLAG_CASE);
ksort($services, SORT_STRING);

$quote = static fn (string $value): string => "'" . str_replace(['\\', "'"], ['\\', "\\'"], $value) . "'";
$parentLines = $methodLines = '';
$needed = static fn (string $name): bool => preg_match('/^(Shopware_Controllers|Enlight_)/', $name) === 1
    || array_filter($ancestorsOf($name), static fn (string $ancestor): bool => $methodsOf($ancestor) !== []) !== [];
foreach ($classes as $name => $class) {
    if ($class['trait']) {
        continue;
    }
    // Final classes: only the type of a receiver may matter, not their methods
    if ($class['parents'] !== [] && !str_ends_with($name, 'Exception') && $needed($name)) {
        $parentLines .= '        ' . $quote($name) . ' => [' . implode(', ', array_map($quote, $class['parents'])) . "],\n";
    }
    $methods = $class['final'] || str_ends_with($name, 'Exception') ? [] : $ownMethodsOf($name);
    if ($methods !== []) {
        ksort($methods);
        $methodLines .= '        ' . $quote($name) . ' => [' . implode(', ', array_map(static fn (string $method, string $signature): string => $quote($method) . ' => ' . $quote($signature), array_keys($methods), $methods)) . "],\n";
    }
}

$header = substr((string) file_get_contents(__FILE__), 0, (int) strpos((string) file_get_contents(__FILE__), 'declare(strict_types=1);'));
$note = "declare(strict_types=1);\n\n/*\n * Generated by build/plugin-migration/generate-core-data.php. Do not edit by hand; run the script again instead.\n%s */\n\n";
$files = [];
$files['signatures.php'] = $header . sprintf($note, " *\n * parents: parent class and interfaces by class; methods: \"<number of parameters> <native return type>\" by class\n * and method (methods a subclass can override).\n") . "return [\n    'parents' => [\n" . $parentLines . "    ],\n    'methods' => [\n" . $methodLines . "    ],\n];\n";
$files['core-services.php'] = $header . sprintf($note, '') . "return [\n    'ids' => [\n" . implode('', array_map(static fn ($id): string => '        ' . $quote((string) $id) . ",\n", array_keys($services))) . "    ],\n];\n";
$files['core-entities.php'] = $header . sprintf($note, '') . "return [\n    'classes' => [\n" . implode('', array_map(static fn (string $class): string => '        ' . $quote($class) . ",\n", $entities)) . "    ],\n];\n";

$target = $root . '/engine/Nuevo5/PluginMigration/Resources/';
if (in_array('--check', $_SERVER['argv'], true)) {
    $old = array_keys(array_filter($files, static fn (string $content, string $file): bool => $content !== @file_get_contents($target . $file), ARRAY_FILTER_USE_BOTH));
    echo $old === [] ? "up to date\n" : 'Out of date: ' . implode(', ', $old) . ". Run php build/plugin-migration/generate-core-data.php\n";
    exit($old === [] ? 0 : 1);
}
foreach ($files as $file => $content) {
    file_put_contents($target . $file, $content);
}
printf("%d classes, %d services, %d entities\n", count($classes), count($services), count($entities));
