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

namespace Nuevo5\Components\Mail;

use Closure;
use Enlight_Template_Manager;
use Nuevo5\Components\Config\SecretSettingNames;
use Nuevo5\Components\Template\TemplateSettings;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionUnionType;
use Shopware\Components\Template\Security;
use Shopware_Components_Config;
use Smarty;
use Smarty_Internal_TemplateCompilerBase;

/**
 * Smarty of the shop with the rules for mail templates, which are edited in the backend: the security policy of the
 * core without PHP functions that call other functions, without static classes nobody registered for templates, without
 * constants of the shop and without tags that run controllers or read files and addresses. Secret settings are empty
 * (docs/backend/mail-templates.md, "Erlaubte Befehle"). Other stored templates have the same rules, see
 * \Nuevo5\Components\Template\StoredTemplates.
 *
 * Exceptions of a shop: "template_security" in config.php, keys "mail_functions", "mail_static_classes",
 * "mail_constants" and "mail_settings". Plugins register what their templates need (registerPlugin(), registerClass()).
 */
final class MailTemplateEngine
{
    /**
     * Functions besides those with a parameter of the type "callable"
     */
    private const FORBIDDEN_FUNCTIONS = [
        'array_diff_uassoc', 'array_diff_ukey', 'array_intersect_uassoc', 'array_intersect_ukey',
        'array_udiff', 'array_udiff_assoc', 'array_udiff_uassoc', 'array_uintersect', 'array_uintersect_assoc', 'array_uintersect_uassoc',
        'constant', 'filter_input', 'filter_input_array', 'filter_has_var', 'filter_var', 'filter_var_array',
        'get_browser', 'iconv_set_encoding', 'parse_str', 'php_strip_whitespace', 'print_r', 'unserialize', 'var_dump',
    ];

    private const FORBIDDEN_TAGS = [
        'action', 'compileJavascript', 'compileLess', 'config_load', 'debug', 'fetch', 'fetchContent', 'html_image', 'include_php', 'insert', 'php',
    ];

    private const FORBIDDEN_VARIABLES = [
        'template_object', 'config', 'const', 'cookies', 'env', 'get', 'post', 'request', 'server', 'session',
    ];

    /**
     * Extensions whose constants are options for functions, e.g. ENT_QUOTES or JSON_PRETTY_PRINT
     */
    private const CONSTANTS_OF = ['ctype', 'date', 'iconv', 'json', 'mbstring', 'pcre', 'standard'];

    /**
     * @var array<string, bool> by lower case name of the function
     */
    private static array $forbidden = [];

    /**
     * @var list<string>|null
     */
    private static ?array $constants = null;

    public static function create(Enlight_Template_Manager $shopEngine): Enlight_Template_Manager
    {
        self::forgetTags();
        // The clone has its own policy, plugins and compile id; the engine of the shop stays as it is
        $engine = clone $shopEngine;
        $policy = $engine->security_policy;
        if (!$policy instanceof Security || $policy === $shopEngine->security_policy) {
            // Switched off or replaced: mail templates get the lists of the core
            $policy = new Security($engine);
            $policy->php_functions = $policy->php_modifiers = self::defaultFunctions();
        }
        $engine->security_policy = $policy;

        $exceptions = array_values(array_filter($policy->mail_functions, \is_string(...)));
        $policy->php_functions = self::allowed($policy->php_functions, $exceptions);
        $policy->php_modifiers = self::allowed($policy->php_modifiers, $exceptions);
        $policy->static_classes = array_values(array_unique([
            'DateTime',
            ...array_map(strval(...), array_keys($engine->registered_classes)),
            ...array_filter((array) $policy->static_classes, \is_string(...)),
            ...array_filter($policy->mail_static_classes, \is_string(...)),
        ]));
        $policy->allow_constants = false;
        $policy->trusted_constants = [
            ...self::harmlessConstants(),
            ...array_map(strtolower(...), array_filter($policy->mail_constants, \is_string(...))),
        ];
        $policy->allow_super_globals = false;
        $policy->disabled_tags = array_values(array_unique([...(array) $policy->disabled_tags, ...self::FORBIDDEN_TAGS]));
        $policy->disabled_special_smarty_vars = array_values(array_unique([...(array) $policy->disabled_special_smarty_vars, ...self::FORBIDDEN_VARIABLES]));

        // Smarty runs registered functions as modifiers without asking the policy
        foreach (array_keys($engine->registered_plugins[Smarty::PLUGIN_MODIFIER] ?? []) as $name) {
            if (!\in_array($name, $exceptions, true) && self::isForbidden((string) $name)) {
                $engine->releasePhpFunctionModifier(Smarty::PLUGIN_MODIFIER, (string) $name);
            }
        }

        $policy->restricted = true;
        // An engine with these rules may have its own settings, as the preview of mails
        if (!self::isRestricted($shopEngine)) {
            $settings = new TemplateSettings(static fn (): Shopware_Components_Config => Shopware()->Config(), self::secrets($policy));
            $engine->unregisterPlugin(Smarty::PLUGIN_COMPILER, 'config');
            $engine->unregisterPlugin(Smarty::PLUGIN_FUNCTION, 'config');
            $engine->registerPlugin(Smarty::PLUGIN_COMPILER, 'config', [$settings, 'compile']);
        }

        // Files compiled with other rules must not be used, neither those of the shop nor those of other exceptions
        $rules = [$policy->php_functions, $policy->php_modifiers, $policy->static_classes, $policy->trusted_constants, $policy->disabled_tags, 'settings'];
        $engine->setCompileId('nuevo5_mail_' . substr(sha1((string) json_encode($rules)), 0, 12) . '_' . $shopEngine->compile_id);

        return $engine;
    }

