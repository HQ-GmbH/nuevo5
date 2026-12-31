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

namespace Nuevo5\AdminApi\Emotion;

use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Links that old shopping worlds have and a new one may not have (EmotionLists). An own version saved as a copy is a new
 * shopping world; with "emptyOldLinks" these links are emptied and named instead of refusing the whole copy. The rules
 * themselves stay: no such link is ever stored.
 *
 * @phpstan-import-type Component from EmotionInput
 */
final class EmotionOldLinks
{
    /**
     * Code of the warning
     */
    public const REMOVED = 'link_removed';

    private const MAX_NAMED = 10;
    private const MAX_LENGTH = 200;

    /**
     * The field "emptyOldLinks" of a new shopping world. Removes it from the body.
     *
     * @param array<string, mixed> $body
     */
    public static function areToBeEmptied(array &$body): bool
    {
        $wanted = $body['emptyOldLinks'] ?? false;
        if (!\is_bool($wanted)) {
            throw ProblemException::invalidFields([['field' => 'emptyOldLinks', 'code' => 'type']]);
        }
        unset($body['emptyOldLinks']);

        return $wanted;
    }

    /**
     * Everything that is not as expected stays, EmotionInput refuses it.
     *
     * @param array<string, mixed>  $body
     * @param array<int, Component> $components by id
     *
     * @return array{body: array<string, mixed>, removed: array<array-key, list<string>>} "removed": links by the key of the element
     */
    public static function emptied(array $body, array $components): array
    {
        $removed = [];
        if (!\is_array($body['elements'] ?? null)) {
            return ['body' => $body, 'removed' => []];
        }
        foreach ($body['elements'] as $index => $element) {
            $key = \is_array($element) ? $element['key'] ?? null : null;
            $componentId = \is_array($element) ? $element['componentId'] ?? null : null;
            if (!\is_string($key) || !\is_int($componentId) || !\is_array($element['values'] ?? null)) {
                continue;
            }
            $formats = self::formats($components[$componentId] ?? []);
            $links = [];
            foreach ($element['values'] as $number => $entry) {
                $fieldId = \is_array($entry) ? $entry['fieldId'] ?? null : null;
                if (\is_int($fieldId) && isset($formats[$fieldId], $entry['value'])) {
                    $body['elements'][$index]['values'][$number]['value'] = self::value($formats[$fieldId], $entry['value'], $links);
                }
            }
            if ($links !== []) {
                $removed[$key] = \array_slice(array_values(array_unique($links)), 0, self::MAX_NAMED);
            }
        }

        return ['body' => $body, 'removed' => $removed];
    }

    /**
     * @param Component|array{} $component
     *
     * @return array<int, string> by id of the field
     */
    private static function formats(array $component): array
    {
        $formats = [];
        foreach (\is_array($component['fields'] ?? null) ? $component['fields'] : [] as $field) {
            $format = $field['form']['format'] ?? null;
            if (\is_string($format)) {
                $formats[(int) $field['id']] = $format;
            }
        }

        return $formats;
    }

    /**
     * @param list<string> $links removed ones are added
     */
    private static function value(string $format, mixed $value, array &$links): mixed
    {
        if ($format === 'banner-link') {
            return \is_string($value) && !EmotionLists::isBannerLink($value) ? self::remove($value, $links) : $value;
        }
        if (!\is_array($value) || !\in_array($format, ['banner-areas', 'banner-slides'], true)) {
            return $value;
        }
        foreach ($value as $index => $row) {
            $link = \is_array($row) ? $row['link'] ?? '' : '';
            $isAllowed = match (true) {
                $link === '' => true,
                !\is_string($link) && !\is_int($link) && !\is_float($link) => false,
                $format === 'banner-areas' => EmotionLists::linkProblem((string) $link) === null,
                default => EmotionLists::isSlideLink((string) $link),
            };
            if (!$isAllowed) {
                $value[$index]['link'] = self::remove($link, $links);
            }
        }

        return $value;
    }

    /**
     * @param list<string> $links
     */
    private static function remove(mixed $link, array &$links): string
    {
        // Shown as text only
        $links[] = \is_scalar($link) ? mb_substr(trim(mb_scrub((string) $link, 'UTF-8')), 0, self::MAX_LENGTH) : '';

        return '';
    }
}
