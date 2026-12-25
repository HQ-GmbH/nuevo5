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

namespace Nuevo5\Components\Form;

use Enlight_Template_Manager;
use Nuevo5\Components\Template\StoredTemplates;
use Symfony\Component\Form\FormError;

/**
 * Text of an error of a form. Messages of the shop are templates, e.g. {s name="..."}{/s}; only the message itself is
 * run, the values in it are inserted afterwards as text.
 */
final class FormErrorText
{
    /**
     * @param bool $html whether the text goes into a page as it is
     */
    public static function render(FormError $error, Enlight_Template_Manager $engine, bool $html = true): string
    {
        $template = $error->getMessageTemplate();
        $values = [];
        foreach ($error->getMessageParameters() as $placeholder => $value) {
            if ((string) $placeholder !== '' && str_contains($template, (string) $placeholder)) {
                $values[(string) $placeholder] = \is_scalar($value) ? (string) $value : '';
            }
        }
        if ($values === []) {
            return self::run($error->getMessage(), $engine);
        }
        $escape = static fn (string $text): string => $html ? htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8') : $text;
        if (strtr($template, $values) !== $error->getMessage()) {
            // Translated by the form with the values already in it
            return $escape($error->getMessage());
        }
        $marks = [];
        $texts = [];
        foreach ($values as $placeholder => $value) {
            $mark = 'value' . bin2hex(random_bytes(8));
            $marks[$placeholder] = $mark;
            $texts[$mark] = $escape($value);
        }

        return strtr(self::run(strtr($template, $marks), $engine), $texts);
    }

    private static function run(string $message, Enlight_Template_Manager $engine): string
    {
        return str_contains($message, '{') ? StoredTemplates::fetch($engine, $message) : $message;
    }
}
