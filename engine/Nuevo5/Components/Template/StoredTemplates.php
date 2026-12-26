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

namespace Nuevo5\Components\Template;

use Enlight_Template_Manager;
use Nuevo5\Components\Mail\MailTemplateEngine;
use Shopware_Components_Config;
use Smarty_Internal_Data;
use Smarty_Internal_Template;
use Smarty_Security;

/**
 * Runs templates that are edited in the backend outside of mails (documents, product exports, SEO addresses, messages)
 * with the rules for mail templates (MailTemplateEngine). Variables, plugins and directories are those of the given
 * engine, also if they are added later.
 */
final class StoredTemplates
{
    /**
     * @param Smarty_Internal_Data|array<string, mixed>|null $data variables besides those of the engine, as in Smarty::fetch()
     */
    public static function fetch(Enlight_Template_Manager $engine, string $text, Smarty_Internal_Data|array|null $data = null): string
    {
        return (string) self::createTemplate($engine, $text, $data)->fetch();
    }

    /**
     * @param Smarty_Internal_Data|array<string, mixed>|null $data
     */
    public static function createTemplate(Enlight_Template_Manager $engine, string $text, Smarty_Internal_Data|array|null $data = null): Smarty_Internal_Template
    {
        $template = self::engine($engine)->createTemplate('string:' . $text, null, null, $data instanceof Smarty_Internal_Data ? $data : $engine, false);
        \assert($template instanceof Smarty_Internal_Template);
        if (\is_array($data)) {
            $template->assign($data);
        }
        self::protectSettings($template);

        return $template;
    }

    /**
     * The engine that runs the texts; the given one if it has the rules already, as in previews.
     */
    public static function engine(Enlight_Template_Manager $engine): Enlight_Template_Manager
    {
        MailTemplateEngine::forgetTags();
        if (MailTemplateEngine::isRestricted($engine)) {
            return $engine;
        }
        $state = self::state($engine);
        if ($engine->storedTemplates === null || $engine->storedTemplates['state'] !== $state) {
            $engine->storedTemplates = ['engine' => MailTemplateEngine::create($engine), 'state' => $state];
        }

        return $engine->storedTemplates['engine'];
    }

    /**
     * What an engine with the rules is made from: it has to be made again if this changes.
     *
     * @return array<int, mixed>
     */
    public static function state(Enlight_Template_Manager $engine): array
    {
        $policy = $engine->security_policy;

        return [
            $engine->registered_plugins,
            $engine->registered_classes,
            $engine->registered_objects,
            $engine->registered_filters,
            $engine->registered_resources,
            $engine->getTemplateDir(),
            $engine->getPluginsDir(),
            $engine->getCompileDir(),
            $engine->compile_id,
            $engine->caching,
            $policy instanceof Smarty_Security ? array_diff_key(get_object_vars($policy), ['smarty' => true]) : [],
        ];
    }

    /**
     * Replaces the settings of the shop in the variables of the template and of its parents.
     */
    private static function protectSettings(Smarty_Internal_Template $template): void
    {
        $seen = [];
        for ($data = $template; $data instanceof Smarty_Internal_Data; $data = $data->parent) {
            foreach ($data->tpl_vars as $name => $variable) {
                if (isset($seen[$name])) {
                    continue;
                }
                $seen[$name] = true;
                $value = $variable->value;
                if ($value instanceof Shopware_Components_Config) {
                    $template->assign($name, MailTemplateEngine::settings($value, $template->smarty));
                }
            }
        }
    }
}
