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

namespace Nuevo5\AdminApi\Form;

use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks a single line or a longer text of a request body: trimmed, not too long and storable.
 */
final class TextInput
{
    /**
     * @param bool $multiline line breaks are allowed
     *
     * @return array{0: string|null, 1: string|null} the text (null: empty) and the error code or null
     */
    public static function check(mixed $value, int $maxLength, bool $required = false, bool $multiline = false): array
    {
        if ($value !== null && !\is_string($value)) {
            return [null, 'type'];
        }
        $text = trim((string) $value);
        if ($text === '') {
            return [null, $required ? 'required' : null];
        }

        return [$text, match (true) {
            !mb_check_encoding($text, 'UTF-8'), preg_match($multiline ? '/[^\P{Cc}\r\n\t]/u' : '/\p{Cc}/u', $text) !== 0 => 'invalid',
            mb_strlen($text) > $maxLength => 'length',
            !TranslationStore::isStorable($text) => 'characters',
            default => null,
        }];
    }
}
