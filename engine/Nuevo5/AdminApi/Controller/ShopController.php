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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\AdminApi\Shop\ShopAddress;
use Nuevo5\AdminApi\Shop\ShopConsequences;
use Nuevo5\AdminApi\Shop\ShopData;
use Nuevo5\AdminApi\Shop\ShopReader;
use Nuevo5\AdminApi\Shop\ShopValidation;
use Nuevo5\AdminApi\Shop\ShopWriter;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shops and language shops (docs/backend/shops.md). Selections of other modules use {@see ShopListController}.
 *
 * Privileges of the resource "config" as for the form "Shops" of the Ext JS backend. Changes that can make the shop or
 * the backend unreachable must be confirmed with the password.
 */
final class ShopController
{
    public const ATTRIBUTE_TABLE = 's_core_shops_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Fixed ID of the first shop; the shop software relies on it
     */
    private const BASE_SHOP = 1;

    public function __construct(
        private readonly Connection $connection,
        private readonly ShopReader $reader,
        private readonly ShopValidation $validation,
        private readonly ShopConsequences $consequences,
        private readonly ShopWriter $writer,
        private readonly AttributeForm $attributeForm,
        private readonly UsageCheck $usageCheck,
        private readonly PasswordConfirmation $passwordConfirmation,
        private readonly AdminPaths $paths,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 's.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 's.name', searchable: true),
            new ListColumn('mainId', 's.main_id', ListColumn::TYPE_INTEGER),
            new ListColumn('mainName', 'm.name'),
            new ListColumn('host', "COALESCE(m.host, s.host, '')", searchable: true),
            new ListColumn('baseUrl', "COALESCE(s.base_url, '')", searchable: true),
            new ListColumn('locale', "COALESCE(l.locale, '')"),
            new ListColumn('currency', "COALESCE(c.currency, '')"),
            new ListColumn('active', '(s.active = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('position', 's.position', ListColumn::TYPE_INTEGER),
        ], 'position,id', 's.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/shops/overview/schema', methods: ['GET'], name: 'shops.overview.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/shops/overview', methods: ['GET'], name: 'shops.overview', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('shops', personalData: false)]
    public function overview(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                's.id',
                's.name',
                's.main_id',
                'm.name AS main_name',
                "COALESCE(m.host, s.host, '') AS shop_host",
                "COALESCE(s.base_url, '') AS shop_base_url",
                "COALESCE(l.locale, '') AS locale_code",
                "COALESCE(c.currency, '') AS currency_code",
                's.active',
                's.position',
                's.`default` AS is_default'
            )
            ->from('s_core_shops', 's')
            ->leftJoin('s', 's_core_shops', 'm', 'm.id = s.main_id')
            ->leftJoin('s', 's_core_locales', 'l', 'l.id = s.locale_id')
            ->leftJoin('s', 's_core_currencies', 'c', 'c.id = s.currency_id');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $shops = $this->reader->all();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
            'mainName' => $row['main_name'] !== null ? (string) $row['main_name'] : null,
            'host' => (string) $row['shop_host'],
            'baseUrl' => (string) $row['shop_base_url'],
            'url' => isset($shops[(int) $row['id']]) ? self::url($shops[(int) $row['id']], $shops) : null,
            'locale' => (string) $row['locale_code'],
            'currency' => (string) $row['currency_code'],
            'active' => (int) $row['active'] === 1,
            'default' => (int) $row['is_default'] === 1,
            'position' => (int) $row['position'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Selections of the form that no other endpoint has, and the address under which the backend is in use.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shops/form-options', methods: ['GET'], name: 'shops.form_options', acl: 'config:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $defaults = array_values(array_filter($this->reader->all(), static fn (ShopData $shop): bool => $shop->default))[0] ?? null;

        return [
            // Of the default shop, for a new one
            'defaults' => [
                'templateId' => $defaults?->templateId,
                'documentTemplateId' => $defaults?->documentTemplateId,
                'localeId' => $defaults?->localeId,
                'currencyId' => $defaults?->currencyId,
                'customerGroupId' => $defaults?->customerGroupId,
            ],
            'templates' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'directory' => (string) $row['template']],
                $this->connection->fetchAllAssociative('SELECT id, name, template FROM s_core_templates ORDER BY name, id')
            ),
            'pageGroups' => array_map(
                static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'name' => (string) $row['name'],
                    'active' => (int) $row['active'] === 1,
                    // Only such a group depends on the shop; the others are in every shop
                    'replaces' => $row['replaces'] !== null ? (string) $row['replaces'] : null,
                ],
                $this->connection->fetchAllAssociative('SELECT g.id, g.name, g.active, m.name AS replaces FROM s_cms_static_groups g LEFT JOIN s_cms_static_groups m ON m.id = g.mapping_id ORDER BY g.id')
            ),
            'installation' => [
                'host' => $request->getHttpHost(),
                'basePath' => $request->getBasePath(),
                'secure' => $request->isSecure(),
                'adminPath' => $this->paths->getAdminPath(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shops/{id}', methods: ['GET'], name: 'shops.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Creates a shop or, with "mainId", a language shop. An active one is reachable at once: 409 (code
     * "confirm_changes") until "confirmed" is true.
     */
    #[AdminRoute(path: '/shops', methods: ['POST'], name: 'shops.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        [$body, $confirmed] = self::body($request);
        [$id, $created] = $this->connection->transactional(function () use ($body, $confirmed, $request, $context): array {
            $shops = $this->reader->all(true);
            [$shop, $attributes] = $this->input($body, null, $shops, $context);
            ShopConsequences::assertConfirmed($this->consequences->find(null, $shop, $shops, $request), $confirmed);
            $id = $this->writer->save($shop);
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $attributes);

            return [$id, $shop];
        });

        return ResponseFactory::json($this->load($id, $context, $this->writer->clearCaches(null, $created)), 201);
    }

    /**
     * Changes a shop; fields that are not sent keep their value. A change that affects customers answers 409 (code
     * "confirm_changes") until "confirmed" is true; a critical one then needs the password (403, "password_required").
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shops/{id}', methods: ['PUT'], name: 'shops.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        [$body, $confirmed] = self::body($request);
        [$old, $new] = $this->connection->transactional(function () use ($id, $body, $confirmed, $request, $context): array {
            $shops = $this->reader->all(true);
            $stored = self::find($shops, $id);
            $body = ChangeGuard::check(self::fingerprint($stored, $this->attributes($id, $context)), $body);
            [$shop, $attributes] = $this->input($body, $stored, $shops, $context);
            $consequences = $this->consequences->find($stored, $shop, $shops, $request);
            ShopConsequences::assertConfirmed($consequences, $confirmed);
            if (ShopConsequences::areCritical($consequences)) {
                $this->passwordConfirmation->require($context);
            }
            $this->writer->save($shop);
            if ($attributes !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $attributes);
            }

            return [$stored, $shop];
        });

        return $this->load($id, $context, $this->writer->clearCaches($old, $new));
    }

    /**
     * Deletes a shop with its settings and translations. The default shop and the first shop stay (409, code
     * "default_shop"). A shop with orders, customers or content of its own answers 409 (code "in_use"); ?force=1 confirms
     * that its settings and assignments are deleted as well. An active shop needs the password.
     */
    #[AdminRoute(path: '/shops/{id}', methods: ['DELETE'], name: 'shops.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $deleted = $this->connection->transactional(function () use ($id, $force, $context): ShopData {
            $shop = self::find($this->reader->all(true), $id);
            if (self::isProtected($shop)) {
                throw new ProblemException(409, 'Conflict', 'The default shop cannot be deleted.', extensions: ['code' => 'default_shop']);
            }
            $this->usageCheck->assertDeletable('shop', $id, $force, $context);
            if ($shop->active) {
                $this->passwordConfirmation->require($context);
            }
            $this->writer->delete($id);

            return $shop;
        });
        $this->writer->clearCaches($deleted, null);

        return ResponseFactory::noContent();
    }

    /**
     * @return array{0: array<string, mixed>, 1: bool} body and whether the consequences are confirmed
     */
    private static function body(Request $request): array
    {
        $body = JsonBody::decode($request);
        $confirmed = $body['confirmed'] ?? false;
        if (!\is_bool($confirmed)) {
            throw ProblemException::badRequest('"confirmed" must be true or false.');
        }
        unset($body['confirmed']);

        return [$body, $confirmed];
    }

    /**
     * @param array<string, mixed> $body
     * @param array<int, ShopData> $shops
     *
     * @return array{0: ShopData, 1: array<string, mixed>} the shop and its free text fields
     */
    private function input(array $body, ?ShopData $stored, array $shops, AdminApiContext $context): array
    {
        $attributes = $body['attributes'] ?? [];
        unset($body['attributes']);
        $checked = $this->attributeForm->validate($this->attributeFields($context), $attributes, 'attributes.', self::ATTRIBUTE_TABLE, $stored?->id, $context);
        $shop = $this->validation->read($body, $stored, $shops, $checked['errors']);
        ShopValidation::assertAddressFree($shop, $stored, $shops);

        return [$shop, $checked['values']];
    }

    /**
     * @param list<ShopWriter::NOTICE_*> $notices
     *
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context, array $notices = []): array
    {
        $shops = $this->reader->all();
        $shop = self::find($shops, $id);
        $attributes = $this->attributes($id, $context);

        return ['id' => $id] + $shop->values() + [
            'attributes' => (object) $attributes,
            'changed' => self::fingerprint($shop, $attributes),
            'default' => $shop->default,
            // The default shop stays a main shop and cannot be deleted
            'protected' => self::isProtected($shop),
            'url' => self::url($shop, $shops),
            'languageShops' => array_values(array_map(
                static fn (ShopData $child): array => ['id' => (int) $child->id, 'name' => $child->name, 'active' => $child->active, 'url' => self::url($child, $shops)],
                array_filter($shops, static fn (ShopData $child): bool => $child->mainId === $id)
            )),
            'notices' => $notices,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(int $id, AdminApiContext $context): array
    {
        return $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $this->attributeFields($context));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attributeFields(AdminApiContext $context): array
    {
        return $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * @param array<int, ShopData> $shops
     */
    private static function find(array $shops, int $id): ShopData
    {
        return $shops[$id] ?? throw ProblemException::notFound('Unknown shop.');
    }

    private static function isProtected(ShopData $shop): bool
    {
        return $shop->default || $shop->id === self::BASE_SHOP;
    }

    /**
     * @param array<int, ShopData> $shops
     */
    private static function url(ShopData $shop, array $shops): ?string
    {
        return ShopAddress::url($shop, $shops[(int) $shop->mainId] ?? null);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function fingerprint(ShopData $shop, array $attributes): string
    {
        return ChangeGuard::fingerprint($shop->values() + ['attributes' => $attributes]);
    }
}
