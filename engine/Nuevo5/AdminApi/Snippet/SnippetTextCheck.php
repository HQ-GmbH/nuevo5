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

namespace Nuevo5\AdminApi\Snippet;

use Enlight_Template_Manager;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\Components\Template\StorefrontTexts;
use Smarty_Internal_Template;
use Throwable;

/**
 * Checks a text snippet the way Smarty reads it. The texts become part of the templates: a mistake such as an open
 * "{if}" would break every page that shows the text. The text is only compiled, nothing in it is run.
 */
class SnippetTextCheck
{
    private const OPEN = '{snippet name=\'text\' namespace=\'check\'}';
    private const CLOSE = '{/snippet}';

    /**
     * More unknown tags than this in one text are not looked at one by one
     */
    private const MAX_UNKNOWN = 20;

    private ?Enlight_Template_Manager $engine = null;

    public function __construct(private readonly Enlight_Template_Manager $template)
    {
    }

    /**
     * @param string       $field name of the field in the answer
     * @param list<string> $known texts of the same snippet that are in use: placeholders the shop replaces itself
     *                            ("{sSupplier}") and tags of a plugin that is not loaded here are accepted if they are
     *                            in one of them
     */
    public function check(string $field, string $text, array $known = []): ?MailTemplateError
    {
        if (!str_contains($text, '{')) {
            return null;
        }
        if (StorefrontTexts::hasRules($this->template)) {
            // On the page, the text would appear without the command
            $blocked = StorefrontTexts::firstBlocked(StorefrontTexts::engine($this->template), $text, true)?->getPrevious();
            if ($blocked !== null) {
                return MailTemplateError::fromThrowable($field, $blocked);
            }
        }
        $text = self::withoutNestedSnippets($text);
        for ($attempt = 0; $attempt <= self::MAX_UNKNOWN; ++$attempt) {
            try {
                $this->compile($text);

                return null;
            } catch (Throwable $exception) {
                $next = self::withoutKnown($text, $exception->getMessage(), implode("\n", $known));
                if ($next === null || $next === $text) {
                    return MailTemplateError::fromThrowable($field, $exception);
                }
                $text = $next;
            }
        }

        return null;
    }

    /**
     * Snippets inside a text, as the core finds them ({@see \Enlight_Components_Snippet_Resource::replaceSnippets()}).
     *
     * @return list<array{namespace: string|null, name: string}> namespace null: the one of the template
     */
    public static function nested(string $text): array
    {
        preg_match_all('!\{se?(\s[^{}]*)?\}(.*?)\{/se?\}!is', $text, $tags, \PREG_SET_ORDER);

        return array_map(static function (array $tag): array {
            $name = preg_match('/\bname=(\S*)/', $tag[1], $match) === 1 ? trim($match[1], '\'"') : '';
            $namespace = preg_match('/\bnamespace=(\S*)/', $tag[1], $match) === 1 ? trim($match[1], '\'"') : null;

            return ['namespace' => $namespace, 'name' => $name !== '' ? $name : $tag[2]];
        }, $tags);
    }

    /**
     * The core replaces snippets inside a snippet before compiling. Only their default text is checked here: looking the
     * snippet up would save it.
     */
    private static function withoutNestedSnippets(string $text): string
    {
        do {
            $text = (string) preg_replace('!\{s(?:e?)(?:\s[^{}]*)?\}(.*?)\{/se?\}!is', '$1', $text, -1, $count);
        } while ($count > 0);

        return $text;
    }

    /**
     * The text without the unknown tag or modifier the message names, null if it is a real mistake.
     */
    private static function withoutKnown(string $text, string $message, string $known): ?string
    {
        if (preg_match('/unknown (tag|modifier) \'([^\']+)\'/', $message, $match) !== 1) {
            return null;
        }
        $name = preg_quote(rtrim($match[2], '/'), '~');
        if ($match[1] === 'modifier') {
            $pattern = '~\|' . $name . '(?![A-Za-z0-9_])~';

            return preg_match($pattern, $known) === 1 ? preg_replace($pattern, '|default', $text) : null;
        }
        $pattern = '~\{/?' . $name . '(?:\s[^{}]*)?\}~';

        return preg_match($pattern, $known) === 1 ? preg_replace($pattern, '', $text) : null;
    }

    private function compile(string $text): void
    {
        $this->engine ??= clone $this->template;
        $template = $this->engine->createTemplate('eval:' . self::OPEN . $text . self::CLOSE);
        if ($template instanceof Smarty_Internal_Template) {
            $template->loadCompiler();
            $template->compiler->compileTemplateSource($template);
        }
    }
}
