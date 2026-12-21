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

namespace Shopware\Tests\Unit\AdminApi;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;

/**
 * Finds the query parameters an Admin API route reads, by reading the source of its method and of every method
 * the request is passed to (same class, other classes by "use", typed properties, return types of factories).
 *
 * Recognised: $request->query->get('x') and the other getters of the parameter bag, $request->query->all()['x'],
 * an alias "$query = $request->query;", and helpers that take the name as argument, e.g. self::queryInt($request,
 * 'limit', …). Everything the scanner cannot follow is reported as a problem, so that a new way of reading the
 * query fails the test instead of passing unnoticed.
 */
final class QueryParameterScanner
{
    private const READ = 'get|getBoolean|getInt|getString|getAlpha|getAlnum|getDigits|getEnum|filter|has|all';

    /**
     * @var array<string, array{parameters: array<string, true>, dynamic: array<int, true>, problems: list<string>}>
     */
    private array $cache = [];

    /**
     * @return array{parameters: list<string>, problems: list<string>}
     */
    public function scan(string $class, string $method): array
    {
        $result = $this->scanMethod(new ReflectionMethod($class, $method), []);
        $parameters = array_keys($result['parameters']);
        sort($parameters);

        return ['parameters' => $parameters, 'problems' => array_values(array_unique($result['problems']))];
    }

    /**
     * @param list<string> $stack
     *
     * @return array{parameters: array<string, true>, dynamic: array<int, true>, problems: list<string>}
     */
    private function scanMethod(ReflectionMethod $method, array $stack): array
    {
        $key = $method->getDeclaringClass()->getName() . '::' . $method->getName();
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $empty = ['parameters' => [], 'dynamic' => [], 'problems' => []];
        if (\in_array($key, $stack, true)) {
            return $empty;
        }
        $stack[] = $key;

        $requestVariable = null;
        $parameterNames = [];
        foreach ($method->getParameters() as $index => $parameter) {
            $parameterNames[$parameter->getName()] = $index;
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_a($type->getName(), Request::class, true)) {
                $requestVariable = $parameter->getName();
            }
        }
        if ($requestVariable === null) {
            return $this->cache[$key] = $empty;
        }
        if ($method->isAbstract() || $method->getFileName() === false) {
            return $this->cache[$key] = ['parameters' => [], 'dynamic' => [], 'problems' => [$key . ': no source to read']];
        }

        $source = self::source($method);
        $result = $empty;
        $request = '\$' . $requestVariable . '\b';

        // "$query = $request->query;" makes $query an alias of the bag
        $bags = [$request . '\s*->\s*query\b'];
        if (preg_match_all('/(\$\w+)\s*=\s*' . $request . '\s*->\s*query\s*;/', $source, $aliases) > 0) {
            foreach ($aliases[1] as $alias) {
                $bags[] = preg_quote($alias, '/') . '\b';
            }
        }
        $withoutAliases = (string) preg_replace('/(\$\w+)\s*=\s*' . $request . '\s*->\s*query\s*;/', '', $source);

        foreach ($bags as $bag) {
            if (preg_match_all('/' . $bag . '\s*->\s*(?:' . self::READ . ')\(\s*[\'"]([^\'"]+)[\'"]/', $source, $matches) > 0) {
                foreach ($matches[1] as $name) {
                    $result['parameters'][$name] = true;
                }
            }
            if (preg_match_all('/' . $bag . '\s*->\s*all\(\s*\)\s*\[\s*[\'"]([^\'"]+)[\'"]\s*\]/', $source, $matches) > 0) {
                foreach ($matches[1] as $name) {
                    $result['parameters'][$name] = true;
                }
            }
            if (preg_match_all('/' . $bag . '\s*->\s*(?:(?:' . self::READ . ')\(\s*|all\(\s*\)\s*\[\s*)\$(\w+)/', $source, $matches) > 0) {
                foreach ($matches[1] as $variable) {
                    if (isset($parameterNames[$variable])) {
                        $result['dynamic'][$parameterNames[$variable]] = true;
                    } else {
                        $result['problems'][] = $key . ': query parameter with a computed name ($' . $variable . ')';
                    }
                }
            }
            if (preg_match('/' . $bag . '\s*->\s*all\(\s*\)(?!\s*\[)/', $source) === 1) {
                $result['problems'][] = $key . ': reads all query parameters';
            }
            if (preg_match('/' . $bag . '\s*->\s*(?!(?:' . self::READ . ')\()\w+/', $source) === 1) {
                $result['problems'][] = $key . ': unknown use of the query bag';
            }
            if (preg_match('/' . $bag . '(?!\s*->)/', $withoutAliases) === 1) {
                $result['problems'][] = $key . ': the query bag is passed on';
            }
        }
        if (preg_match_all('/' . $request . '\s*->\s*get\(\s*[\'"]([^\'"]+)[\'"]/', $source, $matches) > 0) {
            foreach ($matches[1] as $name) {
                $result['parameters'][$name] = true;
            }
        }
        if (preg_match('/' . $request . '\s*->\s*(?:getQueryString|getUri|getRequestUri|server)\b/', $source) === 1) {
            $result['problems'][] = $key . ': reads the raw query string';
        }

