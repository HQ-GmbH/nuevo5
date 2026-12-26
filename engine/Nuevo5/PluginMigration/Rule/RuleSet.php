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

namespace Nuevo5\PluginMigration\Rule;

use InvalidArgumentException;

/**
 * All rules of the rule engine, loaded from data files (Resources/rules.php) and validated.
 *
 * Matcher types:
 *  - PHP: method_call, static_call, class_constant, constant, function_call, class_reference, new, class_method,
 *    class_property, class_declaration, closure_argument, docblock, property_fetch, string_literal, implicit_nullable,
 *    return_type (override without the native return type), library_class (class of a library that is not installed),
 *    decimal_column (Doctrine column without precision or scale), attribute_type (type name of a free text field),
 *    null_argument (null for a parameter of a PHP function that does not take it), optional_before_required (default value
 *    without effect), dynamic_property (undeclared property), entity_parent (entity that extends an entity),
 *    csrf_whitelist (writing action without check of the CSRF token),
 *  - Smarty templates: template, script (JavaScript files), inner_block (new block with the content of its parent); XML files: xml, private_service (private service that the plugin reads with get()),
 *  - whole plugin: backend_controller and api_controller (controller without a check of rights), config_plain_secret and
 *    config_unencrypted (access data in config.xml),
 *  - plugin metadata and files: plugin_compatibility, composer_php, encoded_file, parse_error, bundled_smarty.
 */
final class RuleSet
{
    public const MATCHER_TYPES = [
        'method_call', 'static_call', 'class_constant', 'constant', 'function_call', 'class_reference', 'new',
        'class_method', 'class_property', 'class_declaration', 'closure_argument', 'docblock', 'property_fetch',
        'string_literal', 'implicit_nullable', 'return_type', 'library_class', 'decimal_column', 'attribute_type',
        'null_argument', 'optional_before_required', 'dynamic_property', 'entity_parent', 'csrf_whitelist',
        'template', 'script', 'inner_block', 'xml', 'private_service', 'backend_controller',
        'api_controller', 'config_plain_secret', 'config_unencrypted',
        'bundled_smarty', 'plugin_compatibility', 'composer_php', 'encoded_file', 'parse_error',
    ];

    public const PHP_MATCHER_TYPES = [
        'method_call', 'static_call', 'class_constant', 'constant', 'function_call', 'class_reference', 'new',
        'class_method', 'class_property', 'class_declaration', 'closure_argument', 'docblock', 'property_fetch',
        'string_literal', 'implicit_nullable', 'return_type', 'library_class', 'decimal_column', 'attribute_type',
        'null_argument', 'optional_before_required', 'dynamic_property', 'entity_parent', 'csrf_whitelist',
    ];

    /**
     * @var array<string, Rule>
     */
    private array $rules = [];

    /**
     * @param list<Rule> $rules
     */
    public function __construct(array $rules)
    {
        foreach ($rules as $rule) {
            if (isset($this->rules[$rule->id])) {
                throw new InvalidArgumentException(sprintf('Duplicate rule "%s".', $rule->id));
            }
            $this->rules[$rule->id] = $rule;
        }
    }

    /**
     * Loads the rules shipped with nuevo5.
     */
    public static function createDefault(): self
    {
        $directory = __DIR__ . '/../Resources';

        return self::fromArray(
            require $directory . '/rules.php',
            ['php-functions' => require $directory . '/php-functions.php', 'core-services' => require $directory . '/core-services.php', 'core-entities' => require $directory . '/core-entities.php']
        );
    }

    /**
     * @param array<string, array<string, mixed>> $data       rule definitions by identifier
     * @param array<string, array<string, mixed>> $references data sets referenced as "@set:key" in rule definitions
     */
    public static function fromArray(array $data, array $references = []): self
    {
        $rules = [];
        foreach ($data as $id => $definition) {
            $rules[] = self::createRule($id, $definition, $references);
        }

        return new self($rules);
    }

    /**
     * @return array<string, Rule>
     */
    public function all(): array
    {
        return $this->rules;
    }

    public function get(string $id): Rule
    {
        if (!isset($this->rules[$id])) {
            throw new InvalidArgumentException(sprintf('Unknown rule "%s".', $id));
        }

        return $this->rules[$id];
    }

