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

// Smarty 3.1 defined the constant DS; Smarty 4 no longer does. Kept for plugins, deprecated:
// use DIRECTORY_SEPARATOR.
if (!\defined('DS')) {
    \define('DS', DIRECTORY_SEPARATOR);
}

/**
 * The Enlight_Template_Manager is an extension of smarty to manually set the config in the class constructor.
 *
 * With the Enlight_Template_Manager it is not only possible to overwrite template files,
 * it is also possible to overwrite all the individual blocks within the template.
 *
 * @license    http://enlight.de/license     New BSD License
 */
class Enlight_Template_Manager extends Smarty
{
    /**
     * Constant for the append parameter.
     */
    public const POSITION_APPEND = 'append';

    /**
     * Constant for the prepend parameter.
     */
    public const POSITION_PREPEND = 'prepend';

    /**
     * The name of class used for templates
     *
     * @var string
     */
    public $template_class = 'Enlight_Template_Default';

    /**
     * Engine with the rules for templates that are edited in the backend, and the state of this engine it was made from.
     *
     * Only for \Nuevo5\Components\Template\StoredTemplates.
     *
     * @var array{engine: Enlight_Template_Manager, state: array<int, mixed>}|null
     */
    public ?array $storedTemplates = null;

    /**
     * The same for texts within a page, only for \Nuevo5\Components\Template\StorefrontTexts.
     *
     * @var array{engine: Enlight_Template_Manager, state: array<int, mixed>}|null
     */
    public ?array $storefrontTexts = null;

    /**
     * Set in the engine for texts within a page: the engine of the page, which renders template files.
     */
    public ?Enlight_Template_Manager $shopEngine = null;

    /**
     * @var Enlight_Event_EventManager
     */
    protected $eventManager;

    /**
     * Names of the PHP functions registered as modifiers by registerPhpFunctionsAsModifiers().
     *
     * @var array<string, true>
     */
    private array $phpFunctionModifiers = [];

    /**
     * Class constructor, initializes basic smarty properties:
     * Template, compile, plugin, cache and config directory.
     *
     * @param array|Enlight_Config|null $options
     * @param array                     $backendOptions
     */
    public function __construct($options = null, $backendOptions = [])
    {
        $hasScriptName = isset(Smarty::$global_tpl_vars['SCRIPT_NAME']);
        parent::__construct();
        // The constructor of Smarty 4 assigns $SCRIPT_NAME globally; Enlight never did (views would
        // pass it on, e.g. into JSON responses).
        if (!$hasScriptName) {
            unset(Smarty::$global_tpl_vars['SCRIPT_NAME']);
        }

        if (!isset($backendOptions['cache_file_perm'])) {
            $backendOptions['cache_file_perm'] = 0666 & ~umask();
        }

        if (\is_string($backendOptions['cache_file_perm'])) {
            $backendOptions['cache_file_perm'] = octdec($backendOptions['cache_file_perm']);
        }

        if (!isset($backendOptions['hashed_directory_perm'])) {
            $backendOptions['hashed_directory_perm'] = 0777 & ~umask();
        }

        if (\is_string($backendOptions['hashed_directory_perm'])) {
            $backendOptions['hashed_directory_perm'] = octdec($backendOptions['hashed_directory_perm']);
        }

        // Smarty 4 no longer knows the properties $_file_perms and $_dir_perms; the configured
        // permissions are applied by an own file writer instead.
        $this->ext->_writeFile = new \Nuevo5\Components\Template\WriteFile(
            (int) $backendOptions['cache_file_perm'],
            (int) $backendOptions['hashed_directory_perm']
        );

        // Set default dirs
        $this->setTemplateDir('.' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR)
            ->setCompileDir('.' . DIRECTORY_SEPARATOR . 'templates_c' . DIRECTORY_SEPARATOR)
            ->setPluginsDir([\dirname(__FILE__) . '/Plugins/', SMARTY_PLUGINS_DIR])
            ->setCacheDir('.' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR)
            ->setConfigDir('.' . DIRECTORY_SEPARATOR . 'configs' . DIRECTORY_SEPARATOR);

        $this->debug_tpl = 'file:' . SMARTY_DIR . 'debug.tpl';

        // Resources for the template inheritance of Enlight (extendsTemplate() and extendsBlock())
        $this->registerResource(\Nuevo5\Components\Template\ExtendsChildResource::TYPE, new \Nuevo5\Components\Template\ExtendsChildResource());
        $this->registerResource(\Nuevo5\Components\Template\ExtendsBlockResource::TYPE, new \Nuevo5\Components\Template\ExtendsBlockResource());
        // Templates never come from PHP stream wrappers, see also loadPlugin()
        $this->registerResource(\Nuevo5\Components\Template\RejectedResource::STREAM, new \Nuevo5\Components\Template\RejectedResource());
        $this->ext->_codeFrame = new \Nuevo5\Components\Template\CodeFrame();
        $this->registerFilter(Smarty::FILTER_PRE, [self::class, 'prefilterCompatibility'], 'enlight_compatibility');
        $this->registerFilter(Smarty::FILTER_POST, [self::class, 'postfilterCompatibility'], 'enlight_compatibility');

        $this->setOptions($options);
        $this->setCharset();
    }

