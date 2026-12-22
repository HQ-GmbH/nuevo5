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

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\NotFound\NotFoundAddress;
use Nuevo5\AdminApi\NotFound\NotFoundLog;
use Nuevo5\AdminApi\NotFound\NotFoundRedirects;
use Nuevo5\AdminApi\NotFound\NotFoundSettings;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages visitors did not find, and redirects for them (docs/backend/not-found-pages.md).
 */
final class NotFoundPageController
{
    public const MAX_IDS = 500;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly NotFoundLog $log,
        private readonly NotFoundSettings $settings,
        private readonly NotFoundRedirects $redirects,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            // As the list shows it, so that a copied address is found
            new ListColumn('path', "CONCAT('/', n.path, IF(n.parameters = '', '', '?'), n.parameters)", searchable: true, slowSort: true),
            new ListColumn('hits', 'n.hits', ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('firstSeenAt', 'n.first_seen_at', ListColumn::TYPE_DATETIME),
            new ListColumn('lastSeenAt', 'n.last_seen_at', ListColumn::TYPE_DATETIME),
            new ListColumn('referer', 'n.referer', searchable: true, slowSort: true),
            new ListColumn('shopId', 'n.shop_id', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('redirected', '(n.redirect_to IS NOT NULL)', ListColumn::TYPE_BOOLEAN, sortable: false),
        ], '-hits', 'n.id');
    }

    /**
     * @return array{active: bool, retentionDays: int, entries: int, maxEntries: int, changed: string}
     */
    #[AdminRoute(path: '/not-found-pages/overview', methods: ['GET'], name: 'not_found_pages.overview', acl: 'systeminfo:read')]
    public function overview(Request $request, AdminApiContext $context): array
    {
        return $this->state();
    }

    /**
     * {"active": true, "retentionDays": 30, "changed": …}
     *
     * @return array{active: bool, retentionDays: int, entries: int, maxEntries: int, changed: string}
     */
    #[AdminRoute(path: '/not-found-pages/settings', methods: ['PUT'], name: 'not_found_pages.update_settings', acl: 'systeminfo:update')]
    public function updateSettings(Request $request, AdminApiContext $context): array
    {
        $this->settings->save(JsonBody::decode($request));

        return $this->state();
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/not-found-pages/schema', methods: ['GET'], name: 'not_found_pages.schema', acl: 'systeminfo:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/not-found-pages', methods: ['GET'], name: 'not_found_pages.list', acl: 'systeminfo:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('nicht-gefundene-seiten', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->rows();
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result($this->present($rows), $total, $query, $rows);
    }

    /**
     * {"type": "article", "targetId": 5}: visitors of the address go to this page from now on.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/not-found-pages/{id}/redirect', methods: ['PUT'], name: 'not_found_pages.redirect', acl: 'systeminfo:update', requirements: self::ID)]
    public function redirect(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $fields = new BodyFields($body = JsonBody::decode($request), ['type', 'targetId']);
        $type = $body['type'] ?? null;
        if (!\is_string($type) || !\in_array($type, NotFoundRedirects::types(), true)) {
            $fields->error('type', $type === null ? 'required' : 'option');
        }
        $targetId = $fields->id('targetId', true);
        $fields->assertValid();
        $this->redirects->create($id, (string) $type, (int) $targetId);

        return $this->one($id);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/not-found-pages/{id}/redirect', methods: ['DELETE'], name: 'not_found_pages.redirect.delete', acl: 'systeminfo:update', requirements: self::ID)]
    public function removeRedirect(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->redirects->remove($id);

        return $this->one($id);
    }

    /**
     * Redirects stay.
     *
     * @return array{deleted: int}
     */
    #[AdminRoute(path: '/not-found-pages/delete', methods: ['POST'], name: 'not_found_pages.delete_many', acl: 'systeminfo:update')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $ids = JsonBody::ids(JsonBody::decode($request), self::MAX_IDS);

        return ['deleted' => (int) $this->connection->executeStatement('DELETE FROM ' . NotFoundLog::TABLE . ' WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER])];
    }

    /**
     * All entries without a redirect.
     */
    #[AdminRoute(path: '/not-found-pages', methods: ['DELETE'], name: 'not_found_pages.clear', acl: 'systeminfo:update')]
    public function clear(Request $request, AdminApiContext $context): Response
    {
        $this->connection->executeStatement('DELETE FROM ' . NotFoundLog::TABLE . ' WHERE redirect_to IS NULL');

        return ResponseFactory::noContent();
    }

    /**
     * @return array{active: bool, retentionDays: int, entries: int, maxEntries: int, changed: string}
     */
    private function state(): array
    {
        return $this->settings->values() + ['entries' => $this->log->count(), 'maxEntries' => NotFoundLog::MAX_ENTRIES, 'changed' => $this->settings->changed()];
    }

    private function rows(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('n.*', 's.name AS shop')
            ->from(NotFoundLog::TABLE, 'n')
            ->leftJoin('n', 's_core_shops', 's', 's.id = n.shop_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function one(int $id): array
    {
        $rows = $this->rows()->where('n.id = :id')->setParameter('id', $id)->executeQuery()->fetchAllAssociative();

        return $this->present($rows)[0] ?? throw ProblemException::notFound('Unknown address.');
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $targets = $this->redirects->targets($rows);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'path' => '/' . $row['path'] . ($row['parameters'] !== '' ? '?' . $row['parameters'] : ''),
            'hits' => (int) $row['hits'],
            'firstSeenAt' => (new DateTimeImmutable((string) $row['first_seen_at']))->format(\DATE_ATOM),
            'lastSeenAt' => (new DateTimeImmutable((string) $row['last_seen_at']))->format(\DATE_ATOM),
            'referer' => $row['referer'] !== null ? (string) $row['referer'] : null,
            'shopId' => (int) $row['shop_id'],
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            'redirected' => $row['redirect_to'] !== null,
            'redirectable' => $row['parameters'] === '' && $row['path'] !== '' && !NotFoundAddress::isRemoved((string) $row['path']),
            'redirect' => $targets[(int) $row['id']] ?? null,
        ], $rows);
    }
}
