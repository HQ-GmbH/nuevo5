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

use Closure;
use Enlight_Template_Default;
use Enlight_Template_Manager;
use Nuevo5\Components\Mail\BlockedMailCommandException;
use Nuevo5\Components\Mail\MailTemplateEngine;
use Shopware\Components\Template\Security;
use Shopware_Components_Config;
use Smarty;
use Smarty_Internal_Data;
use Smarty_Internal_Template;
use SmartyCompilerException;
use Throwable;

/**
 * Texts that are edited in the backend and run as a template within a page: everything a template includes with
 * "string:" or {eval} (note of a country, description of a payment method, code element of a shopping world, main
 * features of an article), and snippets. They have the rules for mail templates (MailTemplateEngine). A page never fails
 * because of them: the text appears without the command, and the log names it.
 *
 * Template files that a text includes are not concerned. Exceptions of a shop: "template_security" in config.php, keys
 * "storefront_tags" and "storefront_rules" besides those for mail templates (docs/backend/mail-templates.md).
 */
final class StorefrontTexts
{
    private const RESOURCE = '~^(?:snippet:)*((?:string|eval):)~';

    /**
     * Same pattern as Enlight_Components_Snippet_Resource::replaceSnippets()
     */
    private const SNIPPET = '!\{s(e?)(\s.+?)?\}(.*?)\{/se?\}!msi';

    /**
     * Tags in which only the condition or list is replaced, so that the rest of the text stays complete
     */
    private const NEUTRAL = [
        'if' => '{if false}',
        'elseif' => '{elseif false}',
        'else' => '{elseif false}',
        'while' => '{while false}',
        'foreach' => '{foreach [] as $nuevo5None}',
        'for' => '{for $nuevo5None=1 to 0}',
    ];

    private const CACHE_KEY = 'nuevo5_storefront_text_';

    /**
     * @var array<string, string> cleaned text by rules and text
     */
    private static array $cleaned = [];

    /**
     * Whether another engine has to render the included template: a text needs the one with the rules, a file within a
     * text the one of the shop.
     */
    public static function concerns(Smarty $engine, string $resource): bool
    {
        if (!$engine instanceof Enlight_Template_Manager) {
            return false;
        }
        if (preg_match(self::RESOURCE, $resource) !== 1) {
            return $engine->shopEngine !== null;
        }

        return self::hasRules($engine);
    }

    /**
     * Renders an included template with the engine it needs.
     *
     * @param array<string, mixed>                         $data   variables of the {include} tag
     * @param Closure(string, array<string, mixed>): mixed $render resource and variables; prints the template
     */
    public static function include(Smarty_Internal_Template $template, string $resource, array $data, Closure $render): void
    {
        $engine = $template->smarty;
        \assert($engine instanceof Enlight_Template_Manager);
        $isText = preg_match(self::RESOURCE, $resource, $match) === 1;
        $target = $isText ? self::engine($engine) : $engine->shopEngine;
        \assert($target instanceof Enlight_Template_Manager);

        $template->smarty = $target;
        $level = ob_get_level();
        try {
            if (!$isText) {
                $render($resource, $data);

                return;
            }
            $type = $match[1];
            $text = substr($resource, \strlen($match[0]));
            $data = self::protectedSettings($template, $target) + $data;
            foreach ($data as $name => $value) {
                if ($value instanceof Shopware_Components_Config) {
                    $data[$name] = MailTemplateEngine::settings($value, $target);
                }
            }
            try {
                $render($type . $text, $data);
            } catch (SmartyCompilerException $exception) {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
                $cleaned = BlockedMailCommandException::isBlocked($exception) ? self::cleaned($target, $text) : $text;
                if ($cleaned === $text) {
                    throw $exception;
                }
                $render($type . $cleaned, $data);
            }
        } finally {
            $template->smarty = $engine;
        }
    }

    /**
     * Runs a text for PHP code of the storefront, as Smarty::fetch('string:...').
     *
     * @param Smarty_Internal_Data|array<string, mixed>|null $data variables besides those of the engine
     */
    public static function fetch(Enlight_Template_Manager $engine, string $text, Smarty_Internal_Data|array|null $data = null): string
    {
        if (!self::mayHaveCommands($text)) {
            return $text;
        }
        $parent = $data instanceof Smarty_Internal_Data ? $data : $engine;
        if (self::hasRules($engine)) {
            $engine = self::engine($engine);
            $text = self::cleaned($engine, $text);
        }
        $template = $engine->createTemplate('string:' . $text, null, null, $parent, false);
        \assert($template instanceof Smarty_Internal_Template);
        if (\is_array($data)) {
            $template->assign($data);
        }
        if (MailTemplateEngine::isRestricted($engine)) {
            $template->assign(self::protectedSettings($template, $engine));
        }

        return (string) $template->fetch();
    }

