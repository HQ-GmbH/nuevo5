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

namespace Nuevo5\PluginMigration\Scanner;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Nuevo5\Components\Acl\ActionRules;
use PhpParser\Error;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;

/**
 * Finds classic backend controllers of a plugin that every backend user may call.
 *
 * The shop checks rights only if a resource with the name of the controller exists; without one, even the rules of
 * initAcl() have no effect. Reads the code only. In doubt a controller is not reported: if it checks anything itself or
 * if the names of the resources are only known at runtime.
 *
 * @phpstan-type ControllerClass array{
 *     name: string, file: string, line: int, abstract: bool, parents: list<string>, actions: array<string, bool>,
 *     writes: bool, checks: bool, api: bool, shared: list<Expr|null>
 * }
 */
final class BackendControllers
{
    /**
     * Resources of the shop, which a controller may name in setAclResourceName()
     */
    public const SHOP_RESOURCES = [
        'analytics', 'article', 'articlelist', 'attributes', 'banner', 'benchmark', 'blog', 'canceledorder', 'category', 'config',
        'contenttypemanager', 'customer', 'customerstream', 'datev', 'debug_test', 'emotion', 'form', 'log', 'mail', 'maillog',
        'mediamanager', 'newslettermanager', 'notification', 'order', 'overview', 'partner', 'payment', 'performance',
        'pluginmanager', 'premium', 'productfeed', 'productstream', 'property', 'riskmanagement', 'shipping', 'site', 'snippet',
        'supplier', 'swagupdate', 'systeminfo', 'theme', 'usermanager', 'vote', 'voucher', 'webhooks', 'widgets',
    ];

    private const PREFIX = 'Shopware_Controllers_Backend_';

    private const API_PREFIX = 'Shopware_Controllers_Api_';

    /**
     * Resources of the REST API check the rights of the role; what others do is not known here
     */
    private const API_CHECKS = ['getresource', 'checkprivilege', 'hasprivilege'];

    /**
     * Calls that decide about the access, no matter whether a resource with the name of the controller exists
     */
    private const OWN_CHECKS = ['isallowed', 'denyunlessanyallowed', 'addaclpermissionanyof', 'allowforsignedinusers', 'setnoauth', 'setnoacl'];

    /**
     * The same, but only with the name of a resource: position of the argument
     */
    private const CHECKS_OF_RESOURCE = ['_isallowed' => 1, 'denyunlessallowed' => 1, 'denyunlessmaysave' => 1, 'addaclpermissions' => 2];

    private const ROLE_FIELDS = ['role', 'roleid'];

    private const WRITING_ACTIONS = '/^(?:save|create|update|delete|remove|add|set|insert|edit|import|upload|clear|reset|send|activate|deactivate|enable|disable|install|uninstall|rebuild|start|run|execute|cancel|refund|capture|copy|clone|duplicate|move|change|store|write|sync|generate|book)/i';

    private const WRITING_CALLS = ['persist', 'remove', 'flush', 'insert', 'update', 'delete', 'executestatement', 'executeupdate', 'save', 'send'];

    private const WRITING_FUNCTIONS = ['file_put_contents', 'fwrite', 'unlink', 'rename', 'mkdir', 'rmdir', 'copy', 'move_uploaded_file'];

    private const WRITING_SQL = '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|ALTER|DROP)\s/i';

    /**
     * They only deliver the scripts of an Ext JS module
     */
    private const SCRIPT_ACTIONS = ['index', 'load', 'skeleton', 'extends'];

    /**
     * @var array<string, ControllerClass> by lower-case name
     */
    private array $classes = [];

    /**
     * @var array<string, string> "class::constant" in lower case => text
     */
    private array $constants = [];

    /**
     * @var list<array{class: string, value: Expr|null}> names given to createResource()
     */
    private array $created = [];

    /**
     * @var array<string, true> names of resources
     */
    private array $resources = [];

    /**
     * @var array<string, string> lower-case class => name of the controller from the tag "shopware.controller"
     */
    private array $tagged = [];

    private bool $resourcesUnknown = false;

    private function __construct()
    {
    }

    /**
     * @param array<string, string> $php code by path below the directory of the plugin, without packages of others
     * @param array<string, string> $xml XML files likewise
     *
     * @return list<array{file: string, line: int, name: string}>
     */
    public static function withoutRights(array $php, array $xml): array
    {
        if (preg_grep('/' . self::PREFIX . '|\\\\Controllers\\\\Backend\b|shopware\.controller/i', [...array_values($php), ...array_values($xml)]) === []) {
            return [];
        }
        $check = self::read($php, $xml);

        return $check->resourcesUnknown ? [] : $check->find();
    }

