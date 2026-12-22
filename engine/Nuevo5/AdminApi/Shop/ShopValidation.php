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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks what the user entered for a shop. Stored values that the form of the Ext JS backend accepted stay valid until
 * they are changed.
 *
 * @phpstan-import-type Conflict from ShopAddress
 */
final class ShopValidation
{
    private const MAX_ALIASES = 100;

    private const MAX_ASSIGNED = 200;

    /**
     * Pages of the shop: a virtual path of this name would hide them
     */
    private const SHOP_PAGES = ['account', 'address', 'ajaxsearch', 'blog', 'campaign', 'checkout', 'compare', 'csrftoken', 'custom', 'detail',
        'error', 'forms', 'index', 'listing', 'newsletter', 'note', 'payment', 'register', 'search', 'sitemapxml', 'tellafriend', 'tracking'];

    /**
     * Table of a reference by field
     */
    private const TABLES = [
        'templateId' => 's_core_templates',
        'documentTemplateId' => 's_core_templates',
        'categoryId' => 's_categories',
        'localeId' => 's_core_locales',
        'currencyId' => 's_core_currencies',
        'customerGroupId' => 's_core_customergroups',
        'currencyIds' => 's_core_currencies',
        'pageGroupIds' => 's_cms_static_groups',
    ];

    public function __construct(private readonly Connection $connection, private readonly AdminPaths $paths)
    {
    }