    /**
     * Technically smarty security is enabled, if a security policy is set for the template manager instance. The
     * security policy holds a reference to the template manager instance. When cloning the template manager, the
     * reference of the security_policy to the Smarty instance has be updated to the new cloned Smarty instance.
     *
     * Without doing this, every self::fetch() after a directory was added with self::addTemplateDir(), would lead to a
     * SmartyException with message 'directory [...] not allowed by security setting'. This is because
     * the security_policy still holds a reference to the old Smarty instance that does not know this new directories
     * as template sources.
     *
     * The security_policy is also cloned so other instances of the Enlight_Template_Manager do not get affected.
     */
    public function __clone()
    {
        $this->storedTemplates = null;
        $this->storefrontTexts = null;
        if ($this->security_policy !== null) {
            $this->security_policy = clone $this->security_policy;
            if ($this->security_policy instanceof \Shopware\Components\Template\Security) {
                $this->security_policy->smarty = $this;
            }
        }
    }

    /**
     * @param string $charset
     *
     * @return Enlight_Template_Manager
     */
    public function setCharset($charset = null)
    {
        if ($charset !== null) {
            self::$_CHARSET = $charset;
        }
        mb_internal_encoding(self::$_CHARSET);

        return $this;
    }

    /**
     * @param array|Enlight_Config $options
     *
     * @return Enlight_Template_Manager
     */
    public function setOptions($options = null)
    {
        if ($options === null) {
            return $this;
        }

        if ($options instanceof Enlight_Config) {
            $options = $options->toArray();
        }

        foreach ($options as $key => $option) {
            $key = str_replace(' ', '', ucwords(str_replace('_', ' ', $key)));
            $this->{'set' . $key}($option);
        }

        return $this;
    }

    /**
     * Set template directory
     *
     * @param string|array $template_dir directory(s) of template sources
     * @param bool         $isConfig     true for config directories (Smarty::setConfigDir())
     *
     * @return Smarty current Smarty instance for chaining
     */
    public function setTemplateDir($template_dir, $isConfig = false)
    {
        if ($isConfig) {
            return parent::setTemplateDir($template_dir, true);
        }

        $template_dir = (array) $template_dir;

        foreach ($template_dir as $k => $v) {
            $template_dir[$k] = $this->resolveTemplateDir($v, $k);
            if ($template_dir[$k] === false) {
                unset($template_dir[$k]);
            }
        }

        // Filter all directories which includes the new shopware themes
        $themeDirectories = array_filter($template_dir, static function ($themeDir) {
            return (bool) stripos($themeDir, '/Themes/Frontend/');
        });

        // If no shopware theme assigned, we have to use the passed inheritance
        if (empty($themeDirectories)) {
            return parent::setTemplateDir($template_dir);
        }

        /**
         * Select the plugin directories and the bare theme which used
         * as base theme for all extensions
         */
        $pluginDirs = array_diff($template_dir, $themeDirectories);

        $inheritance = $this->buildInheritance($themeDirectories, $pluginDirs);

        $inheritance = $this->unifyDirectories($inheritance);

        return parent::setTemplateDir($inheritance);
    }

    /**
     * Add template directory(s)
     *
     * @param string|string[]  $template_dir directory(s) of template sources
     * @param string           $key          of the array element to assign the template dir to
     * @param string|bool|null $position     self::POSITION_PREPEND or null; Smarty itself calls this
     *                                       method with the boolean $isConfig (Smarty::setTemplateDir(),
     *                                       Smarty::addConfigDir()), which is passed on unchanged
     *
     * @return Smarty current Smarty instance for chaining
     */
    public function addTemplateDir($template_dir, $key = null, $position = null)
    {
        if (\is_bool($position)) {
            return parent::addTemplateDir($template_dir, $key, $position);
        }

        if (\is_array($template_dir)) {
            foreach ($template_dir as $k => $v) {
                $this->addTemplateDir($v, \is_int($k) ? null : $k);
            }

            return $this;
        }
        $_template_dir = $this->getTemplateDir();
        if ($position === self::POSITION_PREPEND) {
            if ($key === null) {
                array_unshift($_template_dir, $template_dir);
            } else {
                $_template_dir = array_merge([$key => $template_dir], $_template_dir);
                $_template_dir[$key] = $template_dir;
            }
        } elseif ($key !== null) {
            $_template_dir[$key] = $template_dir;
        } else {
            $_template_dir[] = $template_dir;
        }
        $this->setTemplateDir($_template_dir);

        return $this;
    }