        foreach (self::calls($source) as [$receiver, $name, $arguments]) {
            $passesRequest = false;
            foreach ($arguments as $argument) {
                if (preg_match('/^' . $request . '$/', $argument) === 1) {
                    $passesRequest = true;
                }
            }
            // Functions of PHP (receiver "") do not read the query
            if (!$passesRequest || $receiver === '') {
                continue;
            }
            $target = $this->resolve($method, $source, $receiver, $name);
            if ($target === null) {
                $result['problems'][] = $key . ': cannot follow ' . $receiver . $name . '()';
                continue;
            }
            if (!self::isProjectCode($target)) {
                continue;
            }
            $called = $this->scanMethod($target, $stack);
            $result['parameters'] += $called['parameters'];
            $result['problems'] = array_merge($result['problems'], $called['problems']);
            foreach (array_keys($called['dynamic']) as $index) {
                $argument = $arguments[$index] ?? '';
                if (preg_match('/^[\'"]([A-Za-z0-9_]+)[\'"]$/', $argument, $literal) === 1) {
                    $result['parameters'][$literal[1]] = true;
                } elseif (preg_match('/^\$(\w+)$/', $argument, $variable) === 1 && isset($parameterNames[$variable[1]])) {
                    $result['dynamic'][$parameterNames[$variable[1]]] = true;
                } else {
                    $result['problems'][] = $key . ': query parameter name passed to ' . $name . '() is not a literal';
                }
            }
        }

