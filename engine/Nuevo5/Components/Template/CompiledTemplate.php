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

use Smarty_Internal_Template;
use Smarty_Template_Compiled;

/**
 * Smarty writes a compiled template and then loads the file. If the cache is cleared in between, the template is
 * compiled again instead of ending the request with "Invalid compiled template".
 */
class CompiledTemplate extends Smarty_Template_Compiled
{
    private const ATTEMPTS = 3;

    /**
     * @param Smarty_Internal_Template $_template
     */
    public static function load($_template): self
    {
        $compiled = new self();
        if ($_template->source->handler->hasCompiledHandler) {
            $_template->source->handler->populateCompiledFilepath($compiled, $_template);
        } else {
            $compiled->populateCompiledFilepath($_template);
        }

        return $compiled;
    }

    public function process(Smarty_Internal_Template $_smarty_tpl): void
    {
        parent::process($_smarty_tpl);

        for ($attempt = 1; $attempt < self::ATTEMPTS && $this->isFileGone($_smarty_tpl); ++$attempt) {
            $this->exists = false;
            parent::process($_smarty_tpl);
        }
    }

    private function isFileGone(Smarty_Internal_Template $template): bool
    {
        if ($template->source->handler->recompiled || $template->source->handler->uncompiled) {
            return false;
        }

        return empty($this->unifunc) || !\function_exists($this->unifunc);
    }
}
