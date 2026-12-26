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
 * The Enlight_Template_Default class is an extension of Smarty_Internal_Template to extend the
 * template via smarty blocks.
 *
 * The Enlight_Template_Default extends the Smarty_Internal_Template with a scoping for properties and to
 * extends the template via smarty blocks. With Enlight it is possible to overwrite or extends smarty blocks from
 * multiple plugins.
 *
 * @category   Enlight
 *
 * @copyright  Copyright (c) 2011, shopware AG (http://www.shopware.de)
 * @license    http://enlight.de/license     New BSD License
 */
class Enlight_Template_Default extends Smarty_Internal_Template
{
    /**
     * Constant to overwrite smarty blocks.
     */
    public const BLOCK_REPLACE = 'replace';

    /**
     * Constant to add a content before the smarty block
     */
    public const BLOCK_APPEND = 'append';

    /**
     * Constant to add a content after the smarty block
     */
    public const BLOCK_PREPEND = 'prepend';

    /**
     * Names of the blocks added with extendsBlock(), see \Nuevo5\Components\Template\ExtendsBlockResource.
     *
     * @var list<string>
     */
    private array $extendedBlocks = [];

    /**
     * Object id of the template object that owns the loaded source, see claimSource().
     */
    private ?int $sourceOwner = null;

    /**
     * Template resource, added blocks and template directories at the time the source was loaded.
     */
    private ?string $loadedSourceKey = null;

    /**
     * @param string                    $template_resource template resource string
     * @param Smarty                    $smarty            Smarty instance
     * @param Smarty_Internal_Data|null $_parent           back pointer to parent object with variables or null
     * @param mixed                     $_cache_id         cache   id or null
     * @param mixed                     $_compile_id       compile id or null
     * @param bool|int|null             $_caching          use caching?
     * @param int|null                  $_cache_lifetime   cache life-time in seconds
     * @param bool                      $_isConfig
     *
     * @throws SmartyException
     */
    public function __construct(
        $template_resource,
        Smarty $smarty,
        ?Smarty_Internal_Data $_parent = null,
        $_cache_id = null,
        $_compile_id = null,
        $_caching = null,
        $_cache_lifetime = null,
        $_isConfig = false
    ) {
        parent::__construct($template_resource, $smarty, $_parent, $_cache_id, $_compile_id, $_caching, $_cache_lifetime, $_isConfig);
        $this->loadedSourceKey = $this->getSourceKey();
    }

    /**
     * Assigns a smarty variable.
     *
     * @param array|string $tpl_var the template variable name(s)
     * @param mixed|null   $value   the value to assign
     * @param bool         $nocache if true any output of this variable will be not cached
     * @param int|null     $scope   the scope the variable will have  (local,parent or root)
     *
     * @return Enlight_Template_Default
     */
    public function assign($tpl_var, $value = null, $nocache = false, $scope = null)
    {
        if ($scope === null || $scope === Smarty::SCOPE_LOCAL) {
            parent::assign($tpl_var, $value, $nocache);
        } elseif ($scope === Smarty::SCOPE_ROOT) {
            $this->smarty->assign($tpl_var, $value, $nocache);
        } elseif ($scope === Smarty::SCOPE_GLOBAL) {
            $this->smarty->assignGlobal($tpl_var, $value, $nocache);
        } elseif ($scope == Smarty::SCOPE_PARENT) {
            if ($this->parent !== null) {
                $this->parent->assign($tpl_var, $value, $nocache);
            } else {
                parent::assign($tpl_var, $value, $nocache);
            }
        }

        return $this;
    }

    /**
     * Clears the given assigned template variable.
     *
     * @param string|array|null $tpl_var the template variable(s) to clear
     * @param int               $scope
     *
     * @return Enlight_Template_Default instance for chaining
     */
    public function clearAssign($tpl_var, $scope = null)
    {
        if ($tpl_var === null) {
            $function = 'clearAllAssign';
        } else {
            $function = 'clearAssign';
        }

        if ($scope === null || $scope === Smarty::SCOPE_LOCAL) {
            parent::$function($tpl_var);
        } elseif ($scope === Smarty::SCOPE_ROOT) {
            parent::$function($tpl_var);
            $this->smarty->$function($tpl_var);
        } elseif ($scope == Smarty::SCOPE_PARENT) {
            parent::$function($tpl_var);
            $this->parent->$function($tpl_var);
        } elseif ($scope === Smarty::SCOPE_GLOBAL) {
            if ($tpl_var === null) {
                Smarty::$global_tpl_vars[$tpl_var] = [];
            } else {
                unset(Smarty::$global_tpl_vars[$tpl_var]);
            }
        }

        return $this;
    }

    /**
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
        $smarty = $this->_getSmartyObj();
        if ($smarty instanceof Enlight_Template_Manager) {
            $smarty->releasePhpFunctionModifier((string) $type, (string) $name);
        }

        return parent::registerPlugin($type, $name, $callback, $cacheable, $cache_attr);
    }

    /**
     * Uses the template inheritance of Enlight, see \Nuevo5\Components\Template\Inheritance.
     *
     * @return void
     */
    public function _loadInheritance()
    {
        if (!$this->inheritance instanceof Smarty_Internal_Runtime_Inheritance) {
            $this->inheritance = new \Nuevo5\Components\Template\Inheritance();
        }
    }

    /**
     * Extends a template block by name.
     *
     * Smarty 4 resolves the template inheritance at runtime. The block is therefore added as its
     * own small template "{block name=... append|prepend}...{/block}" at the end of the
     * inheritance chain (resource "extendsblock", see \Nuevo5\Components\Template\ExtendsBlockResource),
     * i.e. it extends the block of all templates, as before.
     *
     * @param string      $spec    name of the block
     * @param string      $content template source of the block
     * @param string|null $mode    self::BLOCK_REPLACE, self::BLOCK_APPEND or self::BLOCK_PREPEND
     *
     * @return void
     */
    public function extendsBlock($spec, $content, $mode = self::BLOCK_REPLACE)
    {
        if ($mode !== self::BLOCK_APPEND && $mode !== self::BLOCK_PREPEND) {
            $mode = self::BLOCK_REPLACE;
        }
        $left = $this->smarty->left_delimiter;
        $right = $this->smarty->right_delimiter;

        $source = $left . 'block name=' . var_export((string) $spec, true)
            . ($mode === self::BLOCK_REPLACE ? '' : ' ' . $mode) . $right
            . $content
            . $left . '/block' . $right;

        $this->extendedBlocks[] = \Nuevo5\Components\Template\ExtendsBlockResource::register($source);
        $this->claimSource();
    }

    /**
     * This function extends the whole template file.
     *
     * @param string $templateName
     *
     * @return void
     */
    public function extendsTemplate($templateName)
    {
        $this->template_resource .= '|' . $templateName;
        $this->claimSource();
    }

    /**
     * Marks this template object as owner of its source: before rendering, the source is loaded
     * again if the template resource, the blocks added with extendsBlock() or the template
     * directories changed since it was loaded. Smarty 3.1 loaded the source only when rendering;
     * Smarty 4 loads it in the constructor of the template object.
     *
     * Copies of the template object that Smarty creates for sub-templates keep their own source.
     *
     * @return void
     */
    public function claimSource()
    {
        $this->sourceOwner = spl_object_id($this);
        if ($this->loadedSourceKey === null) {
            $this->loadedSourceKey = $this->getSourceKey();
        }
    }

    /**
     * Loads the source again if it is out of date, see claimSource().
     *
     * @throws SmartyException
     *
     * @return void
     */
    public function refreshSource()
    {
        if ($this->sourceOwner !== spl_object_id($this)) {
            return;
        }
        $key = $this->getSourceKey();
        if ($key === $this->loadedSourceKey) {
            return;
        }

        $templateResource = $this->template_resource;
        foreach ($this->extendedBlocks as $name) {
            $this->template_resource .= '|' . \Nuevo5\Components\Template\ExtendsBlockResource::TYPE . ':' . $name;
        }
        try {
            $this->source = Smarty_Template_Source::load($this);
            $this->templateId = $this->smarty->_getTemplateId(
                $this->template_resource,
                $this->cache_id,
                $this->compile_id
            );
        } finally {
            $this->template_resource = $templateResource;
        }
        unset($this->compiled, $this->cached);
        $this->loadedSourceKey = $key;
    }

    /**
     * @param bool      $no_output_filter if true do not run output filter
     * @param bool|null $display          true: display, false: fetch null: sub-template
     *
     * @throws Exception
     * @throws SmartyException
     *
     * @return string
     */
    public function render($no_output_filter = true, $display = null)
    {
        $this->refreshSource();

        return parent::render($no_output_filter, $display);
    }

    /**
     * Texts that are edited in the backend have their own rules, see \Nuevo5\Components\Template\StorefrontTexts.
     *
     * @param string                    $template       the resource handle of the template file
     * @param mixed                     $cache_id       cache id to be used with this template
     * @param mixed                     $compile_id     compile id to be used with this template
     * @param int                       $caching        cache mode
     * @param int                       $cache_lifetime life time of cache data
     * @param array<string, mixed>|null $data           passed parameter template variables
     * @param int                       $scope          scope in which {include} should execute
     * @param bool                      $forceTplCache  cache template object
     * @param string|null               $uid            file dependency uid
     * @param string|null               $content_func   function name
     *
     * @return void
     */
    public function _subTemplateRender(
        $template,
        $cache_id,
        $compile_id,
        $caching,
        $cache_lifetime,
        $data,
        $scope,
        $forceTplCache,
        $uid = null,
        $content_func = null
    ) {
        // The first conditions spare most pages the class
        if ($uid !== null
            || $this->smarty instanceof Enlight_Template_Manager && $this->smarty->shopEngine === null && !preg_match('~^(?:snippet:)*(?:string|eval):~', (string) $template)
            || !\Nuevo5\Components\Template\StorefrontTexts::concerns($this->smarty, (string) $template)
        ) {
            parent::_subTemplateRender($template, $cache_id, $compile_id, $caching, $cache_lifetime, (array) $data, $scope, $forceTplCache, $uid, $content_func);

            return;
        }

        \Nuevo5\Components\Template\StorefrontTexts::include(
            $this,
            (string) $template,
            (array) $data,
            function (string $resource, array $variables) use ($cache_id, $caching, $cache_lifetime, $scope, $forceTplCache): void {
                // The engine is replaced meanwhile
                parent::_subTemplateRender($resource, $cache_id, $this->smarty->compile_id, $caching, $cache_lifetime, $variables, $scope, $forceTplCache);
            }
        );
    }

    /**
     * nuevo5: survives clearing the cache at the same time.
     *
     * @param bool $force
     *
     * @return void
     */
    public function loadCompiled($force = false)
    {
        if ($force || !isset($this->compiled)) {
            $this->compiled = \Nuevo5\Components\Template\CompiledTemplate::load($this);
        }
    }

    /**
     * Sets the cache id.
     *
     * @param string|array<string>|null $cacheId
     *
     * @return Enlight_Template_Default
     */
    public function setCacheId($cacheId = null)
    {
        if (\is_array($cacheId)) {
            $cacheId = implode('|', $cacheId);
        }
        $this->cache_id = (string) $cacheId;

        return $this;
    }

    /**
     * Extends the cache id.
     *
     * @param null $cacheId
     *
     * @return Enlight_Template_Default
     */
    public function addCacheId($cacheId)
    {
        if (\is_array($cacheId)) {
            $cacheId = implode('|', $cacheId);
        } else {
            $cacheId = (string) $cacheId;
        }
        if ($this->cache_id === null) {
            $this->cache_id = $cacheId;
        } else {
            $this->cache_id .= '|' . $cacheId;
        }

        return $this;
    }

    /**
     * Returns the instance of the Enlight_Template_Manager
     *
     * @return Enlight_Template_Manager
     */
    public function Engine()
    {
        return $this->smarty;
    }

    /**
     * Returns the instance of the Enlight_Template_Default
     *
     * @return Enlight_Template_Default
     */
    public function Template()
    {
        return $this;
    }

    private function getSourceKey(): string
    {
        return $this->template_resource . '|' . implode('|', $this->extendedBlocks)
            . '#' . implode('#', (array) $this->smarty->getTemplateDir());
    }
}
