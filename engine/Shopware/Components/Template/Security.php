<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Template;

use Smarty;
use Smarty_Security;

class Security extends Smarty_Security
{
    /**
     * Smarty instance of the policy; Smarty 4 sets it as a dynamic property.
     *
     * @var Smarty|null null only after \Nuevo5\Components\Mail\MailTemplateEngine::release()
     */
    public $smarty;

    /**
     * Exceptions for mail templates, see \Nuevo5\Components\Mail\MailTemplateEngine: PHP functions
     *
     * @var array<array-key, mixed>
     */
    public array $mail_functions = [];

    /**
     * Exceptions for mail templates: classes whose static members may be used
     *
     * @var array<array-key, mixed>
     */
    public array $mail_static_classes = [];

    /**
     * Exceptions for mail templates: PHP constants
     *
     * @var array<array-key, mixed>
     */
    public array $mail_constants = [];

    /**
     * Exceptions for mail templates: names of secret settings that {config} and $sConfig may return
     *
     * @var array<array-key, mixed>
     */
    public array $mail_settings = [];

    /**
     * Exceptions for texts within a page, see \Nuevo5\Components\Template\StorefrontTexts: tags, e.g. "action"
     *
     * @var array<array-key, mixed>
     */
    public array $storefront_tags = [];

    /**
     * false: texts within a page have no rules of their own
     */
    public bool $storefront_rules = true;

    /**
     * Whether the engine is the one for texts within a page, set by \Nuevo5\Components\Template\StorefrontTexts
     */
    public bool $storefront = false;

    /**
     * Whether the engine has the rules for mail templates, set by \Nuevo5\Components\Mail\MailTemplateEngine
     */
    public bool $restricted = false;

    public function __construct(Smarty $smarty, $config = [])
    {
        if (\is_array($config)) {
            foreach ($config as $key => $value) {
                if ($key === 'storefront_rules') {
                    $value = (bool) $value;
                }
                if (property_exists($this, $key)) {
                    $this->$key = $value;
                }
            }
        }

        $this->restricted = false;
        $this->storefront = false;

        parent::__construct($smarty);
    }
}
