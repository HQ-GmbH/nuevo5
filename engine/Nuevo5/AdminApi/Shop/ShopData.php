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

namespace Nuevo5\AdminApi\Shop;

/**
 * A shop or language shop with everything the form changes. A language shop takes host, path, theme, currencies and
 * customer scope from its main shop and has none of its own.
 */
final readonly class ShopData
{
    /**
     * Fields that only a main shop has
     */
    public const MAIN_FIELDS = ['host', 'basePath', 'aliases', 'secure', 'templateId', 'documentTemplateId', 'customerScope', 'currencyIds'];

    /**
     * @param int|null     $id           null: not stored yet
     * @param int|null     $mainId       null: main shop
     * @param list<string> $aliases      further hosts, they redirect to the host
     * @param list<int>    $currencyIds  currencies the customer can choose
     * @param list<int>    $pageGroupIds
     */
    public function __construct(
        public ?int $id,
        public bool $default,
        public ?int $mainId,
        public string $name,
        public string $title,
        public int $position,
        public bool $active,
        public string $host,
        public string $basePath,
        public string $baseUrl,
        public array $aliases,
        public bool $secure,
        public ?int $templateId,
        public ?int $documentTemplateId,
        public ?int $categoryId,
        public ?int $localeId,
        public ?int $currencyId,
        public ?int $customerGroupId,
        public ?int $fallbackId,
        public bool $customerScope,
        public array $currencyIds,
        public array $pageGroupIds,
    ) {
    }

    /**
     * @param array<string, mixed> $values by the name of the field
     */
    public function with(array $values): self
    {
        return new self(...$values + get_object_vars($this));
    }

    /**
     * The fields of the form, as in the API.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = get_object_vars($this);
        unset($values['id'], $values['default']);

        return $values;
    }
}
