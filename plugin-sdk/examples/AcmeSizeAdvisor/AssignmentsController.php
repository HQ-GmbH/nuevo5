<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tables of articles, for the tab, the card and the actions.
 */
final class AssignmentsController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * As many as an action of a list may send
     */
    private const MAX_ARTICLES = 500;

    public function __construct(private readonly SizeTables $tables, private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/articles/{id}', methods: ['GET'], name: 'plugin.acme_size_advisor.article', acl: 'acme_size_advisor:read', requirements: self::ID)]
    public function article(Request $request, AdminApiContext $context): array
    {
        return ['tableId' => $this->tables->ofArticle((int) $request->attributes->get('id')), 'tables' => $this->tables->options()];
    }

    /**
     * Table for one or many articles; "tableId": null removes it.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/assign', methods: ['POST'], name: 'plugin.acme_size_advisor.assign', acl: 'acme_size_advisor:update')]
    public function assign(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $ids = JsonBody::ids($body, self::MAX_ARTICLES);
        $tableId = $body['tableId'] ?? null;
        if ($tableId === null) {
            return ['done' => $this->tables->remove($ids), 'missing' => []];
        }
        if (!\is_int($tableId) || !$this->tables->exists($tableId)) {
            throw ProblemException::invalidFields([['field' => 'tableId', 'code' => 'not_found']]);
        }
        $missing = $this->tables->assign($ids, $tableId);

        return ['done' => \count($ids) - \count($missing), 'missing' => $missing];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/orders/{id}', methods: ['GET'], name: 'plugin.acme_size_advisor.order', acl: 'acme_size_advisor:read', requirements: self::ID)]
    public function order(Request $request, AdminApiContext $context): array
    {
        // What was ordered is data of the order: the right of the plugin alone must not show it
        if (!$context->isAllowed('order', 'read')) {
            throw ProblemException::forbidden();
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT d.id, d.articleordernumber, d.name, t.name AS table_name
             FROM s_order_details d
             LEFT JOIN acme_size_table_article a ON a.article_id = d.articleID
             LEFT JOIN acme_size_table t ON t.id = a.table_id
             WHERE d.orderID = ? AND d.modus = 0 ORDER BY d.id LIMIT 200',
            [(int) $request->attributes->get('id')]
        );

        return ['data' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'], 'number' => (string) $row['articleordernumber'], 'name' => (string) $row['name'], 'table' => $row['table_name'],
        ], $rows)];
    }
}
