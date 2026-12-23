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
use Nuevo5\Components\Mail\MailTemplateEngine;
use Smarty;

/**
 * Smarty of the shop for previews and test mails, where a text is run that nobody has saved yet: the rules for mail
 * templates (MailTemplateEngine), and settings of the shop only if they belong into mails (MailPreviewSettings).
 */
final class MailPreviewEngine
{
    public static function create(Enlight_Template_Manager $shopEngine, MailPreviewSettings $settings): Enlight_Template_Manager
    {
        $engine = MailTemplateEngine::create($shopEngine);
        $engine->unregisterPlugin(Smarty::PLUGIN_COMPILER, 'config');
        $engine->unregisterPlugin(Smarty::PLUGIN_FUNCTION, 'config');
        $engine->registerPlugin(Smarty::PLUGIN_FUNCTION, 'config', [$settings, 'config']);
        // Compiled header and footer of the shop must not contain the restricted function, and vice versa
        $engine->setCompileId('nuevo5_mail_preview_' . $engine->compile_id);

        return $engine;
    }
}
