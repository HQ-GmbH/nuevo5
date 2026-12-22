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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\StockNotification\NotificationReader;
use Nuevo5\AdminApi\StockNotification\NotificationRetention;
use Shopware\Components\CacheManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who wants to know when an article is available again (docs/backend/stock-notifications.md). Privileges of the
 * resource "notification" as in the Ext JS backend.
 */
final class StockNotificationController
{
    public const MAX_IDS = 500;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * One row per article number; the subquery has aliases of its own.
     */
    private const ARTICLES = '(SELECT ordernumber, COUNT(*) AS registered, SUM(send = 0) AS waiting, MAX(date) AS last_registered FROM s_articles_notification GROUP BY ordernumber)';

    public function __construct(
        private readonly Connection $connection,
        private readonly NotificationReader $reader,
        private readonly NotificationRetention $retention,
        private readonly CacheManager $cacheManager,
    ) {
    }

    public static function articlesDefinition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('articleNumber', 'n.ordernumber', searchable: true),
            new ListColumn('article', 'a.name', searchable: true, slowSort: true),
            new ListColumn('waiting', 'n.waiting', ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('sent', '(n.registered - n.waiting)', ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('lastRegistered', 'n.last_registered', ListColumn::TYPE_DATETIME, slowSort: true),
            new ListColumn('stock', 'd.instock', ListColumn::TYPE_INTEGER, slowSort: true),
        ], '-waiting', 'n.ordernumber');
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'n.id', ListColumn::TYPE_INTEGER),
            new ListColumn('date', 'n.date', ListColumn::TYPE_DATETIME, slowSort: true),
            new ListColumn('email', 'n.mail', searchable: true, slowSort: true),
            new ListColumn('articleNumber', 'n.ordernumber', searchable: true),
            new ListColumn('article', 'a.name', searchable: true, slowSort: true),
            new ListColumn('sent', '(n.send <> 0)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('sentAt', 'n.sent_at', ListColumn::TYPE_DATETIME, slowSort: true),
            new ListColumn('shopId', 'CAST(n.language AS UNSIGNED)', ListColumn::TYPE_INTEGER, sortable: false),
        ], '-date', 'n.id');
    }

    /**
     * Numbers of registrations, state of the cron job that sends the mails, and how long registrations are kept.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/stock-notifications/overview', methods: ['GET'], name: 'stock_notifications.overview', acl: 'notification:read')]
    public function overview(Request $request, AdminApiContext $context): array
    {
        return $this->reader->overview();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/stock-notifications/settings', methods: ['PUT'], name: 'stock_notifications.update_settings', acl: 'notification:delete')]
    public function updateSettings(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($body): void {
            $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ? FOR UPDATE', [NotificationRetention::SETTING]);
            $body = ChangeGuard::check(ChangeGuard::fingerprint(['retentionDays' => $this->retention->days()]), $body);
            $fields = new BodyFields($body, ['retentionDays']);
            $days = $fields->integer('retentionDays', 0, NotificationRetention::MAX_DAYS);
            $fields->assertValid();
            $this->retention->save($days);
        });
        $this->cacheManager->clearConfigCache();

        return $this->reader->overview();
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/stock-notifications/articles/schema', methods: ['GET'], name: 'stock_notifications.articles.schema', acl: 'notification:read')]
    public function articlesSchema(Request $request, AdminApiContext $context): array
    {
        return self::articlesDefinition()->describe();
    }

    /**
     * Articles people have registered for, with the number of those who still wait.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/stock-notifications/articles', methods: ['GET'], name: 'stock_notifications.articles.list', acl: 'notification:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('verfuegbarkeit-artikel', personalData: false)]
    public function articles(Request $request, AdminApiContext $context): array
    {
        $definition = self::articlesDefinition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('n.*', 'a.id AS article_id', 'a.name AS article', 'a.active', 'd.active AS variant_active', 'a.notification', 'd.additionaltext', 'd.instock', 'd.minpurchase')
            ->from(self::ARTICLES, 'n')
            ->leftJoin('n', 's_articles_details', 'd', 'd.ordernumber = n.ordernumber')
            ->leftJoin('d', 's_articles', 'a', 'a.id = d.articleID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(NotificationReader::article(...), $rows), $total, $query, $rows);
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/stock-notifications/schema', methods: ['GET'], name: 'stock_notifications.schema', acl: 'notification:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/stock-notifications', methods: ['GET'], name: 'stock_notifications.list', acl: 'notification:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('verfuegbarkeit-anmeldungen', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('n.*', 'a.id AS article_id', 'a.name AS article', 's.name AS shop')
            ->from('s_articles_notification', 'n')
            ->leftJoin('n', 's_articles_details', 'd', 'd.ordernumber = n.ordernumber')
            ->leftJoin('d', 's_articles', 'a', 'a.id = d.articleID')
            ->leftJoin('n', 's_core_shops', 's', 's.id = CAST(n.language AS UNSIGNED)');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result($this->reader->registrations($rows, $context), $total, $query, $rows);
    }

    #[AdminRoute(path: '/stock-notifications/{id}', methods: ['DELETE'], name: 'stock_notifications.delete', acl: 'notification:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if ($this->remove([(int) $request->attributes->get('id')]) === 0) {
            throw ProblemException::notFound('Unknown registration.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * @return array{deleted: int}
     */
    #[AdminRoute(path: '/stock-notifications/delete', methods: ['POST'], name: 'stock_notifications.delete_many', acl: 'notification:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        return ['deleted' => $this->remove(JsonBody::ids(JsonBody::decode($request), self::MAX_IDS))];
    }

    /**
     * The free text fields of a registration are deleted with it by the database.
     *
     * @param list<int> $ids
     */
    private function remove(array $ids): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM s_articles_notification WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
    }
}
