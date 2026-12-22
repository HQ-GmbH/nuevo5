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

namespace Nuevo5\AdminApi\MailTemplate;

use Enlight_Template_Manager;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionUnionType;
use RuntimeException;
use Shopware\Components\Template\Security;
use Smarty;

/**
 * Smarty of the shop for previews and test mails: the security policy of the core, and stricter, because here a text
 * is run that nobody has saved yet. Not available: PHP functions that call other functions, static classes but
 * DateTime, constants, and tags that run controllers or read files and addresses.
 */
final class MailPreviewEngine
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

    public static function create(Enlight_Template_Manager $shopEngine, MailPreviewSettings $settings): Enlight_Template_Manager
    {
        // The clone has its own policy, plugins and compile id; the engine of the shop stays as it is
        $engine = clone $shopEngine;
        $policy = $engine->security_policy;
        if (!$policy instanceof Security || $policy === $shopEngine->security_policy) {
            throw new RuntimeException('The template engine has no security policy.');
        }
        $policy->php_functions = self::allowed((array) $policy->php_functions);
        $policy->php_modifiers = self::allowed((array) $policy->php_modifiers);
        $policy->static_classes = ['DateTime'];
        $policy->allow_constants = false;
        $policy->allow_super_globals = false;
        $policy->disabled_tags = array_values(array_unique([...(array) $policy->disabled_tags, ...self::FORBIDDEN_TAGS]));
        $policy->disabled_special_smarty_vars = array_values(array_unique([
            ...(array) $policy->disabled_special_smarty_vars, 'template_object', 'config', 'const', 'cookies', 'env', 'server', 'session',
        ]));

        // Smarty runs registered functions as modifiers without asking the policy
        foreach (array_keys($engine->registered_plugins[Smarty::PLUGIN_MODIFIER] ?? []) as $name) {
            if (self::isForbidden((string) $name)) {
                $engine->releasePhpFunctionModifier(Smarty::PLUGIN_MODIFIER, (string) $name);
            }
        }

        $engine->unregisterPlugin(Smarty::PLUGIN_COMPILER, 'config');
        $engine->unregisterPlugin(Smarty::PLUGIN_FUNCTION, 'config');
        $engine->registerPlugin(Smarty::PLUGIN_FUNCTION, 'config', [$settings, 'config']);
        // Compiled header and footer of the shop must not contain the restricted function, and vice versa
        $engine->setCompileId('nuevo5_mail_preview_' . $shopEngine->compile_id);

        return $engine;
    }

    /**
     * @param array<array-key, mixed> $functions
     *
     * @return non-empty-list<string>
     */
    private static function allowed(array $functions): array
    {
        $allowed = [];
        foreach ($functions as $name) {
            if (\is_string($name) && !self::isForbidden($name)) {
                $allowed[] = $name;
            }
        }

        // An empty list would allow every function
        return $allowed !== [] ? $allowed : ['count'];
    }

    private static function isForbidden(string $name): bool
    {
        if (\in_array(strtolower($name), self::FORBIDDEN_FUNCTIONS, true)) {
            return true;
        }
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
}
