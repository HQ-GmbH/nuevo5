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
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\PremiumInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Premium\Premium;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Premium articles: articles a customer may add to the basket for free from a minimum order value on
 * (docs/backend/manufacturers.md). Privileges of the resource "premium" as in the Ext JS backend.
 *
 * Shop 0 stands for all shops. The minimum order value is an amount in the currency of the shop, for all shops in that
 * of the default shop. Saves through the model, so the Doctrine events of plugins run as before.
 */
final class PremiumController
{
    public const MAX_DELETE = 100;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const FROM = 's_addon_premiums p
        LEFT JOIN s_articles_details d ON d.ordernumber = p.ordernumber
        LEFT JOIN s_articles a ON a.id = d.articleID
        LEFT JOIN s_core_shops s ON s.id = p.subshopID
        LEFT JOIN s_core_currencies c ON c.id = COALESCE(s.currency_id, (SELECT currency_id FROM s_core_shops WHERE `default` = 1 LIMIT 1))';

    private const DUPLICATE = 'EXISTS (SELECT 1 FROM s_addon_premiums o WHERE o.ordernumber = p.ordernumber AND o.subshopID = p.subshopID AND o.id <> p.id)';

    private const COLUMNS = 'p.id, p.ordernumber, p.ordernumber_export, p.subshopID, p.startprice, s.name AS shop, c.currency,
        a.id AS article_id, a.name AS article, (a.active = 1 AND d.active = 1) AS active, ' . self::DUPLICATE . ' AS duplicate';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'p.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'a.name', searchable: true),
            new ListColumn('number', 'p.ordernumber', searchable: true),
            new ListColumn('exportNumber', 'p.ordernumber_export', searchable: true),
            new ListColumn('shopId', 'p.subshopID', ListColumn::TYPE_INTEGER),
            new ListColumn('shop', 's.name', filterable: false),
            new ListColumn('startPrice', 'p.startprice', ListColumn::TYPE_DECIMAL),
            new ListColumn('orphaned', '(a.id IS NULL)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('duplicate', self::DUPLICATE, ListColumn::TYPE_BOOLEAN, sortable: false),
        ], 'startPrice', 'p.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/premiums/schema', methods: ['GET'], name: 'premiums.schema', acl: 'premium:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/premiums', methods: ['GET'], name: 'premiums.list', acl: 'premium:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('praemienartikel', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()->select(self::COLUMNS)->from(self::FROM);
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(self::present(...), $rows), $total, $query, $rows);
    }

    /**
     * Shops with their currency; the entry with id 0 stands for all shops.
     *
     * @return array{shops: list<array{id: int, name: string|null, currency: string|null}>}
     */
    #[AdminRoute(path: '/premiums/form-options', methods: ['GET'], name: 'premiums.form_options', acl: 'premium:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $shops = [['id' => 0, 'name' => null, 'currency' => null]];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.`default`, c.currency FROM s_core_shops s LEFT JOIN s_core_currencies c ON c.id = s.currency_id
             ORDER BY s.`default` DESC, s.position, s.name, s.id'
        ) as $row) {
            $currency = $row['currency'] !== null ? (string) $row['currency'] : null;
            if ((int) $row['default'] === 1) {
                $shops[0]['currency'] = $currency;
            }
            $shops[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'currency' => $currency];
        }

        return ['shops' => $shops];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/premiums/{id}', methods: ['GET'], name: 'premiums.detail', acl: 'premium:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/premiums', methods: ['POST'], name: 'premiums.create', acl: 'premium:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->load($this->save(null, JsonBody::decode($request))), 201);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read; 409 if someone else saved in the meantime,
     * unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/premiums/{id}', methods: ['PUT'], name: 'premiums.update', acl: 'premium:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        return $this->load($this->save((int) $request->attributes->get('id'), JsonBody::decode($request)));
    }

    #[AdminRoute(path: '/premiums/{id}', methods: ['DELETE'], name: 'premiums.delete', acl: 'premium:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->deletePremium((int) $request->attributes->get('id'))) {
            throw ProblemException::notFound('Unknown premium article.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * @return array{deleted: list<int>, notFound: list<int>}
     */
    #[AdminRoute(path: '/premiums/delete', methods: ['POST'], name: 'premiums.delete_many', acl: 'premium:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $result = ['deleted' => [], 'notFound' => []];
        foreach (JsonBody::ids(JsonBody::decode($request), self::MAX_DELETE) as $id) {
            $result[$this->deletePremium($id) ? 'deleted' : 'notFound'][] = $id;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function save(?int $id, array $body): int
    {
        $this->connection->beginTransaction();
        try {
            $stored = null;
            if ($id !== null) {
                $stored = $this->connection->fetchAssociative('SELECT startprice, ordernumber, ordernumber_export, subshopID FROM s_addon_premiums WHERE id = ? FOR UPDATE', [$id]);
                if ($stored === false) {
                    throw ProblemException::notFound('Unknown premium article.');
                }
                $body = ChangeGuard::check(self::fingerprint($stored), $body, 'The premium article was changed in the meantime.');
            }
            ['values' => $values, 'errors' => $errors] = PremiumInput::check($body, $id === null);
            $storedNumber = $stored !== null ? (string) $stored['ordernumber'] : null;
            $storedShop = $stored !== null ? (int) $stored['subshopID'] : null;
            $shopId = $values['shopId'] ?? $storedShop;
            $number = $values['number'] ?? $storedNumber;

            if (isset($values['number']) && $values['number'] !== $storedNumber) {
                $number = $this->mainNumber($values['number']);
                if ($number === null) {
                    $errors[] = ['field' => 'number', 'code' => 'not_found'];
                }
            }
            if ($shopId !== null && $shopId !== 0 && $shopId !== $storedShop && $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE id = ?', [$shopId]) === false) {
                $errors[] = ['field' => 'shopId', 'code' => 'not_found'];
            }
            // Duplicates from the time before stay editable as long as number and shop do not change
            if ($errors === [] && ($number !== $storedNumber || $shopId !== $storedShop) && $this->connection->fetchOne(
                'SELECT id FROM s_addon_premiums WHERE ordernumber = ? AND subshopID = ? AND id <> ?',
                [$number, $shopId, $id ?? 0]
            ) !== false) {
                $errors[] = ['field' => 'number', 'code' => 'taken'];
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }

            $premium = $id !== null ? $this->models->find(Premium::class, $id) : new Premium();
            if (!$premium instanceof Premium) {
                throw ProblemException::notFound('Unknown premium article.');
            }
            $premium->setOrderNumber((string) $number);
            $premium->setShopId((int) $shopId);
            if (\array_key_exists('exportNumber', $values) || $id === null) {
                // As in the Ext JS backend, without a number of its own that of the article counts
                $premium->setOrderNumberExport($values['exportNumber'] ?? (string) $number);
            }
            if (isset($values['startPrice'])) {
                $premium->setStartPrice($values['startPrice']);
            }
            $this->models->persist($premium);
            $this->models->flush();
            $id = (int) $premium->getId();
            $this->connection->commit();
            // Its associations to shop and article still have the state before
            $this->models->detach($premium);

            return $id;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }

    private function deletePremium(int $id): bool
    {
        $premium = $this->models->find(Premium::class, $id);
        if (!$premium instanceof Premium) {
            return false;
        }
        $this->models->remove($premium);
        $this->models->flush();

        return true;
    }

    /**
     * Number of the main variant: basket and shop compare a premium with it, whichever variant the customer chooses.
     * Null if there is no such article.
     */
    private function mainNumber(string $number): ?string
    {
        $found = $this->connection->fetchOne(
            'SELECT m.ordernumber FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID INNER JOIN s_articles_details m ON m.id = a.main_detail_id WHERE d.ordernumber = ?',
            [$number]
        );

        return $found === false ? null : (string) $found;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE p.id = ?', [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown premium article.');
        }

        return self::present($row) + ['changed' => self::fingerprint($row)];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint([
            'number' => (string) $row['ordernumber'],
            'exportNumber' => (string) $row['ordernumber_export'],
            'shopId' => (int) $row['subshopID'],
            'startPrice' => (float) $row['startprice'],
        ]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        $found = $row['article_id'] !== null;

        return [
            'id' => (int) $row['id'],
            'number' => (string) $row['ordernumber'],
            'exportNumber' => (string) $row['ordernumber_export'],
            'articleId' => $found ? (int) $row['article_id'] : null,
            'name' => $found ? (string) $row['article'] : null,
            // Inactive articles are offered as premium, but nowhere else in the shop
            'active' => $found ? (int) $row['active'] === 1 : null,
            'shopId' => (int) $row['subshopID'],
            // Null for all shops and for a shop that no longer exists
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            'startPrice' => (float) $row['startprice'],
            'currency' => $row['currency'] !== null ? (string) $row['currency'] : null,
            'orphaned' => !$found,
            'duplicate' => (int) $row['duplicate'] === 1,
        ];
    }
}