    /**
     * Controllers of the REST API that check no right of the role: every backend user with an API key may call them.
     *
     * @param array<string, string> $php
     * @param array<string, string> $xml
     *
     * @return list<array{file: string, line: int, name: string}>
     */
    public static function apiWithoutRights(array $php, array $xml): array
    {
        return preg_grep('/' . self::API_PREFIX . '|\\\\Controllers\\\\Api\b/i', array_values($php)) === [] ? [] : self::read($php, $xml)->findApi();
    }

    /**
     * The same for a plugin that is installed in this shop, whose resources are known, and its controllers of the REST
     * API that check no right of the role: every backend user with an API key may call them.
     *
     * @param array<string, string> $php
     * @param array<string, string> $xml
     * @param list<string>          $resources names of the resources of the shop
     *
     * @return array{backend: list<array{file: string, line: int, name: string}>, api: list<array{file: string, line: int, name: string}>}
     */
    public static function ofInstalledPlugin(array $php, array $xml, array $resources): array
    {
        if (preg_grep('/' . self::PREFIX . '|' . self::API_PREFIX . '|\\\\Controllers\\\\(?:Backend|Api)\b|shopware\.controller/i', [...array_values($php), ...array_values($xml)]) === []) {
            return ['backend' => [], 'api' => []];
        }
        $check = self::read($php, $xml);
        $check->resources += array_fill_keys($resources, true);

        return ['backend' => $check->find(), 'api' => $check->findApi()];
    }

    /**
     * What the messages recommend as name of the resource.
     */
    public static function resourceName(string $controller): string
    {
        return ActionRules::normalizeName($controller);
    }

    /**
     * @param array<string, string> $php
     * @param array<string, string> $xml
     */
    private static function read(array $php, array $xml): self
    {
        $check = new self();
        foreach ($xml as $file => $content) {
            $check->readXml($file, $content);
        }
        foreach ($php as $file => $code) {
            $check->readPhp($file, $code);
        }
        $check->nameResources();

        return $check;
    }

    /**
     * @return list<array{file: string, line: int, name: string}>
     */
    private function find(): array
    {
        $found = [];
        foreach ($this->classes as $key => $class) {
            $controller = $this->controllerName($key, $class);
            if ($class['abstract'] || $controller === null || isset($this->resources[self::resourceName($controller)]) || self::isCoreController($controller)) {
                continue;
            }
            [$own, $core] = $this->ancestry($key);
            if ($core === [] || array_filter($own, fn (array $ancestor): bool => $ancestor['checks'] || $this->sharesResource($ancestor)) !== []) {
                continue;
            }
            $writes = array_filter($own, static fn (array $ancestor): bool => $ancestor['writes']) !== [] || $this->inheritsWriting($own, $core);
            $actions = array_merge(...array_map(static fn (array $ancestor): array => array_keys(array_filter($ancestor['actions'])), array_values($own)));
            if (self::isExtJs($core)) {
                $actions = array_diff($actions, self::SCRIPT_ACTIONS);
            }
            $reads = $actions !== [] || self::coreController($core) !== null;
            if ($writes || ($reads && stripos($controller, 'widget') === false)) {
                $found[] = ['file' => $class['file'], 'line' => $class['line'], 'name' => $controller];
            }
        }
        usort($found, static fn (array $a, array $b): int => [$a['file'], $a['line']] <=> [$b['file'], $b['line']]);

        return $found;
    }

    /**
     * @return list<array{file: string, line: int, name: string}>
     */
    private function findApi(): array
    {
        $found = [];
        foreach ($this->classes as $key => $class) {
            $name = preg_match('/^(?:' . self::API_PREFIX . '|.*\\\\Controllers\\\\Api\\\\)([^\\\\]+)$/i', $class['name'], $match) === 1 ? $match[1] : null;
            if ($name === null || $class['abstract']) {
                continue;
            }
            [$own, $core] = $this->ancestry($key);
            $isCovered = array_filter($own, static fn (array $ancestor): bool => $ancestor['checks'] || $ancestor['api']) !== [];
            if (!$isCovered && $core === [strtolower(self::API_PREFIX) . 'rest'] && array_filter(array_merge(...array_column($own, 'actions'))) !== []) {
                $found[] = ['file' => $class['file'], 'line' => $class['line'], 'name' => $name];
            }
        }
        usort($found, static fn (array $a, array $b): int => [$a['file'], $a['line']] <=> [$b['file'], $b['line']]);

        return $found;
    }