    /**
     * @param string   $templateDir
     * @param int|null $key
     *
     * @return string|false
     */
    public function resolveTemplateDir($templateDir, $key = null)
    {
        if ($this->eventManager !== null) {
            $templateDir = $this->eventManager->filter(
                __CLASS__ . '_ResolveTemplateDir',
                $templateDir,
                ['subject' => $this, 'key' => $key]
            );
        }

        return Enlight_Loader::isReadable($templateDir);
    }

    /**
     * @param \Enlight_Event_EventManager $eventManager
     *
     * @return Enlight_Template_Manager
     */
    public function setEventManager($eventManager)
    {
        $this->eventManager = $eventManager;

        return $this;
    }

    /**
     * @param string[] $inheritance
     *
     * @return string[]
     */
    public function unifyDirectories($inheritance)
    {
        $inheritance = $this->enforceEndingSlash($inheritance);
        $inheritance = array_map('Enlight_Loader::realpath', $inheritance);
        $inheritance = array_filter($inheritance);
        $inheritance = array_unique($inheritance);

        return $inheritance;
    }

    /**
     * @param string[] $themeDirectories
     * @param string[] $pluginDirs
     *
     * @return string[]
     */
    public function buildInheritance($themeDirectories, $pluginDirs)
    {
        $themeDirectories = $this->unifyDirectories($themeDirectories);

        $before = [];
        $after = [];
        foreach ($themeDirectories as $dir) {
            $file = $dir . '/Theme.php';
            if (!file_exists($file)) {
                continue;
            }
            require_once $file;

            $parts = explode('/', $dir);
            $name = array_pop($parts);

            $class = '\\Shopware\\Themes\\' . $name . '\\Theme';

            /** @var \Shopware\Components\Theme $theme */
            $theme = new $class();

            if ($theme->injectBeforePlugins()) {
                $before[] = $dir;
            } else {
                $after[] = $dir;
            }
        }

        $folders = array_merge($after, $pluginDirs, $before);

        if ($this->eventManager) {
            $folders = $this->eventManager->filter('Enlight_Template_Manager_FilterBuildInheritance', $folders, [
                'themeDirectories' => $themeDirectories,
                'pluginDirectories' => $pluginDirs,
            ]);
        }

        return $folders;
    }

    /**
     * Smarty looks for a plugin with an unknown resource type before it uses the PHP stream wrapper of that name. No
     * wrapper may supply templates, also without a security policy; plugins register an own resource with
     * registerResource().
     *
     * @param string $plugin_name
     * @param bool   $check
     *
     * @throws SmartyException
     *
     * @return string|bool
     */
    public function loadPlugin($plugin_name, $check = true)
    {
        $result = parent::loadPlugin($plugin_name, $check);
        $prefix = 'smarty_resource_';
        if ($result === false && strncasecmp($plugin_name, $prefix, \strlen($prefix)) === 0) {
            $type = strtolower(substr($plugin_name, \strlen($prefix)));
            if (\in_array($type, array_map('strtolower', stream_get_wrappers()), true)) {
                throw \Nuevo5\Components\Template\RejectedResource::exception($type);
            }
        }

        return $result;
    }

    /**
     * Template objects created here may load their source again before rendering, if template
     * directories or the template resource changed in the meantime (see Enlight_Template_Default).
     *
     * @param string                    $template
     * @param mixed|null                $cache_id
     * @param mixed|null                $compile_id
     * @param Smarty_Internal_Data|null $parent
     * @param bool                      $do_clone
     *
     * @return Smarty_Internal_Template
     */
    public function createTemplate($template, $cache_id = null, $compile_id = null, $parent = null, $do_clone = true)
    {
        $tpl = parent::createTemplate($template, $cache_id, $compile_id, $parent, $do_clone);
        if ($tpl instanceof Enlight_Template_Default) {
            $tpl->claimSource();
        }

        return $tpl;
    }