        return $this->cache[$key] = $result;
    }

    /**
     * Body of the method without comments.
     */
    private static function source(ReflectionMethod $method): string
    {
        $lines = file((string) $method->getFileName()) ?: [];
        $source = implode('', \array_slice($lines, (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));
        $source = (string) preg_replace('#/\*.*?\*/#s', '', $source);

        return (string) preg_replace('#^\s*//.*$#m', '', $source);
    }

    /**
     * Calls in the source: receiver ("$this->", "self::", "Foo::", "$this->prop->", "$var->", "->" after another
     * call, "" for functions), method name and the arguments split at the top level.
     *
     * @return list<array{0: string, 1: string, 2: list<string>}>
     */
    private static function calls(string $source): array
    {
        $calls = [];
        $pattern = '/(\$this->\w+->|\$this->|\$\w+->|(?:self|static|\\\\?[A-Z]\w*(?:\\\\\w+)*)::|->|)(\w+)\s*\(/';
        if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
            return [];
        }
        foreach ($matches as $match) {
            $start = $match[0][1] + \strlen($match[0][0]);
            $depth = 1;
            $arguments = [];
            $current = '';
            $quote = null;
            for ($i = $start, $length = \strlen($source); $i < $length; ++$i) {
                $char = $source[$i];
                if ($quote !== null) {
                    $current .= $char;
                    if ($char === '\\') {
                        $current .= $source[++$i] ?? '';
                    } elseif ($char === $quote) {
                        $quote = null;
                    }
                    continue;
                }
                if ($char === '\'' || $char === '"') {
                    $quote = $char;
                } elseif ($char === '(' || $char === '[' || $char === '{') {
                    ++$depth;
                } elseif ($char === ')' || $char === ']' || $char === '}') {
                    --$depth;
                    if ($depth === 0) {
                        break;
                    }
                } elseif ($char === ',' && $depth === 1) {
                    $arguments[] = trim($current);
                    $current = '';
                    continue;
                }
                $current .= $char;
            }
            if (trim($current) !== '') {
                $arguments[] = trim($current);
            }
            $calls[] = [$match[1][0], $match[2][0], $arguments];
        }

        return $calls;
    }

    private function resolve(ReflectionMethod $caller, string $source, string $receiver, string $name): ?ReflectionMethod
    {
        $class = $caller->getDeclaringClass();
        $targetClass = null;

        if ($receiver === '$this->' || $receiver === 'self::' || $receiver === 'static::') {
            $targetClass = $class->getName();
        } elseif (str_ends_with($receiver, '::')) {
            $targetClass = self::className($class, substr($receiver, 0, -2));
        } elseif (preg_match('/^\$this->(\w+)->$/', $receiver, $property) === 1) {
            $targetClass = self::propertyClass($class, $property[1]);
        } elseif (preg_match('/^\$(\w+)->$/', $receiver, $variable) === 1) {
            $targetClass = $this->variableClass($class, $source, $variable[1]);
        }

        if ($targetClass === null || !class_exists($targetClass) && !interface_exists($targetClass)) {
            return null;
        }
        $reflection = new ReflectionClass($targetClass);

        return $reflection->hasMethod($name) ? $reflection->getMethod($name) : null;
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private static function propertyClass(ReflectionClass $class, string $name): ?string
    {
        if (!$class->hasProperty($name)) {
            return null;
        }
        $type = (new ReflectionProperty($class->getName(), $name))->getType();

        return $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
    }

    /**
     * Class of a local variable from "$var = new Foo(", "$var = self::factory(" or "$var = $this->prop;".
     *
     * @param ReflectionClass<object> $class
     */
    private function variableClass(ReflectionClass $class, string $source, string $variable): ?string
    {
        $assignment = '/\$' . $variable . '\s*=\s*(new\s+([\\\\\w]+)|(self|static|\$this|[\\\\\w]+)(?:::|->)(\w+)(\()?)/';
        if (preg_match($assignment, $source, $match) !== 1) {
            return null;
        }
        if (($match[2] ?? '') !== '') {
            return self::className($class, $match[2]);
        }
        $owner = match ($match[3]) {
            'self', 'static', '$this' => $class->getName(),
            default => self::className($class, $match[3]),
        };
        if (!class_exists($owner)) {
            return null;
        }
        $reflection = new ReflectionClass($owner);
        if (($match[5] ?? '') === '') {
            return self::propertyClass($reflection, $match[4]);
        }
        if (!$reflection->hasMethod($match[4])) {
            return null;
        }
        $type = $reflection->getMethod($match[4])->getReturnType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        return \in_array($type->getName(), ['self', 'static'], true) ? $owner : $type->getName();
    }

    /**
     * Full class name of a name in the source, by the "use" statements and the namespace of the file.
     *
     * @param ReflectionClass<object> $context
     */
    private static function className(ReflectionClass $context, string $name): string
    {
        if ($name[0] === '\\') {
            return ltrim($name, '\\');
        }
        $parts = explode('\\', $name);
        $first = array_shift($parts);
        $file = (string) file_get_contents((string) $context->getFileName());
        if (preg_match_all('/^use\s+([\\\\\w]+)(?:\s+as\s+(\w+))?\s*;/m', $file, $uses, PREG_SET_ORDER) > 0) {
            foreach ($uses as $use) {
                $alias = $use[2] ?? '';
                $short = $alias !== '' ? $alias : substr((string) strrchr('\\' . $use[1], '\\'), 1);
                if ($short === $first) {
                    return implode('\\', array_merge([$use[1]], $parts));
                }
            }
        }

        return ltrim($context->getNamespaceName() . '\\' . $name, '\\');
    }

    /**
     * Code of nuevo5 and its plugins; vendor code does not read the query of an Admin API request.
     */
    private static function isProjectCode(ReflectionMethod $method): bool
    {
        $file = $method->getFileName();

        return $file !== false && !str_contains($file, '/vendor/');
    }
}
