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

namespace Nuevo5\AdminApi\MailTemplate;

use Nuevo5\Components\Mail\MailTemplateEngine;
use Shopware_Components_StringCompiler;
use Smarty_Internal_Template;
use Throwable;

/**
 * Compiles the texts of a mail like the core, but tells which field is wrong and in which line, and leaves no compiled
 * file behind for every change that is previewed.
 */
final class MailStringCompiler extends Shopware_Components_StringCompiler
{
    /**
     * Fields in the order in which Shopware_Components_TemplateMail::loadValues() processes them
     */
    public const FIELDS = ['subject', 'fromMail', 'fromName', 'content', 'contentHtml'];

    private int $calls = 0;

    /**
     * @param string                    $value
     * @param array<string, mixed>|null $context
     *
     * @return string
     */
    public function compileString($value, $context = null)
    {
        $field = self::FIELDS[$this->calls] ?? 'contentHtml';
        ++$this->calls;
        $level = ob_get_level();
        try {
            return (string) parent::compileString($value, $context);
        } catch (Throwable $exception) {
            // Smarty leaves its buffer open if a template fails while it is running
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw MailTemplateError::fromThrowable($field, $exception);
        }
    }

    /**
     * @param string               $value
     * @param array<string, mixed> $context
     *
     * @return string
     */
    public function compileSmartyString($value, $context)
    {
        $template = $this->getView()->createTemplate('eval:' . $value);
        $template->assign($context);

        return (string) $template->fetch();
    }

    /**
     * Only checks the syntax: nothing is run.
     *
     * @param array<string, string> $values text by field
     *
     * @return list<MailTemplateError>
     */
    public function check(array $values): array
    {
        $errors = [];
        foreach ($values as $field => $value) {
            if ($value === '') {
                continue;
            }
            try {
                $template = $this->getView()->createTemplate('eval:' . $this->compileCompatibilityMode($value, $this->getContext()));
                if ($template instanceof Smarty_Internal_Template) {
                    $template->loadCompiler();
                    try {
                        $template->compiler->compileTemplateSource($template);
                    } finally {
                        MailTemplateEngine::release($template->smarty);
                    }
                }
            } catch (Throwable $exception) {
                $errors[] = MailTemplateError::fromThrowable($field, $exception);
            }
        }

        return $errors;
    }
}
