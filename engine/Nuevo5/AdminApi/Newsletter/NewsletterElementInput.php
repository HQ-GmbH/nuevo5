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

namespace Nuevo5\AdminApi\Newsletter;

use Nuevo5\AdminApi\Form\ArticleInput;

/**
 * Checks the form of the field "elements" of a newsletter. The list always has all elements in their order.
 *
 * @phpstan-import-type Element from NewsletterElements
 */
final class NewsletterElementInput
{
    private const MAX_ELEMENTS = 50;

    private const MAX_ARTICLES = 50;

    private const FIELDS = [
        NewsletterElements::TEXT => [],
        NewsletterElements::ARTICLES => ['headline', 'articles'],
        NewsletterElements::VOUCHER => ['voucherId', 'headline', 'content'],
        NewsletterElements::OTHER => ['kind'],
    ];

    /**
     * @return array{values: list<Element>, errors: list<array{field: string, code: string}>}
     */
    public static function check(mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            return ['values' => [], 'errors' => [['field' => 'elements', 'code' => 'type']]];
        }
        if (\count($value) > self::MAX_ELEMENTS) {
            return ['values' => [], 'errors' => [['field' => 'elements', 'code' => 'max']]];
        }
        $elements = [];
        $errors = [];
        $ids = [];
        $texts = 0;
        foreach ($value as $index => $element) {
            $field = 'elements.' . $index;
            $type = \is_array($element) ? $element['type'] ?? null : null;
            $id = \is_array($element) ? $element['id'] ?? null : null;
            if (!\is_array($element) || !\is_string($type) || !isset(self::FIELDS[$type]) || ($id !== null && (!\is_int($id) || $id < 1)) || ($id === null && $type === NewsletterElements::OTHER)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            foreach (array_diff(array_keys($element), ['id', 'type', ...self::FIELDS[$type]]) as $unknown) {
                $errors[] = ['field' => $field . '.' . $unknown, 'code' => 'unknown'];
            }
            if ($id !== null && isset($ids[$id])) {
                $errors[] = ['field' => $field, 'code' => 'duplicate'];
            }
            $ids[$id ?? 0] = true;
            unset($ids[0]);
            $texts += $type === NewsletterElements::TEXT ? 1 : 0;
            [$checked, $found] = match ($type) {
                NewsletterElements::ARTICLES => self::articles($element),
                NewsletterElements::VOUCHER => self::voucher($element),
                NewsletterElements::OTHER => [['kind' => \is_string($element['kind'] ?? null) ? $element['kind'] : ''], []],
                default => [[], []],
            };
            foreach ($found as $name => $code) {
                $errors[] = ['field' => $field . '.' . $name, 'code' => $code];
            }
            /** @var Element $checked */
            $checked = ['id' => $id, 'type' => $type] + $checked;
            $elements[] = $checked;
        }
        if ($texts !== 1 && $errors === []) {
            $errors[] = ['field' => 'elements', 'code' => 'one_text'];
        }

        return ['values' => $elements, 'errors' => $errors];
    }

    /**
     * @param array<array-key, mixed> $element
     *
     * @return array{0: array{headline: string, articles: list<array{mode: string, number: string, name: string}>}, 1: array<string, string>} values and errors by field
     */
    private static function articles(array $element): array
    {
        [$headline, $errors] = self::headline($element);
        $articles = [];
        $list = $element['articles'] ?? null;
        if (!\is_array($list) || !array_is_list($list)) {
            return [['headline' => $headline, 'articles' => []], $errors + ['articles' => 'type']];
        }
        foreach ($list as $article) {
            $mode = \is_array($article) ? $article['mode'] ?? null : null;
            $number = \is_array($article) ? $article['number'] ?? '' : null;
            if (!\is_string($mode) || !\is_string($number) || mb_strlen($mode) > 30 || mb_strlen($number) > 255) {
                $errors['articles'] = 'type';
                continue;
            }
            $isFixed = $mode === NewsletterElements::FIXED;
            if ($isFixed && trim($number) === '') {
                $errors['articles'] = 'required';
            }
            // Of the others only plugins use the number
            $articles[] = ['mode' => $mode, 'number' => $isFixed ? trim($number) : $number, 'name' => ''];
        }
        if ($articles === [] || \count($articles) > self::MAX_ARTICLES) {
            $errors += ['articles' => $articles === [] ? 'required' : 'max'];
        }

        return [['headline' => $headline, 'articles' => $articles], $errors];
    }

    /**
     * @param array<array-key, mixed> $element
     *
     * @return array{0: array{voucherId: int, headline: string, content: string}, 1: array<string, string>} values and errors by field
     */
    private static function voucher(array $element): array
    {
        [$headline, $errors] = self::headline($element);
        $id = $element['voucherId'] ?? null;
        if (!\is_int($id) || $id < 1) {
            $errors['voucherId'] = $id === null || $id === 0 ? 'required' : 'type';
        }
        $content = $element['content'] ?? '';
        $error = \is_string($content) ? NewsletterInput::textError($content, ArticleInput::MAX_HTML_LENGTH, false) : 'type';
        if ($error !== null) {
            $errors['content'] = $error;
        }

        return [['voucherId' => \is_int($id) ? $id : 0, 'headline' => $headline, 'content' => \is_string($content) ? $content : ''], $errors];
    }

    /**
     * @param array<array-key, mixed> $element
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private static function headline(array $element): array
    {
        $headline = $element['headline'] ?? '';
        if (!\is_string($headline)) {
            return ['', ['headline' => 'type']];
        }
        $headline = trim($headline);
        $error = NewsletterInput::textError($headline, 255, true);

        return [$headline, $error !== null ? ['headline' => $error] : []];
    }
}