    /**
     * The resource "parent:" resolves relative to the calling template. The same name therefore
     * stands for different templates along an inheritance chain; the template id includes the
     * calling template, so that Smarty does not mistake the next level for a recursive call.
     *
     * @param string     $template_name
     * @param mixed|null $cache_id
     * @param mixed|null $compile_id
     * @param null       $caching       as declared by Smarty (Smarty itself passes an int)
     *
     * @throws SmartyException
     *
     * @return string
     */
    public function _getTemplateId(
        $template_name,
        $cache_id = null,
        $compile_id = null,
        $caching = null,
        ?Smarty_Internal_Template $template = null
    ) {
        $templateId = parent::_getTemplateId($template_name, $cache_id, $compile_id, $caching, $template);

        if ($template !== null
            && strncmp((string) $template_name, 'parent:', 7) === 0
            && $template->parent instanceof Smarty_Internal_Template
        ) {
            $templateId = sha1($templateId . '#' . $template->parent->source->filepath);
        }

        return $templateId;
    }

    /**
     * Registers the PHP functions allowed in templates as modifiers.
     *
     * Smarty 4 reports PHP functions that are used as modifiers or in expressions without being
     * registered as deprecated (Smarty 5 no longer supports them). Functions with a modifier plugin
     * of the same name in the plugin directories (e.g. date, count, strip_tags) are not registered:
     * the modifier keeps calling the plugin, and a call in an expression such as {date('Y')} still
     * calls the PHP function, as with Smarty 3.1 (Smarty 4 reports it as deprecated, except for
     * compiler modifier plugins).
     *
     * @param string[] $functionNames
     *
     * @return Enlight_Template_Manager
     */
    public function registerPhpFunctionsAsModifiers(array $functionNames)
    {
        $modifierPlugins = $this->findModifierPlugins((array) $this->getPluginsDir());

        foreach (array_unique($functionNames) as $name) {
            if (!\is_string($name) || !\function_exists($name)
                || isset($this->registered_plugins[Smarty::PLUGIN_MODIFIER][$name])
            ) {
                continue;
            }
            if (isset($modifierPlugins[strtolower($name)])) {
                continue;
            }
            $this->registered_plugins[Smarty::PLUGIN_MODIFIER][$name] = [$name, true, []];
            $this->phpFunctionModifiers[$name] = true;
        }

        return $this;
    }

    /**
     * Modifier plugins of later added plugin directories replace the modifiers registered by
     * registerPhpFunctionsAsModifiers(), as with Smarty 3.1.
     *
     * @param string|array<string> $plugins_dir
     *
     * @return Smarty current Smarty instance for chaining
     */
    public function addPluginsDir($plugins_dir)
    {
        parent::addPluginsDir($plugins_dir);
        foreach (array_keys($this->findModifierPlugins((array) $plugins_dir)) as $name) {
            foreach (array_keys($this->phpFunctionModifiers) as $modifier) {
                if (strtolower($modifier) === $name) {
                    $this->releasePhpFunctionModifier(Smarty::PLUGIN_MODIFIER, $modifier);
                }
            }
        }

        return $this;
    }

    /**
     * Prefilter that keeps the behaviour of Smarty 3.1 for core templates and themes: Smarty 4
     * drops the line break directly after a comment {* ... *}, Smarty 3.1 kept it (relevant for
     * text mails and product exports). The line break is doubled, so one remains. Comments in
     * {literal} sections are text and stay unchanged.
     *
     * @param string $source template source
     */
    public static function prefilterCompatibility($source, Smarty_Internal_Template $template): string
    {
        $source = (string) $source;
        $left = $template->smarty->left_delimiter;
        $right = $template->smarty->right_delimiter;
        if (!str_contains($source, $left . '*')) {
            return $source;
        }

        $literalStart = $left . 'literal' . $right;
        $literalEnd = $left . '/literal' . $right;
        $commentStart = $left . '*';
        $commentEnd = '*' . $right;

        $result = '';
        $offset = 0;
        $length = \strlen($source);
        while ($offset < $length) {
            $comment = strpos($source, $commentStart, $offset);
            if ($comment === false) {
                break;
            }
            $literal = strpos($source, $literalStart, $offset);
            if ($literal !== false && $literal < $comment) {
                $end = strpos($source, $literalEnd, $literal);
                $end = $end === false ? $length : $end + \strlen($literalEnd);
                $result .= substr($source, $offset, $end - $offset);
                $offset = $end;
                continue;
            }
            $end = strpos($source, $commentEnd, $comment + \strlen($commentStart));
            if ($end === false) {
                break;
            }
            $end += \strlen($commentEnd);
            $result .= substr($source, $offset, $end - $offset);
            if (($source[$end] ?? '') === "\n") {
                $result .= "\n";
            }
            $offset = $end;
        }

        return $result . substr($source, $offset);
    }

