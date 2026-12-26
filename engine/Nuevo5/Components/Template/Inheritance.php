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

use Smarty_Internal_Block;
use Smarty_Internal_Runtime_Inheritance;
use Smarty_Internal_Template;

/**
 * Template inheritance of Enlight on top of Smarty 4.
 *
 * In Smarty 3.1, the blocks of an inheritance chain also replaced the blocks of templates that
 * were included in it, even if such an included template extends another template itself
 * (e.g. frontend/listing/header.tpl extends frontend/index/header.tpl and is included by
 * frontend/listing/index.tpl). Themes and plugins rely on this, e.g. the SEO plugin replaces the
 * block "frontend_index_header_meta_description" through frontend/plugins/seo/index.tpl.
 *
 * Smarty 4 starts a new, independent inheritance for such an included template. This class
 * passes the child blocks of the including inheritance on to the new one; they stay the most
 * derived blocks, as with Smarty 3.1.
 */
class Inheritance extends Smarty_Internal_Runtime_Inheritance
{
    /**
     * @param Smarty_Internal_Template $tpl        template object of caller
     * @param bool                     $initChild  if true init for child template
     * @param array<string>            $blockNames outer level block name
     *
     * @return void
     */
    public function init(Smarty_Internal_Template $tpl, $initChild, $blockNames = [])
    {
        if ($initChild && $this->state === 3 && !str_contains((string) $tpl->template_resource, 'extendsall')) {
            $inheritance = new self();
            // The blocks keep their template index; the templates of the new inheritance get
            // higher indexes and are therefore less derived.
            $inheritance->sources = $this->sources;
            $inheritance->tplIndex = $this->tplIndex;
            $inheritance->childRoot = $this->childRoot;
            $tpl->inheritance = $inheritance;
            $inheritance->init($tpl, $initChild, $blockNames);

            return;
        }

        parent::init($tpl, $initChild, $blockNames);
    }

    /**
     * Most blocks are not replaced by any other template. They are rendered directly, without the search for the block
     * to use; the result is the same as in the parent class.
     *
     * @param string   $className
     * @param string   $name
     * @param int|null $tplIndex  index of outer level {block} if nested
     *
     * @return void
     */
    public function instanceBlock(Smarty_Internal_Template $tpl, $className, $name, $tplIndex = null)
    {
        if ($this->state === 1 || isset($this->childRoot[$name])) {
            parent::instanceBlock($tpl, $className, $name, $tplIndex);

            return;
        }

        /** @var Smarty_Internal_Block $block */
        $block = new $className($name, $tplIndex ?? $this->tplIndex);
        if ($block->hide) {
            return;
        }

        $source = $tpl->source;
        $tpl->source = $this->sources[$block->tplIndex];
        $block->callBlock($tpl);
        $tpl->source = $source;
    }
}
