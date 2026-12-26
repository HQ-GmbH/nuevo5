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
use SmartyException;

class Security extends Smarty_Security
{
    /**
     * How long resolved directories are remembered, in seconds; PHP itself remembers resolved paths for longer
     */
    private const REMEMBER_DIRECTORIES = 2;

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

    /**
     * Trusted directories as listed and with resolved links, null: none known yet
     *
     * @var array<string, true>|null
     */
    private ?array $knownDirectories = null;

    /**
     * List of the parent class that $knownDirectories was made from
     *
     * @var array<array-key, mixed>
     */
    private array $knownFrom = [];

    private int $knownUntil = 0;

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

    /**
     * Same check as in the parent class, which resolves all trusted directories again for every template file. Here they
     * are resolved once as long as nothing has changed that the result depends on. The path of the file itself is
     * resolved every time. Only the parent class rejects a file.
     *
     * @param string    $filepath
     * @param bool|null $isConfig
     *
     * @throws SmartyException if the directory is not trusted
     *
     * @return bool
     */
    public function isTrustedResourceDir($filepath, $isConfig = null)
    {
        if ($this->isInKnownDirectory((string) $filepath)) {
            return true;
        }

        $this->knownDirectories = null;
        parent::isTrustedResourceDir($filepath, $isConfig);

        $known = [];
        foreach (array_keys($this->_resource_dir) as $directory) {
            $directory = (string) $directory;
            $known[$directory] = true;
            $resolved = @realpath($directory);
            if ($resolved !== false) {
                $known[rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR] = true;
            }
        }
        $this->knownDirectories = $known;
        $this->knownFrom = $this->_resource_dir;
        $this->knownUntil = time() + self::REMEMBER_DIRECTORIES;

        return true;
    }

    private function isInKnownDirectory(string $filepath): bool
    {
        $smarty = $this->smarty;
        // The parent class updates its list of directories under the same conditions
        if ($this->knownDirectories === null
            || $smarty === null
            || $this->_include_path_status !== $smarty->use_include_path
            || $this->_template_dir !== $smarty->getTemplateDir()
            || $this->_config_dir !== $smarty->getConfigDir()
            || $this->_secure_dir !== $this->secure_dir
            || $this->knownFrom !== $this->_resource_dir
            || time() >= $this->knownUntil
        ) {
            return false;
        }

        $resolved = @realpath($filepath);
        // The parent class takes a backslash for a separator on every system
        if ($resolved === false || (DIRECTORY_SEPARATOR === '/' && str_contains($resolved, '\\'))) {
            return false;
        }

        $directory = \dirname($resolved);
        // The parent class never accepts a file directly in the root directory
        if ($directory === \dirname($directory)) {
            return false;
        }

        $passed = [];
        while (true) {
            $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if (isset($this->knownDirectories[$path])) {
                break;
            }
            $passed[$path] = true;
            $parent = \dirname($directory);
            if ($parent === $directory) {
                return false;
            }
            $directory = $parent;
        }

        if ($passed !== []) {
            // Directories below a trusted one are added to the list, as in the parent class
            $this->_resource_dir = array_merge($this->_resource_dir, $passed);
            $this->knownFrom = $this->_resource_dir;
            $this->knownDirectories += $passed;
        }

        return true;
    }
}