    /**
     * Postfilter that keeps the behaviour of Smarty 3.1 for core templates and themes:
     *
     * - Smarty 4 compiles a {block} that is nested in another {block} to a call that passes
     *   "$this->tplIndex". If the inner block is part of a {function} (e.g.
     *   frontend/listing/filter/facet-value-tree.tpl), that code ends up in a plain PHP function
     *   without $this. Without an index, Smarty uses the index of the current template, which
     *   is the template that defines the function.
     * - Smarty 3.1 kept the line break after {include ...} and after the closing tag of a block
     *   plugin ({/snippet}, i.e. {/s}, {/replace}, ...), Smarty 4 drops it, because PHP removes a
     *   line break directly after "?>". The compiled code gets the line break of Smarty 3.1 back.
     *
     * The text of {eval} has the rules of \Nuevo5\Components\Template\StorefrontTexts.
     *
     * @param string $code compiled template code
     */
    public static function postfilterCompatibility($code): string
    {
        $code = (string) preg_replace(
            '/(\$_smarty_tpl->_subTemplateRender\([^\n]*\);\n'
            . '(?:\$_smarty_tpl->assign\([^\n]*ob_get_clean\(\)\);\n)?'
            . '(?:[^\n]*array_pop\(\$_compile_id_save\);[^\n]*\n)?)\?>/',
            "\\1?>\n",
            (string) $code
        );
        $code = (string) preg_replace('/(\$_template = new )[\w\\\\]+(\(\'eval:\'\.)/', '\\1\\\\' . \Nuevo5\Components\Template\EvalTemplate::class . '\\2', $code);

        return str_replace(
            [
                ', $this->tplIndex);',
                "array_pop(\$_smarty_tpl->smarty->_cache['_tag_stack']);?>",
            ],
            [
                ', isset($this) ? $this->tplIndex : null);',
                "array_pop(\$_smarty_tpl->smarty->_cache['_tag_stack']);?>\n",
            ],
            (string) $code
        );
    }

    /**
     * A modifier registered by registerPhpFunctionsAsModifiers() may be replaced by an own
     * plugin of the same name (e.g. sExport registers "htmlentities"), as with Smarty 3.1.
     *
     * @param string            $type
     * @param string            $name
     * @param callable          $callback
     * @param bool              $cacheable
     * @param array<mixed>|null $cache_attr
     *
     * @throws SmartyException
     *
     * @return Smarty_Internal_TemplateBase
     */
    public function registerPlugin($type, $name, $callback, $cacheable = true, $cache_attr = null)
    {
        $this->releasePhpFunctionModifier((string) $type, (string) $name);

        return parent::registerPlugin($type, $name, $callback, $cacheable, $cache_attr);
    }

    /**
     * Removes a modifier registered by registerPhpFunctionsAsModifiers(), so that a plugin of the
     * same name can be registered.
     */
    public function releasePhpFunctionModifier(string $type, string $name): void
    {
        if ($type === Smarty::PLUGIN_MODIFIER && isset($this->phpFunctionModifiers[$name])) {
            unset($this->registered_plugins[Smarty::PLUGIN_MODIFIER][$name], $this->phpFunctionModifiers[$name]);
        }
    }

    /**
     * @param array<string> $directories
     *
     * @return array<string, string> plugin type ("modifier" or "modifiercompiler") by lower case name
     */
    private function findModifierPlugins(array $directories): array
    {
        $plugins = [];
        foreach ($directories as $dir) {
            $dir = rtrim((string) $dir, '/\\') . DIRECTORY_SEPARATOR;
            foreach (glob($dir . 'modifier*.*.php') ?: [] as $file) {
                $parts = explode('.', basename($file));
                if (\count($parts) === 3 && ($parts[0] === 'modifier' || $parts[0] === 'modifiercompiler')) {
                    $plugins[strtolower($parts[1])] = $parts[0];
                }
            }
        }

        return $plugins;
    }

    /**
     * @param string[] $inheritance
     *
     * @return string[]
     */
    private function enforceEndingSlash($inheritance)
    {
        return array_map(function ($dir) {
            $dir = rtrim($dir, '/') . '/';

            return $dir;
        }, $inheritance);
    }
}
