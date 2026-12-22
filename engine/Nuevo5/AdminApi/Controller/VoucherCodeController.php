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
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Voucher\VoucherCodeRuns;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Voucher\Code;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Individual codes of a voucher: list with export, state of a code, creating codes (docs/backend/vouchers.md).
 *
 * States: "free", "reserved" (a customer has the code: assigned by the shop or sent with a newsletter) and "redeemed".
 */
final class VoucherCodeController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const RUN = self::ID + ['runId' => '[1-9][0-9]{0,9}'];

    /**
     * "cashed": 0 not redeemed, 1 redeemed, 2 sent with a newsletter
     */
    private const STATE = "(CASE WHEN c.cashed = 1 THEN 'redeemed' WHEN c.cashed <> 0 OR c.userID IS NOT NULL THEN 'reserved' ELSE 'free' END)";

    private const HANDED_OUT = 2;

    private const IN_CART = 'EXISTS (SELECT 1 FROM s_order_basket b WHERE b.articleID = c.id AND b.modus = 2 AND b.ordernumber = v.ordercode)';

    private const COLUMNS = 'c.id, c.code, ' . self::STATE . ' AS state, ' . self::IN_CART . ' AS in_cart, u.id AS customer_id, u.customernumber, u.firstname, u.lastname';

    private const FROM = 's_emarketing_voucher_codes c INNER JOIN s_emarketing_vouchers v ON v.id = c.voucherID LEFT JOIN s_user u ON u.id = c.userID';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly VoucherCodeRuns $runs,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'c.id', ListColumn::TYPE_INTEGER),
            new ListColumn('code', 'c.code', searchable: true),
            new ListColumn('state', self::STATE, operators: ['eq', 'in']),
            new ListColumn('customerId', 'c.userID', ListColumn::TYPE_INTEGER),
            new ListColumn('customerNumber', 'u.customernumber', searchable: true),
            new ListColumn('firstName', 'u.firstname', searchable: true),
            new ListColumn('lastName', 'u.lastname', searchable: true),
        ], 'id', 'c.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/vouchers/{id}/codes/schema', methods: ['GET'], name: 'vouchers.codes.schema', acl: 'voucher:read', requirements: self::ID)]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/vouchers/{id}/codes', methods: ['GET'], name: 'vouchers.codes.list', acl: 'voucher:read', requirements: self::ID, query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('gutscheincodes', personalData: true, acl: 'voucher:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $voucherId = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT 1 FROM s_emarketing_vouchers WHERE id = ?', [$voucherId]) === false) {
            throw ProblemException::notFound('Unknown voucher.');
        }
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()->select(self::COLUMNS)->from(self::FROM);
        $builder->where('c.voucherID = ' . $builder->createNamedParameter($voucherId, ParameterType::INTEGER));
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(self::present(...), $rows), $total, $query, $rows);
    }

    /**
     * Marks a code as redeemed or takes it back: {"redeemed": true}. A code taken back belongs to its customer or, if
     * none is known, counts as handed out; so it is never given to somebody else.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/vouchers/{id}/codes/{codeId}', methods: ['PUT'], name: 'vouchers.codes.update', acl: 'voucher:generate', requirements: self::ID + ['codeId' => '[1-9][0-9]{0,9}'])]
    public function update(Request $request, AdminApiContext $context): array
    {
        $voucherId = (int) $request->attributes->get('id');
        $codeId = (int) $request->attributes->get('codeId');
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['redeemed']);
        $redeemed = $body['redeemed'] ?? null;
        if (!\is_bool($redeemed)) {
            $errors[] = ['field' => 'redeemed', 'code' => $redeemed === null ? 'required' : 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $this->connection->beginTransaction();
        try {
            $stored = $this->connection->fetchAssociative('SELECT userID, cashed FROM s_emarketing_voucher_codes WHERE id = ? AND voucherID = ? FOR UPDATE', [$codeId, $voucherId]);
            $code = $stored !== false ? $this->models->find(Code::class, $codeId) : null;
            if ($stored === false || !$code instanceof Code) {
                throw ProblemException::notFound('Unknown code.');
            }
            if ($redeemed !== ((int) $stored['cashed'] === 1)) {
                $this->models->refresh($code);
                $code->setCashed(match (true) {
                    $redeemed === true => 1,
                    $stored['userID'] === null => self::HANDED_OUT,
                    default => 0,
                });
                $this->models->flush();
            }
            $this->models->detach($code);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }

        return self::present($this->connection->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE c.id = ?', [$codeId]) ?: throw ProblemException::notFound('Unknown code.'));
    }

    /**
     * Creates codes: {"mode": "append"|"replace", "count": 100, "pattern": "SUMMER-%s%s%s%s%d%d%d%d"}. Small numbers are
     * finished with the answer, larger ones go on in the background.
     */
    #[AdminRoute(path: '/vouchers/{id}/codes/runs', methods: ['POST'], name: 'vouchers.codes.create', acl: 'voucher:generate', requirements: self::ID)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['mode', 'count', 'pattern']);
        $mode = $body['mode'] ?? null;
        if ($mode !== VoucherCodeRuns::APPEND && $mode !== VoucherCodeRuns::REPLACE) {
            $errors[] = ['field' => 'mode', 'code' => $mode === null ? 'required' : 'option'];
        }
        $count = $body['count'] ?? null;
        if (!\is_int($count)) {
            $errors[] = ['field' => 'count', 'code' => $count === null ? 'required' : 'type'];
        } elseif ($count < 1 || $count > VoucherCodeRuns::MAX_CODES) {
            $errors[] = ['field' => 'count', 'code' => $count < 1 ? 'min' : 'max'];
        }
        $pattern = $body['pattern'] ?? null;
        if ($pattern !== null && !\is_string($pattern)) {
            $errors[] = ['field' => 'pattern', 'code' => 'type'];
        } elseif ($pattern !== null && \strlen($pattern) > 255) {
            $errors[] = ['field' => 'pattern', 'code' => 'length'];
        }
        if ($errors !== [] || !\is_string($mode) || !\is_int($count) || ($pattern !== null && !\is_string($pattern))) {
            throw ProblemException::invalidFields($errors);
        }

        return ResponseFactory::json($this->runs->start((int) $request->attributes->get('id'), $mode, $count, $pattern !== null ? trim($pattern) : null), Response::HTTP_CREATED);
    }

    /**
     * Stops a run for good. The codes created so far stay.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/vouchers/{id}/codes/runs/{runId}/cancel', methods: ['POST'], name: 'vouchers.codes.cancel', acl: 'voucher:generate', requirements: self::RUN)]
    public function cancel(Request $request, AdminApiContext $context): array
    {
        return $this->runs->cancel((int) $request->attributes->get('id'), (int) $request->attributes->get('runId'));
    }

    /**
     * Continues a run that stopped after an error.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/vouchers/{id}/codes/runs/{runId}/resume', methods: ['POST'], name: 'vouchers.codes.resume', acl: 'voucher:generate', requirements: self::RUN)]
    public function resume(Request $request, AdminApiContext $context): array
    {
        return $this->runs->resume((int) $request->attributes->get('id'), (int) $request->attributes->get('runId'));
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $allowed
     *
     * @return list<array{field: string, code: string}>
     */
    private static function unknown(array $body, array $allowed): array
    {
        return array_map(static fn (string $name): array => ['field' => $name, 'code' => 'unknown'], array_values(array_diff(array_map(strval(...), array_keys($body)), $allowed)));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'state' => (string) $row['state'],
            'inCart' => (int) $row['in_cart'] === 1,
            // Null without a customer or if the account was deleted
            'customerId' => $row['customer_id'] !== null ? (int) $row['customer_id'] : null,
            'customerNumber' => $row['customernumber'] !== null ? (string) $row['customernumber'] : null,
            'firstName' => $row['firstname'] !== null ? (string) $row['firstname'] : null,
            'lastName' => $row['lastname'] !== null ? (string) $row['lastname'] : null,
        ];
    }
}
