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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;

/**
 * Orders of a customer (step C3a4, docs/BACKEND-ARCHITEKTUR.md), as the tab "Orders" of the customer window of the
 * Ext JS backend (Shopware_Controllers_Backend_Customer::getOrdersAction and getOrderChartAction): list with search,
 * sorting and paging, sales per month for the chart.
 *
 * Like there, orders with status -1 (cancelled) and 4 (cancelled/rejected) are left out, and
 * amounts are the invoice amounts of the orders without currency conversion.
 *
 * Privileges: resource "customer" "detail" and resource "order" "read".
 */
final class CustomerOrderController
{
    public const MAX_LIMIT = 100;

    /**
     * Longest range of the chart, in months.
     */
    public const MAX_MONTHS = 120;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const HIDDEN_STATUS = [-1, 4];

    /**
     * Sort keys of the list and their SQL expressions.
     */
    private const SORT = [
        'orderTime' => 'o.ordertime',
        'number' => 'o.ordernumber',
        'invoiceAmount' => 'o.invoice_amount',
        'orderStatus' => 'o.status',
        'paymentStatus' => 'o.cleared',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly Shopware_Components_Translation $translation,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    #[AdminRoute(path: '/customers/{id}/orders', methods: ['GET'], name: 'customers.orders.list', acl: 'customer:detail', requirements: self::ID, query: ['limit', 'page', 'search', 'sort'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $customerId = $this->customer($request, $context);
        $query = $request->query;
        $limit = self::intParameter($query->get('limit'), 20, 'limit');
        $page = self::intParameter($query->get('page'), 1, 'page');
        if ($limit > self::MAX_LIMIT) {
            throw ProblemException::badRequest(sprintf('limit must be between 1 and %d.', self::MAX_LIMIT));
        }
        $sortParameter = (string) $query->get('sort', '-orderTime');
        $descending = str_starts_with($sortParameter, '-');
        $sortKey = ltrim($sortParameter, '-');
        if (!isset(self::SORT[$sortKey])) {
            throw ProblemException::badRequest('sort must be one of: ' . implode(', ', array_keys(self::SORT)) . ' (prefix "-" for descending).');
        }

        $where = 'o.userID = :customer AND o.status NOT IN (:hidden)';
        $parameters = ['customer' => $customerId, 'hidden' => self::HIDDEN_STATUS];
        $types = ['hidden' => ArrayParameterType::INTEGER];
        $search = trim((string) $query->get('search', ''));
        if ($search !== '') {
            if (mb_strlen($search) > 100) {
                throw ProblemException::badRequest('search is longer than 100 characters.');
            }
            // Like the Ext JS backend: order number, payment and dispatch name from the start, amount with "," or "." as any character
            $where .= ' AND (o.ordernumber LIKE :prefix OR p.description LIKE :prefix OR d.name LIKE :prefix OR o.invoice_amount LIKE :amount)';
            $escaped = addcslashes($search, '\\%_');
            $parameters['prefix'] = $escaped . '%';
            $parameters['amount'] = str_replace([',', '.'], '_', $escaped) . '%';
        }

        $from = 'FROM s_order o
             LEFT JOIN s_core_paymentmeans p ON p.id = o.paymentID
             LEFT JOIN s_premium_dispatch d ON d.id = o.dispatchID
             WHERE ' . $where;
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) ' . $from, $parameters, $types);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT o.id, o.ordernumber, o.ordertime, o.invoice_amount, o.currency, o.status, o.cleared,
                    o.paymentID, p.description AS payment_name, o.dispatchID, d.name AS dispatch_name ' . $from . '
             ORDER BY ' . self::SORT[$sortKey] . ($descending ? ' DESC' : ' ASC') . ', o.id' . ($descending ? ' DESC' : ' ASC') . '
             LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $parameters,
            $types
        );

        $locale = $context->getIdentity()->locale ?? null;
        $localeId = $locale instanceof Locale ? $locale->getId() : null;
        $statusNames = $this->statusNames();
        // Translated names as in the Ext JS backend (Shopware_Components_Translation::translatePaymentMethods etc.)
        $payments = $this->translations('config_payment', $localeId);
        $dispatches = $this->translations('config_dispatch', $localeId);

        $items = [];
        foreach ($rows as $row) {
            $paymentId = (int) $row['paymentID'];
            $dispatchId = (int) $row['dispatchID'];
            $items[] = [
                'id' => (int) $row['id'],
                'number' => (string) $row['ordernumber'],
                'orderTime' => $row['ordertime'] !== null ? (string) $row['ordertime'] : null,
                'invoiceAmount' => round((float) $row['invoice_amount'], 2),
                'currency' => (string) $row['currency'],
                'payment' => $row['payment_name'] !== null
                    ? ['id' => $paymentId, 'name' => self::translated($payments[$paymentId]['description'] ?? null, (string) $row['payment_name'])]
                    : null,
                'dispatch' => $row['dispatch_name'] !== null
                    ? ['id' => $dispatchId, 'name' => self::translated($dispatches[$dispatchId]['dispatch_name'] ?? null, (string) $row['dispatch_name'])]
                    : null,
                'orderStatus' => self::state($statusNames['state'], (int) $row['status']),
                'paymentStatus' => self::state($statusNames['payment'], (int) $row['cleared']),
            ];
        }

        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    /**
     * Sales per month between "from" and "to" (Y-m-d, default: the last twelve months up to today), every month of the
     * range included, also those without orders.
     *
     * @return array{from: string, to: string, months: list<array{month: string, amount: float, count: int}>}
     */
    #[AdminRoute(path: '/customers/{id}/orders/chart', methods: ['GET'], name: 'customers.orders.chart', acl: 'customer:detail', requirements: self::ID, query: ['from', 'to'])]
    public function chart(Request $request, AdminApiContext $context): array
    {
        $customerId = $this->customer($request, $context);
        $today = new DateTimeImmutable('today');
        $to = self::dateParameter($request->query->get('to'), $today, 'to');
        $from = self::dateParameter($request->query->get('from'), $to->modify('first day of this month')->modify('-11 months'), 'from');
        if ($from > $to) {
            throw ProblemException::badRequest('from must not be after to.');
        }
        $first = $from->modify('first day of this month');
        $last = $to->modify('first day of this month');
        $months = ((int) $last->format('Y') - (int) $first->format('Y')) * 12 + (int) $last->format('n') - (int) $first->format('n') + 1;
        if ($months > self::MAX_MONTHS) {
            throw ProblemException::badRequest(sprintf('The range must not be longer than %d months.', self::MAX_MONTHS));
        }

        $rows = $this->connection->fetchAllAssociative(
            "SELECT DATE_FORMAT(ordertime, '%Y-%m') AS month, SUM(invoice_amount) AS amount, COUNT(*) AS count
             FROM s_order
             WHERE userID = :customer AND status NOT IN (:hidden) AND ordertime >= :from AND ordertime < :until
             GROUP BY month",
            ['customer' => $customerId, 'hidden' => self::HIDDEN_STATUS, 'from' => $from->format('Y-m-d'), 'until' => $to->modify('+1 day')->format('Y-m-d')],
            ['hidden' => ArrayParameterType::INTEGER]
        );
        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[(string) $row['month']] = $row;
        }

        $result = [];
        for ($i = 0, $month = $first; $i < $months; ++$i, $month = $month->modify('+1 month')) {
            $key = $month->format('Y-m');
            $result[] = [
                'month' => $key,
                'amount' => round((float) ($byMonth[$key]['amount'] ?? 0), 2),
                'count' => (int) ($byMonth[$key]['count'] ?? 0),
            ];
        }

        return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'months' => $result];
    }

    /**
     * Checks the second privilege and that the customer exists; returns the customer id.
     */
    private function customer(Request $request, AdminApiContext $context): int
    {
        if (!$context->isAllowed('order', 'read')) {
            throw ProblemException::forbidden('Your role does not have the privilege to read orders.');
        }
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_user WHERE id = ?', [$id]) === false) {
            throw ProblemException::notFound('Unknown customer.');
        }
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }

        return $id;
    }

    /**
     * Translated names of the order and payment states, by group ("state", "payment") and id.
     *
     * @return array{state: array<int, string>, payment: array<int, string>}
     */
    private function statusNames(): array
    {
        // Same snippets as StateTranslatorService, read without saving missing ones
        $namespaces = [
            'state' => $this->snippets->getNamespace('backend/static/order_status'),
            'payment' => $this->snippets->getNamespace('backend/static/payment_status'),
        ];
        $names = ['state' => [], 'payment' => []];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, `group` FROM s_core_states') as $row) {
            $group = (string) $row['group'];
            if ($group !== 'state' && $group !== 'payment') {
                continue;
            }
            $name = (string) $row['name'];
            $names[$group][(int) $row['id']] = self::translated($namespaces[$group]->get($name), $name);
        }

        return $names;
    }

    /**
     * @param array<int, string> $names
     *
     * @return array{id: int, name: string}
     */
    private static function state(array $names, int $id): array
    {
        return ['id' => $id, 'name' => $names[$id] ?? (string) $id];
    }

    /**
     * Translations of payment or dispatch methods for the locale of the user, by id; empty without locale.
     *
     * @return array<int|string, mixed>
     */
    private function translations(string $type, ?int $localeId): array
    {
        if ($localeId === null) {
            return [];
        }
        $translations = $this->translation->readBatchWithFallback($localeId, $this->translation->getFallbackLocaleId($localeId), $type);

        return \is_array($translations) ? $translations : [];
    }

    private static function translated(mixed $translation, string $name): string
    {
        return \is_string($translation) && trim($translation) !== '' ? $translation : $name;
    }

    private static function intParameter(mixed $value, int $default, string $name): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (!\is_string($value) || preg_match('/^[1-9][0-9]{0,8}$/', $value) !== 1) {
            throw ProblemException::badRequest(sprintf('%s must be a positive integer.', $name));
        }

        return (int) $value;
    }

    private static function dateParameter(mixed $value, DateTimeImmutable $default, string $name): DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $date = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw ProblemException::badRequest(sprintf('%s must be a date in the form YYYY-MM-DD.', $name));
        }

        return $date;
    }
}