    /**
     * The engine for the texts of a page; the given one if it is that already.
     */
    public static function engine(Enlight_Template_Manager $engine): Enlight_Template_Manager
    {
        MailTemplateEngine::forgetTags();
        if (MailTemplateEngine::isRestricted($engine)) {
            return $engine;
        }
        $state = StoredTemplates::state($engine);
        if ($engine->storefrontTexts === null || $engine->storefrontTexts['state'] !== $state) {
            $texts = MailTemplateEngine::create($engine);
            $texts->shopEngine = $engine;
            $policy = $texts->security_policy;
            \assert($policy instanceof Security);
            $policy->storefront = true;
            $policy->disabled_tags = array_values(array_diff((array) $policy->disabled_tags, $policy->storefront_tags));
            $texts->setCompileId('nuevo5_text_' . substr(sha1((string) json_encode($policy->disabled_tags)), 0, 8) . '_' . $texts->compile_id);
            $engine->storefrontTexts = ['engine' => $texts, 'state' => $state];
        }

        return $engine->storefrontTexts['engine'];
    }

    /**
     * Whether texts have rules in templates of this engine. An engine with the rules for mails has them already and does
     * not leave anything out: a mail is not sent then.
     */
    public static function hasRules(Enlight_Template_Manager $engine): bool
    {
        $policy = $engine->security_policy;
        if (!$policy instanceof Security) {
            return true;
        }

        return $policy->restricted ? $policy->storefront : $policy->storefront_rules;
    }

