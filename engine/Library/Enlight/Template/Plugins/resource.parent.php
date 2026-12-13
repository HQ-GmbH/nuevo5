<?php
/**
 * Enlight
 *
 * LICENSE
 *
 * This source file is subject to the new BSD license that is bundled
 * with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://enlight.de/license
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@shopware.de so we can send you a copy immediately.
 *
 * @category   Enlight
 * @copyright  Copyright (c) 2011, shopware AG (http://www.shopware.de)
 * @license    http://enlight.de/license     New BSD License
 */

// Modified by the nuevo5 project (HQ GmbH and contributors)
// since 2026-12-13; see CHANGELOG.md and the Git history for details.

/**
 * Resource "parent:": loads the same template from the next template directory after the
 * directory of the calling template, e.g. {extends file="parent:frontend/index/index.tpl"}.
 *
 * For Smarty 4 (nuevo5) the resolution needs no patch of Smarty any more: the resource only
 * overrides buildFilepath() of the file resource. Enlight_Template_Manager::_getTemplateId()
 * keeps the levels of an inheritance chain apart.
 */
class Smarty_Resource_Parent extends Smarty_Internal_Resource_File
{
    /**
     * build template filepath by traversing the template_dir array
     *
     * @param Smarty_Template_Source   $source    source object
     * @param Smarty_Internal_Template $_template template object
     *
     * @throws SmartyException if the template exists in none of the template directories
     *
     * @return string|false fully qualified filepath
     */
    protected function buildFilepath(Smarty_Template_Source $source, ?Smarty_Internal_Template $_template = null)
    {
        $file = $source->name;
        $caller = null;
        if ($_template !== null && $_template->parent instanceof Smarty_Internal_Template) {
            $caller = Enlight_Loader::realpath((string) $_template->parent->source->filepath);
        }

        $found = false;
        $hit = false;
        foreach ($source->smarty->getTemplateDir() as $_directory) {
            $_filePath = Enlight_Loader::realpath($_directory . $file);
            if (!\is_string($_filePath) || !is_file($_filePath)) {
                continue;
            }
            $found = true;
            if ($hit) {
                return $_filePath;
            }
            if ($caller !== null && $caller === $_filePath) {
                $hit = true;
            }
        }

        if (!$found) {
            throw new SmartyException(sprintf('Unknown path %s in file %s', $file, $caller ?: $file));
        }

        if ($hit) {
            // The calling template is the last one with this name; there is no parent.
            return false;
        }

        return parent::buildFilepath($source, $_template);
    }
}
