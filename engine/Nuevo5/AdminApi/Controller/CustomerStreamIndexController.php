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
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\CustomerSearchBundle\CustomerNumberSearchInterface;
use Shopware\Bundle\CustomerSearchBundleDBAL\Indexing\SearchIndexerInterface;
use Shopware\Components\Api\Resource\CustomerStream as StreamResource;
use Shopware\Components\CustomerStream\CustomerStreamCriteriaFactoryInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\CustomerStream\CustomerStream;
use Symfony\Component\HttpFoundation\Request;

/**
 * Indexing and charts of the customer streams (step C3a6b). The client calls the indexing in steps, as the Ext JS
 * backend does: first the customer search index ("Kunden analysieren"), then each dynamic stream.
 *
 * Privileges of the resource "customerstream" as in the Ext JS backend: "search_index" for the search index, "save"
 * for indexing a stream, "charts" for the charts, "read" for the state of the index.
 */
final class CustomerStreamIndexController
{
    public const BATCH_SIZE = 250;
    public const MAX_MONTHS = 120;

    /**
     * @param Closure(): StreamResource $streams
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $streams,
        private readonly SearchIndexerInterface $searchIndexer,
        private readonly CustomerStreamCriteriaFactoryInterface $criteriaFactory,
        private readonly CustomerNumberSearchInterface $search,
        private readonly ModelManager $models,
    ) {
    }

    /**
     * Customers, customers not analysed today, time of the oldest analysis (the "last analysis" of the Ext JS backend).
     *
     * @return array{customerCount: int, notIndexedCount: int, lastIndexTime: string|null}
     */
    #[AdminRoute(path: '/customer-streams/index-state', methods: ['GET'], name: 'customer_streams.index_state', acl: 'customerstream:read')]
    public function state(Request $request, AdminApiContext $context): array
    {
        $last = $this->connection->fetchOne('SELECT MIN(index_time) FROM s_customer_search_index');

        return [
            'customerCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user'),
            'notIndexedCount' => (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM s_user u WHERE NOT EXISTS (SELECT 1 FROM s_customer_search_index i WHERE i.id = u.id AND i.index_time >= ?)',
                [date('Y-m-d')]
            ),
            'lastIndexTime' => \is_string($last) && $last !== '' ? (new DateTimeImmutable($last))->format(DATE_ATOM) : null,
        ];
    }

    /**
     * One step of the customer analysis: the next customers after "lastId" (all with "full", else only those not
     * analysed today), ordered by id. The last step removes entries
     * of deleted customers.
     *
     * @return array{processed: int, lastId: int, finished: bool}
     */
    #[AdminRoute(path: '/customer-streams/search-index', methods: ['POST'], name: 'customer_streams.search_index', acl: 'customerstream:search_index')]
    public function searchIndex(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $lastId = $body['lastId'] ?? 0;
        $full = $body['full'] ?? false;
        if (!\is_int($lastId) || $lastId < 0 || !\is_bool($full)) {
            throw ProblemException::badRequest('"lastId" must be a whole number of at least 0, "full" a boolean.');
        }
        $sql = 'SELECT u.id FROM s_user u WHERE u.id > :lastId';
        $parameters = ['lastId' => $lastId];
        if (!$full) {
            $sql .= ' AND NOT EXISTS (SELECT 1 FROM s_customer_search_index i WHERE i.id = u.id AND i.index_time >= :today)';
            $parameters['today'] = date('Y-m-d');
        }
        $ids = array_map('intval', $this->connection->fetchFirstColumn($sql . ' ORDER BY u.id LIMIT ' . self::BATCH_SIZE, $parameters));
        if ($ids === []) {
            $this->searchIndexer->cleanupIndex();

            return ['processed' => 0, 'lastId' => $lastId, 'finished' => true];
        }
        $this->connection->executeStatement('DELETE FROM s_customer_search_index WHERE id IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
        $this->searchIndexer->populate($ids);

        return ['processed' => \count($ids), 'lastId' => max($ids), 'finished' => false];
    }

    /**
     * One step of indexing a dynamic stream: assigns the customers matching its stored conditions, from "offset" on.
     * The first step (offset 0) removes the old assignments. Static and frozen streams are not indexed ("indexed":
     * false), as in the Ext JS backend; a freeze time that has passed is reset first.
     *
     * @return array{indexed: bool, total: int, offset: int, finished: bool}
     */
    #[AdminRoute(path: '/customer-streams/{id}/index', methods: ['POST'], name: 'customer_streams.index', acl: 'customerstream:save', requirements: ['id' => '[1-9][0-9]{0,9}'])]
    public function indexStream(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $offset = JsonBody::decode($request)['offset'] ?? 0;
        if (!\is_int($offset) || $offset < 0) {
            throw ProblemException::badRequest('"offset" must be a whole number of at least 0.');
        }
        $stream = $this->models->find(CustomerStream::class, $id);
        if (!$stream instanceof CustomerStream) {
            throw ProblemException::notFound('Unknown customer stream.');
        }
        ($this->streams)()->indexStream($stream, $offset, self::BATCH_SIZE);
        $this->models->refresh($stream);
        if ($stream->isStatic() || $stream->getFreezeUp() !== null) {
            return ['indexed' => false, 'total' => 0, 'offset' => $offset, 'finished' => true];
        }
        $criteria = $this->criteriaFactory->createCriteria($id);
        $criteria->offset(0);
        $criteria->limit(1);
        $total = (int) $this->search->search($criteria)->getTotal();
        $next = $offset + self::BATCH_SIZE;

        return ['indexed' => true, 'total' => $total, 'offset' => $next, 'finished' => $next >= $total];
    }

    /**
     * Orders per month of all customers or of the customers of one stream: number, smallest and largest invoice amount
     * and average price of an article (in the default currency), as the chart of the Ext JS backend. Orders with
     * status -1 (cancelled) do not count.
     *
     * @return array{from: string, to: string, months: list<array{month: string, orderCount: int, minAmount: float, maxAmount: float, averageProductAmount: float}>}
     */
    #[AdminRoute(path: '/customer-streams/chart', methods: ['GET'], name: 'customer_streams.chart', acl: 'customerstream:charts', query: ['months', 'streamId'])]
    public function chart(Request $request, AdminApiContext $context): array
    {
        [$from, $months] = self::period($request);
        $streamId = $request->query->get('streamId');
        $join = '';
        $parameters = ['from' => $from->format('Y-m-d')];
        if ($streamId !== null) {
            if (!\is_string($streamId) || preg_match('/^[1-9]\d{0,9}$/', $streamId) !== 1) {
                throw ProblemException::badRequest('"streamId" must be a positive whole number.');
            }
            $join = 'INNER JOIN s_customer_streams_mapping m ON m.customer_id = o.userID AND m.stream_id = :streamId';
            $parameters['streamId'] = (int) $streamId;
        }
        $rows = $this->connection->fetchAllAssociativeIndexed(
            "SELECT DATE_FORMAT(o.ordertime, '%Y-%m') AS month, COUNT(DISTINCT o.id) AS orders,
                    MIN(o.invoice_amount / o.currencyFactor) AS min_amount, MAX(o.invoice_amount / o.currencyFactor) AS max_amount,
                    AVG(d.price / o.currencyFactor) AS product_avg
             FROM s_order o
             INNER JOIN s_order_details d ON d.orderID = o.id AND d.modus = 0
             " . $join . '
             WHERE o.status != -1 AND o.ordernumber IS NOT NULL AND o.ordernumber != \'0\' AND o.ordertime >= :from
             GROUP BY month',
            $parameters
        );
        $result = [];
        foreach ($months as $month) {
            $row = $rows[$month] ?? null;
            $result[] = [
                'month' => $month,
                'orderCount' => (int) ($row['orders'] ?? 0),
                'minAmount' => round((float) ($row['min_amount'] ?? 0), 2),
                'maxAmount' => round((float) ($row['max_amount'] ?? 0), 2),
                'averageProductAmount' => round((float) ($row['product_avg'] ?? 0), 2),
            ];
        }

        return ['from' => $from->format('Y-m-d'), 'to' => date('Y-m-d'), 'months' => $result];
    }

    /**
     * Sales per month for each stream and for customers in no stream, as the chart "Umsatz pro Stream" of the Ext JS
     * backend. A customer in several streams counts for each of them.
     *
     * @return array{from: string, to: string, streams: list<array{id: int, name: string}>, months: list<array{month: string, unassigned: float, streams: object}>}
     */
    #[AdminRoute(path: '/customer-streams/chart/amount-per-stream', methods: ['GET'], name: 'customer_streams.chart_per_stream', acl: 'customerstream:charts', query: ['months'])]
    public function amountPerStream(Request $request, AdminApiContext $context): array
    {
        [$from, $months] = self::period($request);
        $streams = array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $this->connection->fetchAllAssociative('SELECT id, name FROM s_customer_streams ORDER BY name, id')
        );
        $where = "o.status != -1 AND o.ordernumber IS NOT NULL AND o.ordernumber != '0' AND o.ordertime >= :from";
        $perStream = $this->connection->fetchAllAssociative(
            "SELECT DATE_FORMAT(o.ordertime, '%Y-%m') AS month, m.stream_id, SUM(o.invoice_amount / o.currencyFactor) AS amount
             FROM s_order o INNER JOIN s_customer_streams_mapping m ON m.customer_id = o.userID
             WHERE " . $where . ' GROUP BY month, m.stream_id',
            ['from' => $from->format('Y-m-d')]
        );
        $unassigned = $this->connection->fetchAllKeyValue(
            "SELECT DATE_FORMAT(o.ordertime, '%Y-%m') AS month, SUM(o.invoice_amount / o.currencyFactor) AS amount
             FROM s_order o
             WHERE " . $where . ' AND NOT EXISTS (SELECT 1 FROM s_customer_streams_mapping m WHERE m.customer_id = o.userID) GROUP BY month',
            ['from' => $from->format('Y-m-d')]
        );
        $byMonth = [];
        foreach ($perStream as $row) {
            $byMonth[(string) $row['month']][(string) $row['stream_id']] = round((float) $row['amount'], 2);
        }
        $result = [];
        foreach ($months as $month) {
            $amounts = [];
            foreach ($streams as $stream) {
                $amounts[(string) $stream['id']] = $byMonth[$month][(string) $stream['id']] ?? 0.0;
            }
            $result[] = ['month' => $month, 'unassigned' => round((float) ($unassigned[$month] ?? 0), 2), 'streams' => (object) $amounts];
        }

        return ['from' => $from->format('Y-m-d'), 'to' => date('Y-m-d'), 'streams' => $streams, 'months' => $result];
    }

    /**
     * The last "months" months up to the current one (default 12, at most 120).
     *
     * @return array{0: DateTimeImmutable, 1: list<string>}
     */
    private static function period(Request $request): array
    {
        $count = $request->query->get('months', '12');
        if (!\is_string($count) || preg_match('/^\d{1,3}$/', $count) !== 1 || (int) $count < 1 || (int) $count > self::MAX_MONTHS) {
            throw ProblemException::badRequest(sprintf('"months" must be between 1 and %d.', self::MAX_MONTHS));
        }
        $from = (new DateTimeImmutable('first day of this month midnight'))->modify('-' . ((int) $count - 1) . ' months');
        $months = [];
        for ($i = 0; $i < (int) $count; ++$i) {
            $months[] = $from->modify('+' . $i . ' months')->format('Y-m');
        }

        return [$from, $months];
    }
}