    /**
     * The text without commands that are not allowed. The log names a changed text once until the cache is cleared.
     *
     * @param Enlight_Template_Manager $engine   of engine()
     * @param bool                     $isQuoted the snippet is a part of a text in quotation marks within a tag, where
     *                                           Smarty reads variables without brackets as well
     */
    public static function cleaned(Enlight_Template_Manager $engine, string $text, bool $isSnippet = false, bool $isQuoted = false): string
    {
        if (!self::mayHaveCommands($text) && !($isQuoted && str_contains($text, '$'))) {
            return $text;
        }
        if ($isSnippet) {
            $text = self::withoutOpenTags($text);
        }
        $key = sha1($engine->compile_id . '|' . (int) $isSnippet . (int) $isQuoted . '|' . $text);
        if (isset(self::$cleaned[$key])) {
            return self::$cleaned[$key];
        }
        $blocked = self::firstBlocked($engine, $text, $isSnippet, $isQuoted);
        if ($blocked === null) {
            return $text;
        }

        $cache = Shopware()->Container()->get('cache');
        $cleaned = $cache->load(self::CACHE_KEY . $key);
        if (!\is_string($cleaned)) {
            $cleaned = self::withoutBlocked($engine, $text, $isSnippet, $isQuoted);
            // The log of a live shop has no warnings
            Shopware()->Container()->get('corelogger')->error(
                \sprintf('A text of the shop uses "%s", which is not allowed there. The page shows the text without it. Change the text; the system check names the place, exceptions: docs/backend/mail-templates.md.', $blocked->command),
                ['line' => $blocked->templateLine, 'text' => mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $text)), 0, 120, '…')]
            );
            $cache->save($cleaned, self::CACHE_KEY . $key);
        }

        return self::$cleaned[$key] = $cleaned;
    }

    /**
     * The first command of the text that is not allowed. Nothing is run and no snippet is looked up.
     *
     * @param Enlight_Template_Manager $engine    of engine() or with the rules for mails
     * @param bool                     $isSnippet the text becomes a part of a template file
     * @param bool                     $isQuoted  see cleaned()
     */
    public static function firstBlocked(Enlight_Template_Manager $engine, string $text, bool $isSnippet = false, bool $isQuoted = false): ?BlockedMailCommandException
    {
        foreach (self::problems($engine, $isSnippet ? $text : self::decoded($text), $isSnippet, $isQuoted) as $problem) {
            if (self::isBlocked($problem)) {
                return BlockedMailCommandException::fromSmarty($problem);
            }
        }

        return null;
    }

    /**
     * Whether the place in a template is within a tag.
     */
    public static function isWithinTag(string $template, int $position): bool
    {
        foreach (self::tags($template) as [$offset, $length]) {
            if ($offset < $position && $position < $offset + $length) {
                return true;
            }
        }

        return false;
    }

    /**
     * Variables of the template and its parents that contain the settings of the shop.
     *
     * @return array<string, TemplateSettings>
     */
    public static function protectedSettings(?Smarty_Internal_Data $template, Enlight_Template_Manager $engine): array
    {
        $settings = [];
        $seen = [];
        for ($data = $template; $data instanceof Smarty_Internal_Data; $data = $data->parent) {
            foreach ($data->tpl_vars as $name => $variable) {
                if (!isset($seen[$name]) && $variable->value instanceof Shopware_Components_Config) {
                    $settings[$name] = MailTemplateEngine::settings($variable->value, $engine);
                }
                $seen[$name] = true;
            }
        }

        return $settings;
    }

    private static function withoutBlocked(Enlight_Template_Manager $engine, string $text, bool $isSnippet, bool $isQuoted): string
    {
        $text = $isSnippet ? $text : self::decoded($text);
        $result = $text;
        $all = $text;
        foreach (array_reverse(self::tags($text)) as [$offset, $length]) {
            $tag = substr($text, $offset, $length);
            $all = substr_replace($all, '', $offset, $length);
            foreach (self::problems($engine, $tag, $isSnippet, $isQuoted) as $problem) {
                if (self::isBlocked($problem)) {
                    $name = preg_match('~^\{([a-zA-Z]+)~', $tag, $match) === 1 ? strtolower($match[1]) : '';
                    $result = substr_replace($result, self::NEUTRAL[$name] ?? '', $offset, $length);
                    break;
                }
            }
        }

        foreach ([$result, $all, (string) preg_replace($isQuoted ? '/[{}"]/' : '/[{}]/', '', $all), (string) preg_replace('/[{}$`"\\\\]/', '', $all)] as $candidate) {
            $problems = self::problems($engine, $candidate, $isSnippet, $isQuoted);
            // Within {literal}, a snippet may contain what is no command, e.g. "{0}"
            $isCorrect = $isQuoted ? $problems[0] === null : \in_array(null, $problems, true);
            if ($isCorrect && array_filter($problems, self::isBlocked(...)) === []) {
                return $isSnippet || self::decoded($candidate) === $candidate ? $candidate : '{literal}{/literal}' . $candidate;
            }
        }

        return '';
    }

    /**
     * Compiles the text in the places where it may appear.
     *
     * @return non-empty-list<Throwable|null> null: correct
     */
    private static function problems(Enlight_Template_Manager $engine, string $text, bool $isSnippet, bool $isQuoted): array
    {
        if (!$isSnippet) {
            return [self::compile($engine, $text)];
        }
        $quoted = '{"' . $text . '"}';
        $problems = $isQuoted ? [self::compile($engine, $quoted), self::secretSetting($engine, $quoted)] : [];
        if (!str_contains($text, '{')) {
            return [null, ...$problems];
        }

        return [
            ...$problems,
            self::compile($engine, $text) ?? self::secretSetting($engine, $text),
            self::compile($engine, '{literal}' . $text . '{/literal}'),
            self::compile($engine, '{* ' . $text . ' *}'),
        ];
    }

    private static function compile(Enlight_Template_Manager $engine, string $text): ?Throwable
    {
        MailTemplateEngine::forgetTags();
        $level = ob_get_level();
        try {
            $template = new Enlight_Template_Default('eval:' . self::withSnippetTags($text), $engine, null, null, $engine->compile_id);
            $template->loadCompiler();
            $template->compiler->compileTemplateSource($template);

            return null;
        } catch (Throwable $exception) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            return $exception;
        } finally {
            MailTemplateEngine::forgetTags();
        }
    }

    /**
     * Snippets are compiled with the template file: there, {config} and $sConfig return every setting.
     */
    private static function secretSetting(Enlight_Template_Manager $engine, string $text): ?SmartyCompilerException
    {
        if (stripos($text, 'config') === false) {
            return null;
        }
        foreach (self::tags($text) as [$offset, $length]) {
            $tag = substr($text, $offset, $length);
            $names = [];
            $rest = (string) preg_replace_callback(
                [
                    '/\{config\s+(?:name\s*=\s*)?(["\']?)(\w+)\1(?=[\s}])/i',
                    '/\$s?config(?:\.|->|\[\s*|->get\(\s*|->offsetGet\(\s*)(["\']?)(\w+)\1(?![\w(])/i',
                ],
                static function (array $match) use (&$names): string {
                    $names[] = $match[2];

                    return '';
                },
                $tag
            );
            // Any other use of the settings, e.g. with a name that is known only when the page is shown
            $unclear = preg_match('/\{config\b|\$s?config\b|\bnamespace\s*=.*\{?config/i', $rest) === 1 || preg_match('/\{config\b[^}]*\bnamespace\s*=/i', $tag) === 1;
            foreach ($names as $name) {
                $unclear = $unclear || MailTemplateEngine::isSecretSetting($engine, $name);
            }
            if ($unclear) {
                $exception = new SmartyCompilerException("special variable 'config' not allowed by security setting", 0, null, substr_count($text, "\n", 0, $offset) + 1);
                $exception->desc = $exception->getMessage();

                return $exception;
            }
        }

        return null;
    }

    /**
     * @phpstan-assert-if-true SmartyCompilerException $problem
     */
    private static function isBlocked(?Throwable $problem): bool
    {
        return $problem instanceof SmartyCompilerException && BlockedMailCommandException::isBlocked($problem);
    }

    /**
     * The text as the core compiles it, but with the default texts of the snippets in it.
     */
    private static function withSnippetTags(string $text): string
    {
        $text = (string) preg_replace('!\{namespace(\s.+?)?\}!msi', '', $text);
        do {
            $text = (string) preg_replace_callback(
                self::SNIPPET,
                static fn (array $tag): string => '{snippet' . str_replace(['"', 'force'], ['\'', 'force=true'], $tag[2]) . '}' . $tag[3] . '{/snippet}',
                $text,
                1,
                $count
            );
        } while ($count > 0);

        return $text;
    }

    private static function mayHaveCommands(string $text): bool
    {
        return str_contains($text, '{') || preg_match('/^(?:base64|urlencode)/', $text) === 1;
    }

    /**
     * The text of the resource "string:", see Smarty_Internal_Resource_String::decode().
     */
    private static function decoded(string $text): string
    {
        if (!str_contains($text, ':')) {
            return $text;
        }
        if (str_starts_with($text, 'base64')) {
            return (string) base64_decode(substr($text, 7), false);
        }

        return str_starts_with($text, 'urlencode') ? urldecode(substr($text, 10)) : $text;
    }

    /**
     * Places of the tags in a text, without those in comments and {literal}. A tag may contain further tags.
     *
     * @return list<array{0: int, 1: int}> offset and length
     */
    private static function tags(string $text): array
    {
        $tags = [];
        $length = \strlen($text);
        $offset = 0;
        while (preg_match('/\{(?=[^\s{}])/', $text, $match, \PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1];
            $skip = null;
            if (preg_match('/\G\{(\*|literal\})/', $text, $match, 0, $start) === 1) {
                $end = strpos($text, $match[1] === '*' ? '*}' : '{/literal}', $start + 2);
                $skip = $end === false ? null : $end + ($match[1] === '*' ? 2 : 10);
            }
            if ($skip !== null) {
                $offset = $skip;
                continue;
            }
            $offset = min($length, self::endOfTag($text, $start));
            $tags[] = [$start, $offset - $start];
        }

        return $tags;
    }

    /**
     * A tag that ends within quotation marks would go on in the template, after the snippet: it is no tag then.
     */
    private static function withoutOpenTags(string $text): string
    {
        foreach (array_reverse(self::tags($text)) as [$offset]) {
            $isOpen = false;
            self::endOfTag($text, $offset, $isOpen);
            if ($isOpen) {
                $text = substr_replace($text, '', $offset, 1);
            }
        }

        return $text;
    }

    /**
     * @param bool $isOpen set to whether the text ends within quotation marks of the tag
     */
    private static function endOfTag(string $text, int $start, bool &$isOpen = false): int
    {
        $isOpen = false;
        $length = \strlen($text);
        // What is open: "{" for a tag, a quotation mark for a text
        $open = ['{'];
        for ($i = $start + 1; $i < $length; ++$i) {
            $char = $text[$i];
            $inside = $open[\count($open) - 1];
            if ($inside !== '{' && $char === '\\') {
                ++$i;
            } elseif ($inside === '\'') {
                if ($char === '\'') {
                    array_pop($open);
                }
            } elseif ($char === '"') {
                $inside === '"' ? array_pop($open) : $open[] = '"';
            } elseif ($char === '\'' && $inside === '{') {
                $open[] = '\'';
            } elseif ($char === '{') {
                $open[] = '{';
            } elseif ($char === '}' && $inside === '{') {
                array_pop($open);
                if ($open === []) {
                    return $i + 1;
                }
            }
        }
        $isOpen = \count($open) > 1;
        // Not closed as expected: up to the first bracket
        $end = strpos($text, '}', $start);

        return $end === false ? $length : $end + 1;
    }
}
