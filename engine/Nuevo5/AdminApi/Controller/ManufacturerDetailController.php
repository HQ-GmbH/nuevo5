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

use Closure;
use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ManufacturerInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Legal\GpsrCheck;
use Shopware\Components\Api\Resource\Manufacturer as ManufacturerResource;
use Shopware\Models\Media\Media;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * One manufacturer: master data, logo, SEO texts, manufacturer details for product safety (GPSR) and free text fields
 * (docs/backend/manufacturers.md). Saves through the manufacturer resource of the REST API, so the events of the core
 * run as before, and renews the pages and SEO URLs of the shop.
 *
 * The GPSR details are free text fields of the core (migration 3030); here they are fields of their own and not part
 * of "attributes".
 */
final class ManufacturerDetailController
{
    private const TABLE = 's_articles_supplier_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * @param Closure(): ManufacturerResource $manufacturers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $manufacturers,
        private readonly AttributeForm $attributes,
        private readonly MediaLibrary $media,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/manufacturers/{id}', methods: ['GET'], name: 'manufacturers.detail', acl: 'supplier:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $request, $context);
    }

    #[AdminRoute(path: '/manufacturers', methods: ['POST'], name: 'manufacturers.create', acl: 'supplier:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->save(null, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->load($id, $request, $context), 201);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read; 409 if someone else saved in the meantime,
     * unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/manufacturers/{id}', methods: ['PUT'], name: 'manufacturers.update', acl: 'supplier:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->save($id, JsonBody::decode($request), $context);

        return $this->load($id, $request, $context);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function save(?int $id, array $body, AdminApiContext $context): int
    {
        $resource = ($this->manufacturers)();
        $this->connection->beginTransaction();
        try {
            $stored = null;
            if ($id !== null) {
                $stored = $this->connection->fetchAssociative('SELECT name, img, changed FROM s_articles_supplier WHERE id = ? FOR UPDATE', [$id]);
                if ($stored === false) {
                    throw ProblemException::notFound('Unknown manufacturer.');
                }
                $body = ChangeGuard::check(ManufacturerController::dateTime($stored['changed']), $body, 'The manufacturer was changed in the meantime.');
            }

            $checked = ManufacturerInput::check($body, $id === null);
            $fields = $this->attributeFields($context);
            $attributes = $this->attributes->validate($fields, $checked['attributes'], 'attributes.', self::TABLE, $id ?? 0, $context);
            $errors = [...$checked['errors'], ...$attributes['errors']];

            // The columns of link and logo cannot be null
            $params = ['changed' => new DateTime()];
            foreach ($checked['values'] as $name => $value) {
                if ($name !== 'logo') {
                    $params[$name] = $name === 'link' ? (string) $value : $value;
                }
            }
            $logo = $checked['values']['logo'] ?? null;
            if (\array_key_exists('logo', $checked['values']) && $logo !== ($stored['img'] ?? null)) {
                $medium = $logo !== null ? $this->media->byPaths([$logo])[$logo] ?? null : null;
                if ($logo !== null && ($medium === null || $medium['albumId'] === MediaLibrary::TRASH_ALBUM_ID)) {
                    $errors[] = ['field' => 'logo', 'code' => 'not_found'];
                } elseif ($medium !== null && $medium['type'] !== Media::TYPE_IMAGE) {
                    $errors[] = ['field' => 'logo', 'code' => 'not_image'];
                }
                $params['image'] = ['mediaId' => $medium['mediaId'] ?? null];
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }

            if ($id === null) {
                $id = $resource->create($params)->getId();
            } else {
                // The resource demands the name with every change
                $resource->update($id, $params + ['name' => (string) ($stored['name'] ?? '')]);
            }
            $columns = $checked['gpsr'] + $attributes['values'];
            if ($columns !== []) {
                $this->attributes->persist(self::TABLE, $id, $columns);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $resource->getManager()->clear();
            throw $exception;
        }
        $this->refreshShop($id);

        return $id;
    }

    /**
     * Article pages show name, logo and GPSR details; the page of the manufacturer belongs to the main category of
     * the shop and may have no articles.
     */
    private function refreshShop(int $id): void
    {
        $this->refresh->articles(array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT id FROM s_articles WHERE supplierID = ? LIMIT ' . (ContentRefresh::MAX_SINGLE + 1),
            [$id]
        )));
        foreach (ManufacturerController::shopCategories($this->connection) as $categoryId) {
            $this->refresh->category($categoryId);
        }
        $this->refresh->seo('manufacturer', $id);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, Request $request, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT s.name, s.img, s.link, s.description, s.meta_title, s.meta_description, s.meta_keywords, s.changed,
                (SELECT COUNT(*) FROM s_articles a WHERE a.supplierID = s.id) AS articles,
                ' . GpsrCheck::NO_ADDRESS . ' AS no_address, ' . GpsrCheck::NO_EMAIL . ' AS no_email,
                ' . GpsrCheck::NO_RESPONSIBLE_PERSON . ' AS no_rp
             FROM s_articles_supplier s
             LEFT JOIN s_articles_supplier_attributes sa ON sa.supplierID = s.id
             WHERE s.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown manufacturer.');
        }
        $logo = self::text($row['img']);

        return [
            'id' => $id,
            'name' => (string) $row['name'],
            'link' => self::text($row['link']),
            'description' => self::text($row['description']),
            'metaTitle' => self::text($row['meta_title']),
            'metaDescription' => self::text($row['meta_description']),
            'metaKeywords' => self::text($row['meta_keywords']),
            'logo' => $logo,
            // Missing in the media manager or on another server: null, the path stays stored
            'logoMedium' => $logo !== null ? $this->media->byPaths([$logo])[$logo] ?? null : null,
            'articles' => (int) $row['articles'],
            'gpsr' => $this->gpsr($id),
            'gpsrMissing' => GpsrCheck::missing($row),
            'gpsrActive' => (new GpsrCheck($this->connection))->isActive(),
            'attributes' => (object) $this->attributes->values(self::TABLE, $id, $this->attributeFields($context)),
            'shopPages' => $this->shopPages($id, $request),
            'changed' => ManufacturerController::dateTime($row['changed']),
        ];
    }

    /**
     * @return array<string, string|bool|null>
     */
    private function gpsr(int $id): array
    {
        $fields = [];
        foreach (ManufacturerInput::GPSR_COLUMNS as $name => $column) {
            $fields[] = ['name' => $column, 'type' => $name === 'outsideEu' ? ConfigFieldMapper::TYPE_BOOLEAN : ConfigFieldMapper::TYPE_TEXT];
        }
        $stored = $this->attributes->values(self::TABLE, $id, $fields);
        $values = [];
        foreach (ManufacturerInput::GPSR_COLUMNS as $name => $column) {
            $values[$name] = $name === 'outsideEu' ? $stored[$column] === true : self::text($stored[$column]);
        }

        return $values;
    }

    /**
     * Free text fields without the GPSR details.
     *
     * @return list<array<string, mixed>>
     */
    private function attributeFields(AdminApiContext $context): array
    {
        return array_values(array_filter(
            $this->attributes->describe(self::TABLE, $context->getIdentity()->locale ?? null)['fields'],
            static fn (array $field): bool => !\in_array($field['name'], ManufacturerInput::GPSR_COLUMNS, true)
        ));
    }

    /**
     * Address of the page of the manufacturer in every active shop. "seo" is false if the shop has no SEO URL for it.
     *
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    private function shopPages(int $id, Request $request): array
    {
        $paths = $this->connection->fetchAllKeyValue(
            'SELECT subshopID, path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1 ORDER BY id',
            ['sViewport=listing&sAction=manufacturer&sSupplier=' . $id]
        );
        $repository = ($this->manufacturers)()->getManager()->getRepository(Shop::class);
        $pages = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY `default` DESC, position, id') as $shopId) {
            $shop = $repository->getActiveById((int) $shopId);
            if ($shop === null) {
                continue;
            }
            $host = (string) $shop->getHost();
            $base = ($host !== '' ? ($shop->getSecure() ? 'https://' : 'http://') . $host : $request->getSchemeAndHttpHost())
                . rtrim((string) $shop->getBaseUrl(), '/');
            $path = $paths[$shopId] ?? null;
            $pages[] = [
                'shopId' => (int) $shopId,
                'shop' => (string) $shop->getName(),
                'url' => $base . '/' . ($path !== null ? ltrim($path, '/') : 'listing/manufacturer/sSupplier/' . $id),
                'seo' => $path !== null,
            ];
        }

        return $pages;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? $value : null;
    }
}
