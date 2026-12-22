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
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Country\ChangeConsequences;
use Nuevo5\AdminApi\Country\ReferenceRenamer;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Currency;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Currencies with their exchange rate (docs/backend/countries-currencies.md). Orders store the code of their currency,
 * so it is fixed as soon as there is an order. Which currency is the standard is only shown, as in the Ext JS backend.
 *
 * @phpstan-type Stored array{name: string, code: string, symbol: string, symbolPosition: int, factor: float, position: int}
 */
final class CurrencyController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * As in Zend_Currency: standard of the language, right, left
     */
    private const SYMBOL_POSITIONS = [0, 16, 32];

    private const MIN_FACTOR = 0.0000000001;

    private const MAX_FACTOR = 1000000000;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ChangeConsequences $consequences,
        private readonly ReferenceRenamer $renamer,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'c.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'c.name', searchable: true),
            new ListColumn('code', 'c.currency', searchable: true),
            new ListColumn('factor', 'c.factor', ListColumn::TYPE_DECIMAL),
            new ListColumn('standard', '(c.standard = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('position', 'c.position', ListColumn::TYPE_INTEGER),
        ], 'position,name', 'c.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/currencies/schema', methods: ['GET'], name: 'currencies.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/currencies', methods: ['GET'], name: 'currencies.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('waehrungen', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'c.id',
                'c.name',
                'c.currency',
                'c.templatechar',
                'c.symbol_position',
                'c.factor',
                'c.standard',
                'c.position',
                '(SELECT COUNT(*) FROM s_core_shops s WHERE s.currency_id = c.id OR EXISTS (SELECT 1 FROM s_core_shop_currencies sc WHERE sc.shop_id = s.id AND sc.currency_id = c.id)) AS shop_count'
            )
            ->from('s_core_currencies', 'c');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => ['id' => (int) $row['id']] + self::values($row) + [
            'standard' => (int) $row['standard'] === 1,
            'shopCount' => (int) $row['shop_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/currencies/{id}', methods: ['GET'], name: 'currencies.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/currencies', methods: ['POST'], name: 'currencies.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request) + ['symbolPosition' => 0, 'position' => 0];
        $id = $this->connection->transactional(function () use ($body): int {
            $input = $this->input(null, null, $body);
            $currency = new Currency();
            $currency->setDefault(0);
            self::fill($currency, $input);
            $this->models->persist($currency);
            $this->models->flush();

            return (int) $currency->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * Changes a currency. If risk rules name it, a new code answers 409 (code "confirm_changes") until "confirmed" is
     * true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/currencies/{id}', methods: ['PUT'], name: 'currencies.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $confirmed = ($body['confirmed'] ?? false) === true;
        unset($body['confirmed']);
        $this->connection->transactional(function () use ($id, $body, $confirmed): void {
            $stored = self::values($this->row($id, true));
            $input = $this->input($id, $stored, ChangeGuard::check(ChangeGuard::fingerprint($stored), $body) + $stored);
            ChangeConsequences::assertConfirmed($this->consequences->currency($stored['code'], $input['code']), $confirmed);
            if ($input['code'] !== $stored['code']) {
                $this->renamer->currency($stored['code'], $input['code']);
            }
            self::fill($this->currency($id), $input);
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return $this->load($id);
    }

    /**
     * Deletes a currency that no order, shop, product export or risk rule uses (409, code "in_use"). The standard
     * currency stays (409, code "default_currency").
     */
    #[AdminRoute(path: '/currencies/{id}', methods: ['DELETE'], name: 'currencies.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            if ((int) $this->row($id, true)['standard'] === 1) {
                throw new ProblemException(409, 'Conflict', 'The standard currency cannot be deleted.', extensions: ['code' => 'default_currency']);
            }
            $this->usageCheck->assertDeletable('currency', $id, $force, $context);
            $this->models->remove($this->currency($id));
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $row = $this->row($id);
        $stored = self::values($row);

        return ['id' => $id] + $stored + [
            'changed' => ChangeGuard::fingerprint($stored),
            'standard' => (int) $row['standard'] === 1,
            'codeLocked' => $this->hasOrders($stored['code']),
            'shops' => array_map(
                static fn (array $shop): array => ['id' => (int) $shop['id'], 'name' => (string) $shop['name']],
                $this->connection->fetchAllAssociative(
                    'SELECT s.id, s.name FROM s_core_shops s WHERE s.currency_id = :id OR EXISTS (SELECT 1 FROM s_core_shop_currencies sc WHERE sc.shop_id = s.id AND sc.currency_id = :currency) ORDER BY s.id',
                    ['id' => $id, 'currency' => $id]
                )
            ),
        ];
    }

    private function hasOrders(string $code): bool
    {
        return $code !== '' && $this->connection->fetchOne('SELECT 1 FROM s_order WHERE currency = ? AND status <> -1 LIMIT 1', [$code]) !== false;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_core_currencies WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? $row : throw ProblemException::notFound('Unknown currency.');
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Stored
     */
    private static function values(array $row): array
    {
        return [
            'name' => (string) $row['name'],
            'code' => (string) $row['currency'],
            'symbol' => (string) $row['templatechar'],
            'symbolPosition' => (int) $row['symbol_position'],
            'factor' => (float) $row['factor'],
            'position' => (int) $row['position'],
        ];
    }

    private function currency(int $id): Currency
    {
        $currency = $this->models->find(Currency::class, $id) ?? throw ProblemException::notFound('Unknown currency.');
        $this->models->refresh($currency);

        return $currency;
    }

    /**
     * @param Stored|null          $stored
     * @param array<string, mixed> $body
     *
     * @return Stored
     */
    private function input(?int $id, ?array $stored, array $body): array
    {
        $fields = new BodyFields($body, ['name', 'code', 'symbol', 'symbolPosition', 'factor', 'position']);
        $input = [
            'name' => $fields->text('name', 255),
            'code' => $fields->text('code', 255),
            'symbol' => $fields->text('symbol', 255),
            'symbolPosition' => $fields->integer('symbolPosition', 0, 32),
            'factor' => $fields->decimal('factor', self::MIN_FACTOR, self::MAX_FACTOR, 10),
            'position' => $fields->integer('position', -9999999, 9999999),
        ];
        $changed = static fn (string $name): bool => $stored === null || $stored[$name] !== $input[$name];
        if ($input['code'] !== '' && $changed('code')) {
            if ($stored !== null && $this->hasOrders($stored['code'])) {
                $fields->error('code', 'code_in_use');
            } elseif (preg_match('/^[A-Z]{3}$/D', $input['code']) !== 1) {
                $fields->error('code', 'format');
            } elseif ($this->connection->fetchOne('SELECT 1 FROM s_core_currencies WHERE currency = ? AND id <> ? FOR UPDATE', [$input['code'], (int) $id]) !== false) {
                $fields->error('code', 'taken');
            }
        }
        // The shop prints the symbol as HTML ("&euro;")
        if ($changed('symbol') && preg_match('/[<>"\']/', html_entity_decode($input['symbol'], \ENT_QUOTES | \ENT_HTML5, 'UTF-8')) === 1) {
            $fields->error('symbol', 'format');
        }
        if (!\in_array($input['symbolPosition'], self::SYMBOL_POSITIONS, true) && $changed('symbolPosition')) {
            $fields->error('symbolPosition', 'option');
        }
        if ($id !== null && $changed('factor') && $input['factor'] !== 1.0
            && (int) $this->connection->fetchOne('SELECT standard FROM s_core_currencies WHERE id = ?', [$id]) === 1) {
            // Prices are entered in the standard currency
            $fields->error('factor', 'default_factor');
        }
        $fields->assertValid();

        return $input;
    }

    /**
     * @param Stored $input
     */
    private static function fill(Currency $currency, array $input): void
    {
        $currency->setName($input['name']);
        $currency->setCurrency($input['code']);
        $currency->setSymbol($input['symbol']);
        $currency->setSymbolPosition($input['symbolPosition']);
        $currency->setFactor($input['factor']);
        $currency->setPosition($input['position']);
    }
}
