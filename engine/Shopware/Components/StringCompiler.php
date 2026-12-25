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

use Nuevo5\Components\Mail\BlockedMailCommandException;
use Nuevo5\Components\Mail\MailTemplateEngine;

/**
 * Shopware TemplateMail Component
 */
class Shopware_Components_StringCompiler
{
    /**
     * @var \Enlight_Template_Manager
     */
    protected $view;

    /**
     * Whether or not support for old syntax "{varName}" is enabled.
     * New Syntax is "{$varName}" (Smarty)
     *
     * @var bool
     */
    protected $isCompatibilityMode = true;

    /**
     * @var array
     */
    protected $context = [];

    /**
     * @param array $context
     */
    public function __construct(Enlight_Template_Manager $view, $context = null)
    {
        $this->setView($view);

        if ($context !== null) {
            $this->setContext($context);
        }
    }

    /**
     * @param array $context
     *
     * @return Shopware_Components_StringCompiler
     */
    public function setContext($context)
    {
        $this->context = $context;

        return $this;
    }

    /**
     * @return array
     */
    public function getContext()
    {
        return $this->context;
    }

    /**
     * Return View Object
     *
     * @return \Enlight_Template_Manager
     */
    public function getView()
    {
        return $this->view;
    }

    /**
     * @return Shopware_Components_StringCompiler
     */
    public function setView(Enlight_Template_Manager $view)
    {
        $this->view = $view;

        return $this;
    }

    /**
     * @param bool $isCompatibilityMode
     *
     * @return Shopware_Components_StringCompiler
     */
    public function setIsCompatibilityMode($isCompatibilityMode = true)
    {
        $this->isCompatibilityMode = $isCompatibilityMode;

        return $this;
    }

    /**
     * @return bool
     */
    public function getIsCompatibilityMode()
    {
        return $this->isCompatibilityMode;
    }

    /**
     * Convenience method
     *
     * Abstracts optional $context and compatibilityMode
     *
     * @param string     $value
     * @param array|null $context
     *
     * @return string
     */
    public function compileString($value, $context = null)
    {
        if ($value == '') {
            return $value;
        }

        if ($context === null) {
            $context = $this->getContext();
        }

        // First replace legacy vars ({sSomething})
        if ($this->isCompatibilityMode) {
            $value = $this->compileCompatibilityMode($value, $context);
        }

        $value = $this->compileSmartyString($value, $context);

        return $value;
    }

    /**
     * Runs a text that is edited in the backend: with the template engine of the view, but only the commands allowed in
     * mail templates (MailTemplateEngine).
     *
     * @param string $value
     * @param array  $context
     *
     * @throws BlockedMailCommandException if the text uses another command
     * @throws Enlight_Exception
     *
     * @return string
     */
    public function compileSmartyString($value, $context)
    {
        // Made for every text: plugins may register functions or directories at the view at any time
        $templateEngine = MailTemplateEngine::create($this->getView());
        $level = ob_get_level();
        $template = null;

        try {
            $template = $templateEngine->createTemplate('string:' . $value);
            foreach ((array) $context as $name => $variable) {
                $template->assign($name, $variable instanceof Shopware_Components_Config ? MailTemplateEngine::settings($variable, $templateEngine) : $variable);
            }

            return $template->fetch();
        } catch (SmartyCompilerException $e) {
            // Smarty leaves its buffers open if an included text or file fails
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            if (BlockedMailCommandException::isBlocked($e)) {
                throw BlockedMailCommandException::fromSmarty($e);
            }

            $errorMessage = $e->getMessage();

            if (stripos($errorMessage, 'Syntax Error in template') === 0) {
                // Strip away the template name (with Smarty 4 the template source itself) and keep
                // the line, the faulty part and the reason; escaped as with Smarty 3.1
                $errorMessage = preg_match('/\s(on line \d+.*)$/s', $errorMessage, $match)
                    ? sprintf('Syntax Error %s', htmlspecialchars($match[1], ENT_QUOTES))
                    : 'Syntax Error';
            }

            throw new \Enlight_Exception($errorMessage, 0, $e);
        } finally {
            MailTemplateEngine::release($templateEngine);
            if ($template instanceof Smarty_Internal_Template) {
                MailTemplateEngine::release($template->smarty);
            }
        }
    }

    /**
     * @param string $value
     * @param array  $context
     *
     * @return string
     */
    public function compileCompatibilityMode($value, $context)
    {
        foreach ($context as $key => $replacement) {
            if (!\is_string($replacement)) {
                continue;
            }
            $value = str_replace('{' . $key . '}', '{$' . $key . '}', $value);
        }

        return $value;
    }
}
