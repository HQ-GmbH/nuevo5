<?php

declare(strict_types=1);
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
 * Enlight resource to compile snippets.
 *
 * The Enlight_Components_Snippet_Resource is a template resource with the ability to process snippets.
 *
 * nuevo5 (Smarty 4): the snippet tags {s}, {se} and {namespace} are replaced by a prefilter
 * (prefilter()) when a template is compiled, for every template resource except "eval". The
 * resource itself loads a single template like the resource "file"; several templates joined
 * with "|" (Enlight_Template_Default::extendsTemplate()) form an inheritance chain like the
 * resource "extends", whose further templates are loaded with the resource "extendschild".
 *
 * @category   Enlight
 *
 * @copyright  Copyright (c) 2011, shopware AG (http://www.shopware.de)
 * @license    http://enlight.de/license     New BSD License
 */
class Enlight_Components_Snippet_Resource extends Smarty_Internal_Resource_Extends
{
    /**
     * Name of the snippet prefilter at the Smarty instance.
     */
    public const PREFILTER_NAME = 'enlight_snippet';

    /**
     * @var Enlight_Components_Snippet_Manager Snippet manager which has to be set in the constructor
     */
    protected $snippetManager;

    /**
     * @var bool The config options provided in the global config.php file
     */
    protected $showSnippetPlaceholder;

    /**
     * Class constructor, sets snippet manager
     *
     * @param bool $showSnippetPlaceholder
     */
    public function __construct(Enlight_Components_Snippet_Manager $snippetManager, $showSnippetPlaceholder = false)
    {
        $this->snippetManager = $snippetManager;
        $this->showSnippetPlaceholder = $showSnippetPlaceholder;
    }

    /**
     * populate Source Object with meta data from Resource
     *
     * @param Smarty_Template_Source   $source    source object
     * @param Smarty_Internal_Template $_template template object
     *
     * @throws SmartyException
     *
     * @return void
     */
    public function populate(Smarty_Template_Source $source, ?Smarty_Internal_Template $_template = null)
    {
        $smarty = $source->smarty;
        $this->registerOn($smarty);

        $components = explode('|', (string) $source->name);
        if (\count($components) === 1) {
            // A single template: the source becomes the source of the underlying resource
            // (usually "file"), so Smarty compiles and caches it like that resource.
            $inner = $this->loadComponent($smarty, $this->withType($components[0], 'file'), $_template);
            foreach (get_object_vars($inner) as $property => $value) {
                $source->$property = $value;
            }

            return;
        }

        $smarty->getTemplateDir();
        $uid = '';
        $sources = [];
        $exists = true;
        $component = null;
        foreach ($components as $index => $name) {
            $type = $index === 0 ? 'file' : \Nuevo5\Components\Template\ExtendsChildResource::TYPE;
            $component = $this->loadComponent($smarty, $this->withType($name, $type), null);
            if ($component->type === 'php') {
                throw new SmartyException("Resource type {$component->type} cannot be used with the extends resource type");
            }
            $sources[(string) $component->uid] = $component;
            $uid .= $component->filepath;
            $exists = $exists && $component->exists;
        }
        $source->components = $sources;
        $source->filepath = $component->filepath;
        $source->uid = sha1($uid . $smarty->_joined_template_dir);
        $source->exists = $exists;
        $source->timestamp = $component->timestamp;
    }

    /**
     * Registers the snippet block, the snippet modifier, the snippet prefilter and the
     * resources of the Enlight template inheritance at the given Smarty instance.
     */
    public function registerOn(Smarty $smarty): void
    {
        if (!isset($smarty->registered_plugins[Smarty::PLUGIN_BLOCK]['snippet'])) {
            $smarty->registerPlugin(Smarty::PLUGIN_BLOCK, 'snippet', [__CLASS__, 'compileSnippetBlock']);
        }
        if (!isset($smarty->registered_plugins[Smarty::PLUGIN_MODIFIER]['snippet'])) {
            $smarty->registerPlugin(Smarty::PLUGIN_MODIFIER, 'snippet', [$this, 'compileSnippetModifier']);
        }
        if (!isset($smarty->registered_filters[Smarty::FILTER_PRE][self::PREFILTER_NAME])) {
            $smarty->registerFilter(Smarty::FILTER_PRE, [$this, 'prefilter'], self::PREFILTER_NAME);
        }
        if (!isset($smarty->registered_resources[\Nuevo5\Components\Template\ExtendsChildResource::TYPE])) {
            $smarty->registerResource(\Nuevo5\Components\Template\ExtendsChildResource::TYPE, new \Nuevo5\Components\Template\ExtendsChildResource());
        }
        if (!isset($smarty->registered_resources[\Nuevo5\Components\Template\ExtendsBlockResource::TYPE])) {
            $smarty->registerResource(\Nuevo5\Components\Template\ExtendsBlockResource::TYPE, new \Nuevo5\Components\Template\ExtendsBlockResource());
        }
    }

    /**
     * Prefilter: replaces the snippet tags of a template before it is compiled.
     *
     * Templates that extend another template through extendsTemplate() or extendsBlock() only
     * contribute their blocks, as with Smarty 3.1; their {extends} tags are removed.
     *
     * @throws SmartyException
     * @throws Enlight_Exception
     */
    public function prefilter(string $content, Smarty_Internal_Template $template): string
    {
        $source = $template->source;
        if ($source->type === 'eval') {
            return $content;
        }

        if ($source->type === \Nuevo5\Components\Template\ExtendsChildResource::TYPE
            || $source->type === \Nuevo5\Components\Template\ExtendsBlockResource::TYPE
        ) {
            $left = preg_quote($source->smarty->left_delimiter, '!');
            $right = preg_quote($source->smarty->right_delimiter, '!');
            $content = (string) preg_replace("!{$left}extends\s.*?{$right}!s", '', $content);
        }

        $content = $this->replaceSnippets($content, $source);
        $this->snippetManager->write();

        return $content;
    }

    /**
     * Compiles the given snippet block if the content parameter is filled.
     *
     * @param array<string, mixed> $params
     * @param string|null          $content
     *
     * @return string
     */
    public static function compileSnippetBlock($params, $content, ?Smarty_Internal_TemplateBase $template = null)
    {
        if ($content === null) {
            return '';
        }

        if (!empty($params['tag']) && !empty($params['namespace'])) {
            if (!empty($params['class'])) {
                $params['class'] .= ' ' . str_replace('/', '_', $params['namespace']);
            } else {
                $params['class'] = str_replace('/', '_', $params['namespace']);
            }
        }

        if (!empty($params['tag'])) {
            $params['tag'] = strtolower($params['tag']);

            $attr = '';
            foreach ($params as $key => $param) {
                if (\in_array($key, ['name', 'tag', 'assign', 'name', 'namespace', 'default', 'force'])) {
                    continue;
                }
                $attr .= ' ' . $key . '="' . htmlentities($param, ENT_COMPAT, mb_internal_encoding(), false) . '"';
            }

            $content = htmlentities($content, ENT_COMPAT, mb_internal_encoding(), false);
            $content = "<{$params['tag']}$attr>" . $content . "</{$params['tag']}>";
        }

        if (isset($params['assign'])) {
            if ($template !== null) {
                $template->assign($params['assign'], $content);
            }

            return '';
        }

        return $content;
    }

    /**
     * Compiles the snippet modifier
     *
     * @param string                                           $content
     * @param string|null                                      $name
     * @param string|Enlight_Components_Snippet_Namespace|null $namespace
     * @param bool                                             $force
     *
     * @return string
     */
    public function compileSnippetModifier($content, $name = null, $namespace = null, $force = false)
    {
        if (\is_string($namespace)) {
            $namespace = $this->snippetManager->getNamespace($namespace);
        } elseif (!$namespace instanceof Enlight_Config) {
            return $content;
        }

        $name = $name ?? $content;
        $result = $namespace->get($name);

        if ($result === null || $force) {
            $namespace->set($name, $content)->write();
        } else {
            $content = $result;
        }

        return $content;
    }

    /**
     * Returns the snippet content of the passed smarty template source instance.
     *
     * @throws SmartyException
     * @throws Enlight_Exception
     *
     * @return string
     */
    public function getSnippetContent(Smarty_Template_Source $source)
    {
        $source->content = $this->replaceSnippets((string) $source->getContent(), $source);

        return $source->content;
    }

    /**
     * Returns the snippet namespace class for the given smarty template source.
     *
     * @throws Enlight_Exception
     *
     * @return string|null
     */
    public function getSnippetNamespace(Smarty_Template_Source $source)
    {
        $content = (string) $source->getContent();
        $namespace = $this->extractSnippetNamespace($content, $source);
        $source->content = $content;

        return $namespace;
    }

    /**
     * Replaces the snippet tags {s}, {se} and {namespace} in the given template source.
     *
     * @throws SmartyException
     * @throws Enlight_Exception
     */
    public function replaceSnippets(string $content, Smarty_Template_Source $source): string
    {
        $_rdl = preg_quote($source->smarty->right_delimiter);
        $_ldl = preg_quote($source->smarty->left_delimiter);

        $_block_namespace = $this->extractSnippetNamespace($content, $source);

        $pattern = "!{$_ldl}s(e?)(\s.+?)?{$_rdl}(.*?){$_ldl}/se?{$_rdl}!msi";
        while (preg_match($pattern, $content, $_block_match, PREG_OFFSET_CAPTURE)) {
            $_block_editable = !empty($_block_match[1][0]);
            $_block_args = $_block_match[2][0];
            $_block_default = $_block_match[3][0];
            list($_block_tag, $_block_start) = $_block_match[0];
            $_block_length = \strlen($_block_tag);
            if (!preg_match("!(.?)(name=)(.*?)(?=(\s|$))!", $_block_args, $_match) && empty($_block_default)) {
                throw new SmartyException('"' . $_block_tag . '" missing name attribute');
            }
            $_block_force = (bool) preg_match('#[\s]force#', $_block_args);
            $_block_json = (bool) preg_match('#[\s]json=["\']true["\']\W#', $_block_args);
            $_block_name = !empty($_match[3]) ? trim($_match[3], '\'"') : $_block_default;
            if (preg_match("!(.?)(namespace=)(.*?)(?=(\s|$))!", $_block_args, $_match)) {
                $_namespace = trim($_match[3], '\'"');
            } else {
                $_namespace = $_block_namespace;
            }
            $_block_args = str_replace('"', '\'', $_block_args);

            $_block_content = $this->getSnippet($_namespace, $_block_name, $_block_default, $_block_force);

            if ($_block_json) {
                $_block_content = json_encode($_block_content);
            }
            $_block_content = $this->withRules((string) $_block_content, $_block_default, $source->smarty, $content, $_block_start);

            if (!empty($_block_default)) {
                $_block_args .= ' default=' . var_export($_block_default, true);
            }
            if (!empty($_block_namespace)) {
                $_block_args .= ' namespace=' . var_export($_block_namespace, true);
            }
            if (!empty($_block_editable)) {
                $_block_args .= ' tag=\'span\'';
            }
            if (!empty($_block_force)) {
                $_block_args = str_replace('force', 'force=true', $_block_args);
            }

            $_rdl_raw = $source->smarty->right_delimiter;
            $_ldl_raw = $source->smarty->left_delimiter;

            if (empty($_block_content) && !empty($_block_name) && $this->showSnippetPlaceholder) {
                $_block_content = '#' . $_block_name . '#';
            } else {
                $_block_content = "{$_ldl_raw}snippet$_block_args{$_rdl_raw}{$_block_content}{$_ldl_raw}/snippet{$_rdl_raw}";
            }

            $content = substr_replace($content, (string) $_block_content, $_block_start, $_block_length);
        }

        return $content;
    }

    /**
     * Removes the {namespace} tag from the template source and returns the snippet namespace:
     * its name attribute, null for "ignore", otherwise the path of the template file relative
     * to its template directory without extension.
     *
     * @throws Enlight_Exception
     */
    protected function extractSnippetNamespace(string &$content, Smarty_Template_Source $source): ?string
    {
        $_rdl = preg_quote($source->smarty->right_delimiter);
        $_ldl = preg_quote($source->smarty->left_delimiter);

        if (preg_match("!{$_ldl}namespace(\s.+?)?{$_rdl}!msi", $content, $_namespace_match)) {
            $content = str_replace($_namespace_match[0], '', $content);
            $_namespace_args = $_namespace_match[1] ?? '';
            if (preg_match("!.?name=(.*?)(?=(\s|$))!", $_namespace_args, $_name_match)) {
                return trim($_name_match[1], '"\' ');
            }

            if (str_contains($_namespace_args, 'ignore')) {
                return null;
            }
            throw new Enlight_Exception('Missing name attribute in namespace block');
        }
        $path = Enlight_Loader::realpath((string) $source->filepath);
        $templateDirs = $source->smarty->getTemplateDir();
        if (\is_array($templateDirs)) {
            foreach ($templateDirs as $template_dir) {
                $template_dir = Enlight_Loader::realpath($template_dir);
                if (\is_string($path) && \is_string($template_dir) && str_starts_with($path, $template_dir)) {
                    $namespace = substr($path, \strlen($template_dir));
                    $namespace = strtr($namespace, DIRECTORY_SEPARATOR, '/');
                    $namespace = \dirname($namespace) . '/' . pathinfo($namespace, PATHINFO_FILENAME);

                    return trim($namespace, '/');
                }
            }
        }

        return null;
    }

    /**
     * Returns the snippet content for the given snippet namespace and name.
     * If the force parameter is set to true, the default value will be set and returned.
     *
     * @param string|null $namespace
     * @param string      $name
     * @param string      $default
     * @param bool        $force
     *
     * @return string
     */
    protected function getSnippet($namespace, $name, $default, $force = false)
    {
        $snippet = $this->snippetManager->getNamespace($namespace);
        $content = $snippet->get($name);
        if ($content === null || $force) {
            $snippet->set($name, $default);

            return $default;
        }

        return $content;
    }

    /**
     * nuevo5: snippets are edited in the backend and become a part of the template. Commands that are not allowed in
     * texts are left out; the text of the template file itself is not concerned.
     *
     * @param string $template the template with the snippet at the given position
     */
    private function withRules(string $content, string $default, Smarty $smarty, string $template, int $position): string
    {
        // Variables such as {$name}
        $rest = (string) preg_replace('/\{\$(?!smarty\b|\w*config)\w+(?:\.\w+)*\}/i', '', $content);
        // In quotation marks within a tag, Smarty reads variables without brackets as well
        $isQuoted = strpbrk($content, '{$') !== false && \Nuevo5\Components\Template\StorefrontTexts::isWithinTag($template, $position);
        if ($content === $default || !str_contains($rest, '{') && !$isQuoted
            || !$smarty instanceof Enlight_Template_Manager
            || !\Nuevo5\Components\Template\StorefrontTexts::hasRules($smarty)
        ) {
            return $content;
        }

        return \Nuevo5\Components\Template\StorefrontTexts::cleaned(\Nuevo5\Components\Template\StorefrontTexts::engine($smarty), $content, true, $isQuoted);
    }

    /**
     * Prefixes a template name without resource type with the given type. Further templates of an
     * inheritance chain given as "file:..." are loaded with the resource "extendschild" as well.
     */
    private function withType(string $name, string $type): string
    {
        if (preg_match('/^([A-Za-z0-9_\-]{2,}):([\s\S]*)$/', $name, $match)) {
            if ($match[1] === 'file' && $type === \Nuevo5\Components\Template\ExtendsChildResource::TYPE) {
                return $type . ':' . $match[2];
            }

            return $name;
        }

        return $type . ':' . $name;
    }

    /**
     * @throws SmartyException
     */
    private function loadComponent(Smarty $smarty, string $resource, ?Smarty_Internal_Template $template): Smarty_Template_Source
    {
        if (!preg_match('/^([A-Za-z0-9_\-]{2,}):([\s\S]*)$/', $resource, $match)) {
            throw new SmartyException(sprintf('Invalid template resource "%s"', $resource));
        }
        $source = new Smarty_Template_Source($smarty, $resource, $match[1], $match[2]);
        $source->handler->populate($source, $template);
        // Same as Smarty_Template_Source::load(): default template handler for missing templates
        if (!$source->exists && $template !== null && \is_callable($smarty->default_template_handler_func)) {
            Smarty_Internal_Method_RegisterDefaultTemplateHandler::_getDefaultTemplate($source);
            $source->handler->populate($source, $template);
        }

        return $source;
    }
}