    /**
     * Values of a new shop that the request need not name.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'mainId' => null, 'title' => '', 'position' => 0, 'active' => false, 'host' => '', 'basePath' => '', 'baseUrl' => '',
            'aliases' => [], 'secure' => true, 'templateId' => null, 'documentTemplateId' => null, 'fallbackId' => null,
            'customerScope' => false, 'currencyIds' => [], 'pageGroupIds' => [],
        ];
    }

    /**
     * @param array<string, mixed>                     $body   without the free text fields
     * @param array<int, ShopData>                     $shops  all shops, locked
     * @param list<array{field: string, code: string}> $errors errors of the free text fields
     */
    public function read(array $body, ?ShopData $stored, array $shops, array $errors): ShopData
    {
        $sent = $body;
        $body += $stored?->values() ?? self::defaults();
        $fields = new BodyFields($body, ['mainId', 'name', 'title', 'position', 'active', 'host', 'basePath', 'baseUrl', 'aliases', 'secure', 'templateId',
            'documentTemplateId', 'categoryId', 'localeId', 'currencyId', 'customerGroupId', 'fallbackId', 'customerScope', 'currencyIds', 'pageGroupIds']);
        $mainId = $fields->id('mainId');
        $isMain = $mainId === null;
        $this->checkMain($fields, $mainId, $stored, $shops);

        $host = $isMain ? strtolower($fields->text('host', 255)) : '';
        $basePath = $isMain ? $fields->optionalText('basePath', 255) : '';
        $aliases = $isMain ? $this->aliases($fields, $body['aliases'], $host, $stored) : [];
        $baseUrl = $fields->optionalText('baseUrl', 255);
        if ($isMain && $host !== '' && $host !== strtolower($stored->host ?? '') && !ShopAddress::isHost($host)) {
            $fields->error('host', 'host_format');
        }
        if ($basePath !== '' && $basePath !== $stored?->basePath && !ShopAddress::isPath($basePath)) {
            $fields->error('basePath', 'path_format');
        }
        $owner = $isMain ? $basePath : ($shops[$mainId]->basePath ?? '');
        if ($baseUrl !== '' && $baseUrl !== $stored?->baseUrl) {
            if (!ShopAddress::isPath($baseUrl)) {
                $fields->error('baseUrl', 'path_format');
            } elseif ($baseUrl !== $owner && $this->isReserved($baseUrl, $owner)) {
                $fields->error('baseUrl', 'path_reserved');
            }
        }

        foreach (['name', 'title'] as $field) {
            if (!TranslationStore::isStorable($body[$field] ?? '')) {
                $fields->error($field, 'characters');
            }
        }

        $currencyId = $fields->id('currencyId', true);
        $currencyIds = $isMain ? $this->ids($fields, $body['currencyIds'], 'currencyIds', $stored->currencyIds ?? []) : [];
        if ($currencyIds !== [] && $currencyId !== null && !\in_array($currencyId, $currencyIds, true) && ($currencyIds !== $stored?->currencyIds || $currencyId !== $stored->currencyId)) {
            $fields->error('currencyIds', 'default_missing');
        }
        $fallbackId = $fields->id('fallbackId');
        if ($fallbackId !== null && $fallbackId !== $stored?->fallbackId) {
            if (!isset($shops[$fallbackId])) {
                $fields->error('fallbackId', 'not_found');
            } elseif ($fallbackId === $stored?->id) {
                $fields->error('fallbackId', 'fallback_self');
            } elseif ($stored?->default === true) {
                $fields->error('fallbackId', 'fallback_default');
            }
        }
        $active = $fields->flag('active');
        if ($stored?->default === true && $stored->active && !$active) {
            $fields->error('active', 'default_active');
        }

        $shop = new ShopData(
            $stored?->id,
            $stored->default ?? false,
            $mainId,
            $fields->text('name', 255),
            $fields->optionalText('title', 255),
            $fields->integer('position', -9999999, 9999999),
            $active,
            $host === strtolower($stored->host ?? '') ? ($stored->host ?? $host) : $host,
            $basePath,
            $baseUrl,
            $aliases,
            $isMain && $fields->flag('secure'),
            $isMain ? $fields->id('templateId', true) : null,
            $isMain ? $fields->id('documentTemplateId', true) : null,
            $fields->id('categoryId', true),
            $fields->id('localeId', true),
            $currencyId,
            $fields->id('customerGroupId', true),
            $fallbackId,
            $isMain && $fields->flag('customerScope'),
            $currencyIds,
            $this->ids($fields, $body['pageGroupIds'], 'pageGroupIds', $stored->pageGroupIds ?? []),
        );
        if (!$isMain) {
            $shop = $this->asLanguageShop($fields, $sent, $shop, $stored);
        }
        foreach ([
            'templateId' => [$shop->templateId, $stored?->templateId],
            'documentTemplateId' => [$shop->documentTemplateId, $stored?->documentTemplateId],
            'categoryId' => [$shop->categoryId, $stored?->categoryId],
            'localeId' => [$shop->localeId, $stored?->localeId],
            'currencyId' => [$shop->currencyId, $stored?->currencyId],
            'customerGroupId' => [$shop->customerGroupId, $stored?->customerGroupId],
        ] as $field => [$id, $known]) {
            if ($id !== null && $id !== $known && $this->missing(self::TABLES[$field], [$id])) {
                $fields->error($field, 'not_found');
            }
        }
        $fields->assertValid($errors);

        return $shop;
    }

    /**
     * Refuses an address another active shop has: the shop would show only one of the two (422 with "conflict").
     *
     * @param array<int, ShopData> $shops as they are before the change
     */
    public static function assertAddressFree(ShopData $shop, ?ShopData $stored, array $shops): void
    {
        $address = static fn (ShopData $data): array => [$data->mainId, $data->active, $data->host, $data->basePath, $data->baseUrl, $data->aliases];
        if ($stored !== null && $address($stored) === $address($shop)) {
            return;
        }
        $id = $shop->id ?? 0;
        // A new shop gets its ID later; 0 is no ID of a shop
        $after = [$id => $shop->id === null ? $shop->with(['id' => 0]) : $shop] + $shops;
        $conflict = ShopAddress::conflict($after, $id);
        // The language shops of a shop that becomes one itself go to its new main shop
        $moved = $shop->mainId !== null ? array_filter($shops, static fn (ShopData $data): bool => $data->mainId === $id) : [];
        $after = array_map(static fn (ShopData $data): ShopData => $data->with(['mainId' => $shop->mainId]), $moved) + $after;
        foreach ($conflict === null ? array_keys($moved) : [] as $movedId) {
            $conflict = ShopAddress::conflict($after, $movedId);
            if ($conflict !== null) {
                $conflict['field'] = 'mainId';
                break;
            }
        }
        if ($conflict === null) {
            return;
        }
        $other = $conflict['shop'];

        throw new ProblemException(422, 'Unprocessable Content', 'Another shop has this address.', extensions: [
            'errors' => [['field' => $conflict['field'], 'code' => $conflict['code']]],
            'conflict' => ['id' => (int) $other->id, 'name' => $other->name, 'value' => $conflict['value']],
        ]);
    }