    /**
     * A resource given to setAclResourceName() only helps if it exists. A name known at runtime only counts as existing.
     *
     * @param ControllerClass $class
     */
    private function sharesResource(array $class): bool
    {
        foreach ($class['shared'] as $value) {
            $name = $this->text($value, $class['name']);
            if ($name === null || isset($this->resources[$name]) || \in_array($name, self::SHOP_RESOURCES, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param ControllerClass $class
     */
    private function controllerName(string $key, array $class): ?string
    {
        if (isset($this->tagged[$key])) {
            return $this->tagged[$key];
        }
        if (stripos($class['name'], self::PREFIX) === 0) {
            return substr($class['name'], \strlen(self::PREFIX));
        }

        return preg_match('/\\\\Controllers\\\\Backend\\\\([^\\\\]+)$/i', $class['name'], $match) === 1 ? $match[1] : null;
    }

    /**
     * The class with its parents and traits: those of the plugin, and the names of the others.
     *
     * @return array{array<string, ControllerClass>, list<string>}
     */
    private function ancestry(string $key): array
    {
        $own = [];
        $core = [];
        $open = [$key];
        while (($current = array_shift($open)) !== null) {
            if (isset($own[$current])) {
                continue;
            }
            if (!isset($this->classes[$current])) {
                $core[] = $current;
                continue;
            }
            $own[$current] = $this->classes[$current];
            array_push($open, ...array_map(strtolower(...), $this->classes[$current]['parents']));
        }
        $core = array_values(array_filter($core, static fn (string $class): bool => str_contains($class, 'controller') && !str_contains($class, 'subscriber')));

        return [$own, $core];
    }

    /**
     * Saving and deleting of the parent class in the core, unless the plugin replaces all of these actions.
     *
     * @param array<string, ControllerClass> $own
     * @param list<string>                   $core
     */
    private function inheritsWriting(array $own, array $core): bool
    {
        $parent = self::coreController($core);
        if ($parent !== 'application') {
            return $parent !== null;
        }
        $actions = array_merge(...array_column($own, 'actions'));

        return array_diff(['create', 'update', 'delete'], array_keys($actions)) !== [];
    }

    /**
     * A parent of the core with actions of its own that read or change data.
     *
     * @param list<string> $core
     */
    private static function coreController(array $core): ?string
    {
        foreach ($core as $class) {
            $name = str_starts_with($class, strtolower(self::PREFIX)) ? substr($class, \strlen(self::PREFIX)) : null;
            if ($name !== null && $name !== 'extjs') {
                return $name;
            }
        }

        return null;
    }

    /**
     * @param list<string> $core
     */
    private static function isExtJs(array $core): bool
    {
        return array_filter($core, static fn (string $class): bool => str_starts_with($class, strtolower(self::PREFIX))) !== [];
    }

    /**
     * The shop registers the resources of its own controllers.
     */
    private static function isCoreController(string $controller): bool
    {
        return preg_match('/^\w+$/', $controller) === 1 && is_file(__DIR__ . '/../../../Shopware/Controllers/Backend/' . $controller . '.php');
    }

    private function readPhp(string $file, string $code): void
    {
        if (preg_match('/\b(?:class|trait)\s/i', $code) !== 1) {
            return;
        }
        try {
            $statements = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 3))->parse($code) ?? [];
        } catch (Error) {
            // A finding of its own
            return;
        }
        $statements = (new NodeTraverser(new NameResolver()))->traverse($statements);
        $finder = new NodeFinder();
        foreach ($finder->findInstanceOf($statements, Stmt\ClassLike::class) as $class) {
            if (($class instanceof Stmt\Class_ || $class instanceof Stmt\Trait_) && $class->namespacedName instanceof Name) {
                $this->readClass($file, $class->namespacedName->toString(), $class, $finder);
            }
        }
        // Resources created without the method of the shop: their names are not known here
        foreach ($finder->findInstanceOf($statements, String_::class) as $text) {
            $this->resourcesUnknown = $this->resourcesUnknown || preg_match('/\bINSERT\b.*\bs_core_acl_resources\b/is', $text->value) === 1 || $text->value === 's_core_acl_resources';
        }
        foreach ($finder->findInstanceOf($statements, Expr\New_::class) as $new) {
            $this->resourcesUnknown = $this->resourcesUnknown || ($new->class instanceof Name && strcasecmp($new->class->toString(), 'Shopware\Models\User\Resource') === 0);
        }
    }

    private function readClass(string $file, string $name, Stmt\Class_|Stmt\Trait_ $class, NodeFinder $finder): void
    {
        // An empty action only switches off the one of the parent class
        $actions = [];
        foreach ($class->getMethods() as $method) {
            if ($method->isPublic() && preg_match('/^(.+)Action$/i', $method->name->name, $match) === 1) {
                $actions[strtolower($match[1])] = ($method->stmts ?? []) !== [];
            }
        }
        $writes = preg_grep(self::WRITING_ACTIONS, array_map(strval(...), array_keys(array_filter($actions)))) !== [];
        $checks = $class->getMethod('getAclResourceName') !== null;
        $api = false;
        $shared = [];
        $parents = $class instanceof Stmt\Class_ && $class->extends instanceof Name ? [$class->extends->toString()] : [];
        foreach ($class->getTraitUses() as $use) {
            foreach ($use->traits as $trait) {
                $parents[] = $trait->toString();
            }
        }
        foreach ($class->getConstants() as $constants) {
            foreach ($constants->consts as $constant) {
                if ($constant->value instanceof String_) {
                    $this->constants[strtolower($name . '::') . $constant->name->name] = $constant->value->value;
                }
            }
        }

        foreach ($finder->findInstanceOf($class->stmts, Expr::class) as $node) {
            if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall || $node instanceof Expr\StaticCall) {
                $method = $node->name instanceof Identifier ? $node->name->toLowerString() : '';
                $checks = $checks || self::isCheck($method, $node->args);
                $api = $api || \in_array($method, self::API_CHECKS, true);
                $writes = $writes || \in_array($method, self::WRITING_CALLS, true);
                $argument = $node->args[0] ?? null;
                $value = $argument instanceof Arg ? $argument->value : null;
                if ($method === 'createresource') {
                    $this->created[] = ['class' => $name, 'value' => $value];
                } elseif ($method === 'setaclresourcename') {
                    $shared[] = $value;
                }
            } elseif ($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch) {
                $checks = $checks || ($node->name instanceof Identifier && \in_array($node->name->toLowerString(), self::ROLE_FIELDS, true));
                $api = $api || ($node->name instanceof Identifier && $node->name->toLowerString() === 'resource');
            } elseif ($node instanceof Expr\FuncCall) {
                $writes = $writes || ($node->name instanceof Name && \in_array(strtolower($node->name->getLast()), self::WRITING_FUNCTIONS, true));
            } elseif ($node instanceof String_ || $node instanceof InterpolatedString) {
                $writes = $writes || preg_match(self::WRITING_SQL, self::startOf($node)) === 1;
            }
        }

        $this->classes[strtolower($name)] = [
            'name' => $name,
            'file' => $file,
            'line' => $class->name?->getStartLine() ?? $class->getStartLine(),
            'abstract' => $class instanceof Stmt\Trait_ || $class->isAbstract(),
            'parents' => $parents,
            'actions' => $actions,
            'writes' => $writes,
            'checks' => $checks,
            'api' => $api,
            'shared' => $shared,
        ];
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    private static function isCheck(string $method, array $arguments): bool
    {
        return \in_array($method, self::OWN_CHECKS, true)
            || (isset(self::CHECKS_OF_RESOURCE[$method]) && \count($arguments) > self::CHECKS_OF_RESOURCE[$method]);
    }

    private static function startOf(String_|InterpolatedString $text): string
    {
        if ($text instanceof String_) {
            return $text->value;
        }
        $first = $text->parts[0] ?? null;

        return $first instanceof InterpolatedStringPart ? $first->value : '';
    }

    private function nameResources(): void
    {
        foreach ($this->created as ['class' => $class, 'value' => $value]) {
            $name = $this->text($value, $class);
            if ($name === null) {
                $this->resourcesUnknown = true;
            } else {
                $this->resources[$name] = true;
            }
        }
    }

    /**
     * A name written in the code, directly or as a constant of the plugin.
     */
    private function text(?Expr $value, string $class): ?string
    {
        if ($value instanceof String_) {
            return $value->value;
        }
        if (!$value instanceof Expr\ClassConstFetch || !$value->class instanceof Name || !$value->name instanceof Identifier) {
            return null;
        }
        $owner = \in_array($value->class->toLowerString(), ['self', 'static'], true) ? $class : $value->class->toString();

        return $this->constants[strtolower($owner . '::') . $value->name->name] ?? null;
    }

    private function readXml(string $file, string $content): void
    {
        $isAcl = preg_match('#(^|/)Resources/acl\.xml$#', $file) === 1;
        if ($content === '' || (!$isAcl && !str_contains($content, 'shopware.controller')) || preg_match('/<!DOCTYPE/i', $content) === 1) {
            return;
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($content, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return;
        }
        $xpath = new DOMXPath($document);
        foreach ($isAcl ? ($xpath->query('/acl/resource') ?: []) : [] as $resource) {
            if ($resource instanceof DOMElement) {
                $this->resources[$resource->getAttribute('name')] = true;
            }
        }
        foreach ($xpath->query('//*[local-name()="service"]/*[local-name()="tag"][@name="shopware.controller"][@module="backend"]') ?: [] as $tag) {
            $service = $tag->parentNode;
            if ($tag instanceof DOMElement && $service instanceof DOMElement && $tag->getAttribute('controller') !== '') {
                $class = $service->getAttribute('class') ?: $service->getAttribute('id');
                $this->tagged[strtolower(ltrim($class, '\\'))] = $tag->getAttribute('controller');
            }
        }
    }
}