    /**
     * Whether the engine has the rules for mail templates.
     */
    public static function isRestricted(Smarty $engine): bool
    {
        return $engine->security_policy instanceof Security && $engine->security_policy->restricted;
    }

    /**
     * The settings of the shop for the variables of a template.
     */
    public static function settings(Shopware_Components_Config $config, ?Smarty $engine = null): TemplateSettings
    {
        return new TemplateSettings(static fn (): Shopware_Components_Config => $config, self::secrets($engine?->security_policy));
    }

    /**
     * Whether a setting is secret and no exception of the shop.
     */
    public static function isSecretSetting(Smarty $engine, string $name): bool
    {
        return self::secrets($engine->security_policy)($name);
    }

    /**
     * Smarty asks the policy only when it needs the class of a tag for the first time in a process.
     */
    public static function forgetTags(): void
    {
        foreach (self::FORBIDDEN_TAGS as $tag) {
            unset(Smarty_Internal_TemplateCompilerBase::$_tag_objects[$tag]);
        }
    }

    /**
     * Frees an engine that is no longer needed. The engine and its policy refer to each other, so PHP would keep them
     * until its next collection of cycles; when many mails are sent, that is hundreds of megabytes. Nothing can be
     * compiled with the engine afterwards. A template has an engine of its own ($template->smarty).
     */
    public static function release(Smarty $engine): void
    {
        if ($engine->security_policy instanceof Security) {
            $engine->security_policy->smarty = null;
        }
    }

    /**
     * @return Closure(string): bool whether the setting is secret; "form::name" for a setting of a form
     */
    private static function secrets(mixed $policy): Closure
    {
        $allowed = $policy instanceof Security ? array_map(SecretSettingNames::normalize(...), array_filter($policy->mail_settings, \is_string(...))) : [];

        return static fn (string $name): bool => !\in_array(SecretSettingNames::normalize($name), $allowed, true)
            && Shopware()->Container()->get(SecretSettingNames::class)->contains($name);
    }

    /**
     * @param array<array-key, mixed>|null $functions  null: none, empty: every function (as Smarty reads its lists)
     * @param list<string>                 $exceptions
     *
     * @return non-empty-list<string>
     */
    private static function allowed(?array $functions, array $exceptions): array
    {
        if ($functions === []) {
            $functions = self::defaultFunctions();
        }
        $allowed = $exceptions;
        foreach ($functions ?? [] as $name) {
            if (\is_string($name) && !self::isForbidden($name)) {
                $allowed[] = $name;
            }
        }

        // An empty list would allow every function
        return $allowed !== [] ? array_values(array_unique($allowed)) : ['count'];
    }

    private static function isForbidden(string $name): bool
    {
        return self::$forbidden[strtolower($name)] ??= \in_array(strtolower($name), self::FORBIDDEN_FUNCTIONS, true) || self::takesFunctions($name);
    }

    private static function takesFunctions(string $name): bool
    {
        if (!\function_exists($name)) {
            return false;
        }
        foreach ((new ReflectionFunction($name))->getParameters() as $parameter) {
            $type = $parameter->getType();
            foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $single) {
                if ($single instanceof ReflectionNamedType && $single->getName() === 'callable') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<string> lower case, as Smarty compares them
     */
    private static function harmlessConstants(): array
    {
        if (self::$constants === null) {
            $defined = array_intersect_key(get_defined_constants(true), array_flip(self::CONSTANTS_OF));
            $names = array_merge(['TRUE', 'FALSE', 'NULL', 'PHP_EOL', 'PHP_INT_MAX'], ...array_values(array_map(array_keys(...), $defined)));
            self::$constants = array_map(strtolower(...), $names);
        }

        return self::$constants;
    }

    /**
     * @return list<string>
     */
    private static function defaultFunctions(): array
    {
        return array_values(require __DIR__ . '/../../../Shopware/Configs/smarty_functions.php');
    }
}
