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

use Enlight_Template_Default;
use Enlight_Template_Manager;
use Smarty;
use Smarty_Internal_Data;

/**
 * Template of the tag {eval}, set by Enlight_Template_Manager::postfilterCompatibility(): the text has the rules of
 * StorefrontTexts.
 */
class EvalTemplate extends Enlight_Template_Default
{
    /**
     * @param string $template_resource
     */
    public function __construct($template_resource, Smarty $smarty, ?Smarty_Internal_Data $_parent = null)
    {
        $settings = [];
        if ($smarty instanceof Enlight_Template_Manager && StorefrontTexts::hasRules($smarty)) {
            $smarty = StorefrontTexts::engine($smarty);
            $template_resource = 'eval:' . StorefrontTexts::cleaned($smarty, substr($template_resource, 5));
            $settings = StorefrontTexts::protectedSettings($_parent, $smarty);
        }
        parent::__construct($template_resource, $smarty, $_parent, null, $smarty->compile_id);
        $this->assign($settings);
    }
}
