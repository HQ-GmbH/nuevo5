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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Voucher\VoucherDetails;
use Nuevo5\AdminApi\Voucher\VoucherInput;
use Nuevo5\AdminApi\Voucher\VoucherWriter;
use Shopware_Components_Config;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vouchers: list, master data and deleting (docs/backend/vouchers.md). Privileges of the resource "voucher" as in the
 * Ext JS backend. The individual codes have a controller of their own ({@see VoucherCodeController}).
 */
final class VoucherController
{
    public const MAX_DELETE = 100;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MODE = "(CASE WHEN v.modus = 1 THEN 'individual' ELSE 'general' END)";

    public function __construct(
        private readonly Connection $connection,
        private readonly VoucherDetails $details,
        private readonly VoucherWriter $writer,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'v.id', ListColumn::TYPE_INTEGER),
            new ListColumn('description', 'v.description', searchable: true),
            new ListColumn('voucherCode', 'v.vouchercode', searchable: true),
            new ListColumn('orderCode', 'v.ordercode', searchable: true),
            new ListColumn('type', "COALESCE(v.voucher_type, '" . VoucherInput::NO_TYPE . "')", operators: ['eq', 'in']),
            new ListColumn('mode', self::MODE, operators: ['eq', 'in']),
            new ListColumn('status', VoucherDetails::STATUS, operators: ['eq', 'in'], slowSort: true),
            new ListColumn('value', 'v.value', ListColumn::TYPE_DECIMAL, searchable: true),
            new ListColumn('percental', '(v.percental = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('minimumCharge', 'v.minimumcharge', ListColumn::TYPE_DECIMAL),
            new ListColumn('shippingFree', '(v.shippingfree = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('numberOfUnits', 'v.numberofunits', ListColumn::TYPE_INTEGER),
            new ListColumn('redeemed', VoucherDetails::REDEEMED, ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('validFrom', 'v.valid_from', ListColumn::TYPE_DATE),
            new ListColumn('validTo', 'v.valid_to', ListColumn::TYPE_DATE),
            new ListColumn('shopId', 'v.subshopID', ListColumn::TYPE_INTEGER),
            new ListColumn('customerGroupId', 'v.customergroup', ListColumn::TYPE_INTEGER),
            new ListColumn('individualCode', 'vc.code', sortable: false, searchable: true, exists: 'FROM s_emarketing_voucher_codes vc WHERE vc.voucherID = v.id'),
        ], '-id', 'v.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/vouchers/schema', methods: ['GET'], name: 'vouchers.schema', acl: 'voucher:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/vouchers', methods: ['GET'], name: 'vouchers.list', acl: 'voucher:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('gutscheine', personalData: false, acl: 'voucher:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('v.*', VoucherDetails::REDEEMED . ' AS redeemed', VoucherDetails::STATUS . ' AS status', VoucherDetails::CURRENCY . ' AS currency', 's.name AS shop')
            ->from('s_emarketing_vouchers', 'v')
            ->leftJoin('v', 's_core_shops', 's', 's.id = v.subshopID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = [];
        foreach ($rows as $row) {
            $fields = VoucherDetails::fields($row);
            $data[] = [
                'id' => (int) $row['id'],
                'description' => $fields['description'],
                'type' => $fields['type'],
                'mode' => $fields['mode'],
                'voucherCode' => $fields['voucherCode'],
                'orderCode' => $fields['orderCode'],
                'status' => (string) $row['status'],
                'percental' => $fields['percental'],
                'value' => $fields['value'],
                'currency' => $row['currency'] !== null ? (string) $row['currency'] : null,
                'minimumCharge' => $fields['minimumCharge'],
                'shippingFree' => $fields['shippingFree'],
                'redeemed' => (int) $row['redeemed'],
                'numberOfUnits' => $fields['numberOfUnits'],
                'validFrom' => $fields['validFrom'],
                'validTo' => $fields['validTo'],
                'shopId' => $fields['shopId'],
                'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Tax rates to choose from, the rate of the tax "default" and the currency of the amounts.
     *
     * @return array{currency: string|null, defaultTaxRate: float, taxes: list<array{id: int, name: string, rate: float}>}
     */
    #[AdminRoute(path: '/vouchers/form-options', methods: ['GET'], name: 'vouchers.form_options', acl: 'voucher:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $currency = $this->connection->fetchOne('SELECT ' . VoucherDetails::CURRENCY);

        return [
            'currency' => \is_string($currency) ? $currency : null,
            'defaultTaxRate' => (float) str_replace(',', '.', (string) $this->config->get('sVOUCHERTAX')),
            'taxes' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description'], 'rate' => (float) $row['tax']],
                $this->connection->fetchAllAssociative('SELECT id, description, tax FROM s_core_tax ORDER BY tax DESC, id')
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/vouchers/{id}', methods: ['GET'], name: 'vouchers.detail', acl: 'voucher:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->details->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/vouchers', methods: ['POST'], name: 'vouchers.create', acl: 'voucher:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->save(null, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->details->load($id, $context), Response::HTTP_CREATED);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read; 409 if someone else saved in the meantime,
     * unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/vouchers/{id}', methods: ['PUT'], name: 'vouchers.update', acl: 'voucher:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->save($id, JsonBody::decode($request), $context);

        return $this->details->load($id, $context);
    }

    /**
     * 409 with the usages if codes are redeemed or reserved or an unsent newsletter needs the voucher. Free codes are
     * deleted with it, after a confirmation ("force").
     */
    #[AdminRoute(path: '/vouchers/{id}', methods: ['DELETE'], name: 'vouchers.delete', acl: 'voucher:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context)) {
            throw ProblemException::notFound('Unknown voucher.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * Deletes several vouchers, each on its own: those in use stay and are named in the answer.
     *
     * @return array{deleted: list<int>, notFound: list<int>, inUse: list<array{id: int, description: string, forceable: bool}>}
     */
    #[AdminRoute(path: '/vouchers/delete', methods: ['POST'], name: 'vouchers.delete_many', acl: 'voucher:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $ids = JsonBody::ids($body, self::MAX_DELETE);
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $result = ['deleted' => [], 'notFound' => [], 'inUse' => []];
        foreach ($ids as $id) {
            try {
                $result[$this->writer->delete($id, $force, $context) ? 'deleted' : 'notFound'][] = $id;
            } catch (ProblemException $exception) {
                $problem = $exception->toArray();
                if (($problem['code'] ?? null) !== 'in_use') {
                    throw $exception;
                }
                $result['inUse'][] = [
                    'id' => $id,
                    'description' => (string) $this->connection->fetchOne('SELECT description FROM s_emarketing_vouchers WHERE id = ?', [$id]),
                    'forceable' => ($problem['forceable'] ?? false) === true,
                ];
            }
        }

        return $result;
    }
}