    public function has(string $id): bool
    {
        return isset($this->rules[$id]);
    }

    /**
     * Rules with at least one matcher of the given types, with these matchers only.
     *
     * @param list<string> $types
     *
     * @return list<array{rule: Rule, matcher: array<string, mixed>}>
     */
    public function matchersOfType(array $types): array
    {
        $result = [];
        foreach ($this->rules as $rule) {
            foreach ($rule->matchers as $matcher) {
                if (\in_array($matcher['type'], $types, true)) {
                    $result[] = ['rule' => $rule, 'matcher' => $matcher];
                }
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed>                $definition
     * @param array<string, array<string, mixed>> $references
     */
    private static function createRule(string $id, array $definition, array $references): Rule
    {
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $id)) {
            throw new InvalidArgumentException(sprintf('Invalid rule identifier "%s".', $id));
        }
        foreach (['title', 'step', 'severity', 'outcome', 'anchor', 'hint', 'match'] as $key) {
            if (!isset($definition[$key])) {
                throw new InvalidArgumentException(sprintf('Rule "%s" has no "%s".', $id, $key));
            }
        }
        $outcome = Outcome::tryFrom((string) $definition['outcome']);
        $step = Step::tryFrom((string) $definition['step']);
        $severity = Severity::tryFrom((string) $definition['severity']);
        if ($outcome === null || $step === null || $severity === null) {
            throw new InvalidArgumentException(sprintf('Rule "%s" has an unknown outcome, step or severity.', $id));
        }
        if ($outcome === Outcome::ADAPTABLE) {
            throw new InvalidArgumentException(sprintf('Rule "%s": the outcome "adaptable" follows from a fix and cannot be set.', $id));
        }

        $matchers = [];
        foreach ((array) $definition['match'] as $matcher) {
            if (!\is_array($matcher) || !\in_array($matcher['type'] ?? null, self::MATCHER_TYPES, true)) {
                throw new InvalidArgumentException(sprintf('Rule "%s" has an unknown matcher type.', $id));
            }
            foreach ($matcher as $key => $value) {
                $matcher[$key] = self::resolveReference($value, $references, $id);
            }
            $matchers[] = $matcher;
        }
        if ($matchers === []) {
            throw new InvalidArgumentException(sprintf('Rule "%s" has no matcher.', $id));
        }

        $details = self::resolveReference($definition['details'] ?? [], $references, $id);
        if (!\is_array($details)) {
            throw new InvalidArgumentException(sprintf('Rule "%s": details must be a map.', $id));
        }
        $fix = $definition['fix'] ?? null;
        if ($fix !== null && (!\is_array($fix) || !\is_string($fix['fixer'] ?? null) || $fix['fixer'] === '')) {
            throw new InvalidArgumentException(sprintf('Rule "%s": fix must name a fixer ("fix" => ["fixer" => key]).', $id));
        }

        return new Rule(
            $id,
            (string) $definition['title'],
            $step,
            $severity,
            $outcome,
            (string) $definition['anchor'],
            (string) $definition['hint'],
            $matchers,
            array_map('strval', $details),
            \is_array($fix) ? $fix : null
        );
    }

    /**
     * Replaces "@set:key" by the referenced data.
     *
     * @param array<string, array<string, mixed>> $references
     */
    private static function resolveReference(mixed $value, array $references, string $id): mixed
    {
        if (!\is_string($value) || !str_starts_with($value, '@')) {
            return $value;
        }
        [$set, $key] = explode(':', substr($value, 1), 2) + [1 => ''];
        // Derived keys of the PHP function data: names of deprecated functions, detail text per function.
        $source = $key === 'deprecated' ? 'deprecatedSince' : $key;
        if (!isset($references[$set]) || !\array_key_exists($source, $references[$set]) || !\is_array($references[$set][$source])) {
            throw new InvalidArgumentException(sprintf('Rule "%s" references unknown data "%s".', $id, $value));
        }
        $data = $references[$set][$source];
        if ($key === 'deprecated') {
            return array_map('strval', array_keys($data));
        }
        if ($key === 'deprecatedSince') {
            return array_map(static fn ($version): string => 'veraltet seit PHP ' . $version, $data);
        }

        return $data;
    }
}
