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

namespace Nuevo5\AdminApi\Banner;

use DateTimeImmutable;
use Nuevo5\AdminApi\Form\ArticleCrossSellingInput;
use Nuevo5\AdminApi\Form\TextInput;

/**
 * Checks the fields of a banner (docs/admin-api/banners-partners.md); {@see BannerWriter} checks what needs the
 * database: category and image. Only the fields sent are changed.
 *
 * @phpstan-type Values array{description?: string|null, categoryId?: int, image?: string|null, link?: string|null, linkTarget?: string, validFrom?: string|null, validTo?: string|null}
 */
final class BannerInput
{
    public const SAME_WINDOW = '_parent';

    public const NEW_WINDOW = '_blank';

    /**
     * Length of the columns
     */
    public const MAX_DESCRIPTION = 60;

    public const MAX_PATH = 255;

    private const REQUIRED = ['description', 'categoryId', 'image'];

    private const FIELDS = ['description', 'categoryId', 'image', 'link', 'linkTarget', 'validFrom', 'validTo', 'attributes'];

    /**
     * @param array<string, mixed> $body     without "changed" and "force"
     * @param bool                 $creating description, category and image are required
     *
     * @return array{values: Values, attributes: mixed, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, bool $creating): array
    {
        $values = [];
        $errors = [];
        foreach (array_diff(array_map(strval(...), array_keys($body)), self::FIELDS) as $name) {
            $errors[] = ['field' => $name, 'code' => 'unknown'];
        }
        foreach ($creating ? self::REQUIRED : [] as $name) {
            if (!\array_key_exists($name, $body)) {
                $errors[] = ['field' => $name, 'code' => 'required'];
            }
        }
        foreach (['description' => self::MAX_DESCRIPTION, 'image' => self::MAX_PATH, 'link' => self::MAX_PATH] as $name => $length) {
            if (\array_key_exists($name, $body)) {
                [$values[$name], $error] = TextInput::check($body[$name], $length, $name !== 'link');
                if ($error === null && $name === 'link' && $values[$name] !== null && !self::isLink($values[$name])) {
                    $error = 'invalid';
                }
                if ($error !== null) {
                    $errors[] = ['field' => $name, 'code' => $error];
                }
            }
        }
        if (\array_key_exists('categoryId', $body)) {
            $id = $body['categoryId'];
            if (\is_int($id) && $id > 0) {
                $values['categoryId'] = $id;
            } else {
                $errors[] = ['field' => 'categoryId', 'code' => $id === null ? 'required' : 'type'];
            }
        }
        if (\array_key_exists('linkTarget', $body)) {
            $target = $body['linkTarget'];
            if ($target === self::SAME_WINDOW || $target === self::NEW_WINDOW) {
                $values['linkTarget'] = $target;
            } else {
                $errors[] = ['field' => 'linkTarget', 'code' => $target === null ? 'required' : 'option'];
            }
        }
        foreach (['validFrom', 'validTo'] as $name) {
            if (\array_key_exists($name, $body)) {
                $time = $body[$name];
                $date = \is_string($time) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time) : false;
                if ($time !== null && ($date === false || $date->format('Y-m-d H:i:s') !== $time || $date->format('Y') < 1000)) {
                    $errors[] = ['field' => $name, 'code' => 'type'];
                } else {
                    $values[$name] = $time;
                }
            }
        }

        return ['values' => $values, 'attributes' => $body['attributes'] ?? [], 'errors' => $errors];
    }

    /**
     * True for a web address or a path in the shop. The shop sends the customer there after counting the click.
     */
    public static function isLink(string $link): bool
    {
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link) === 1) {
            return ArticleCrossSellingInput::isWebLink($link);
        }

        // Two slashes or backslashes at the beginning would lead to another server. An address without https:// would
        // become a page of the shop that does not exist.
        return preg_match('~^//|^www\.|[\s\\\\]~iu', $link) === 0;
    }
}