    /**
     * @param array<int, ShopData> $shops
     */
    private function checkMain(BodyFields $fields, ?int $mainId, ?ShopData $stored, array $shops): void
    {
        if ($mainId === null || $mainId === $stored?->mainId) {
            return;
        }
        if ($stored !== null && ($stored->default || $stored->id === 1)) {
            $fields->error('mainId', 'default_main');
        } elseif (!isset($shops[$mainId])) {
            $fields->error('mainId', 'not_found');
        } elseif ($mainId === $stored?->id || $shops[$mainId]->mainId !== null) {
            $fields->error('mainId', 'no_main_shop');
        }
    }

    /**
     * A language shop has none of these fields, as with the form of the Ext JS backend: a host or alias left over from
     * earlier would still be looked for and hide the shop under its main shop. Values for them in the request are an
     * error, because nothing would happen.
     *
     * @param array<string, mixed> $sent
     */
    private function asLanguageShop(BodyFields $fields, array $sent, ShopData $shop, ?ShopData $stored): ShopData
    {
        $known = $stored?->values() ?? [];
        foreach (ShopData::MAIN_FIELDS as $field) {
            if (\array_key_exists($field, $sent) && !\in_array($sent[$field], [null, '', false, []], true) && $sent[$field] !== ($known[$field] ?? null)) {
                $fields->error($field, 'main_only');
            }
        }
        if ($stored === null || $stored->mainId === null) {
            return $shop;
        }

        // The Ext JS form leaves the currencies alone as well
        return $shop->with(['currencyIds' => $stored->currencyIds]);
    }

    /**
     * @return list<string>
     */
    private function aliases(BodyFields $fields, mixed $value, string $host, ?ShopData $stored): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            $fields->error('aliases', 'type');

            return [];
        }
        if (\count($value) > self::MAX_ALIASES) {
            $fields->error('aliases', 'too_many');

            return [];
        }
        $aliases = [];
        foreach ($value as $alias) {
            if (!\is_string($alias)) {
                $fields->error('aliases', 'type');

                return [];
            }
            $known = \in_array($alias, $stored->aliases ?? [], true);
            $alias = $known ? $alias : strtolower(trim($alias));
            // The own host is no alias, e.g. after the host and an alias were exchanged
            if ($alias === '' || $alias === $host) {
                continue;
            }
            if (!$known && !ShopAddress::isHost($alias)) {
                $fields->error('aliases', 'host_format');

                return [];
            }
            $aliases[] = $alias;
        }

        return array_values(array_unique($aliases));
    }

    /**
     * @param key-of<self::TABLES> $field
     * @param list<int>            $stored
     *
     * @return list<int> sorted, each once
     */
    private function ids(BodyFields $fields, mixed $value, string $field, array $stored): array
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            $fields->error($field, 'type');

            return [];
        }
        if (\count($value) > self::MAX_ASSIGNED) {
            $fields->error($field, 'too_many');

            return [];
        }
        $ids = array_values(array_unique($value));
        sort($ids);
        if ($ids !== $stored && $this->missing(self::TABLES[$field], $ids)) {
            $fields->error($field, 'not_found');
        }

        return $ids;
    }

    /**
     * @param list<int> $ids
     */
    private function missing(string $table, array $ids): bool
    {
        return $ids !== [] && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]) !== \count($ids);
    }

    private function isReserved(string $path, string $basePath): bool
    {
        $rest = $basePath !== '' && str_starts_with($path, $basePath . '/') ? substr($path, \strlen($basePath)) : $path;
        $segment = strtolower(explode('/', $rest)[1]);

        return $this->paths->isReserved($segment) || \in_array($segment, self::SHOP_PAGES, true);
    }
}
