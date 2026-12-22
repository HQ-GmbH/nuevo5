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
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\NumberRange\NumberRangeLog;
use Nuevo5\AdminApi\NumberRange\NumberRangeRule;
use Nuevo5\AdminApi\NumberRange\NumberRanges;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Number;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Number ranges of customers, orders, documents and articles (docs/backend/countries-currencies.md).
 *
 * The value of a range has its own endpoint: critical action with password and log, written only if the shop has not
 * given a number meanwhile. The shop locks the same row for each number (NumberRangeIncrementer), so both wait for each
 * other.
 */
final class NumberRangeController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly NumberRanges $ranges,
        private readonly NumberRangeLog $log,
        private readonly PasswordConfirmation $passwordConfirmation,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'n.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'n.name', searchable: true),
            new ListColumn('description', 'n.`desc`', searchable: true),
            new ListColumn('number', 'n.number', ListColumn::TYPE_INTEGER),
        ], 'description', 'n.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/number-ranges/schema', methods: ['GET'], name: 'number_ranges.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/number-ranges', methods: ['GET'], name: 'number_ranges.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('nummernkreise', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()->select('n.id', 'n.name', 'n.`desc` AS description', 'n.number')->from('s_order_number', 'n');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => trim((string) $row['description']),
            'number' => (int) $row['number'],
            'next' => (int) $row['number'] + 1,
        ] + $this->ranges->purpose((string) $row['name']), $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Ranges that document types need and that do not exist.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/number-ranges/missing', methods: ['GET'], name: 'number_ranges.missing', acl: 'config:read')]
    public function missing(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->ranges->missing()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/number-ranges/{id}', methods: ['GET'], name: 'number_ranges.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    /**
     * Preview of a new value; nothing is saved or reserved.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/number-ranges/{id}/check', methods: ['GET'], name: 'number_ranges.check', acl: 'config:read', requirements: self::ID, query: ['number'])]
    public function check(Request $request, AdminApiContext $context): array
    {
        $row = $this->row((int) $request->attributes->get('id'));
        $current = (int) $row['number'];

        return ['current' => $current] + $this->ranges->check((string) $row['name'], $current, QueryValue::int($request, 'number', $current, 0, NumberRanges::MAX));
    }

    /**
     * Creates a range, e.g. for a document type of its own. Critical action.
     */
    #[AdminRoute(path: '/number-ranges', methods: ['POST'], name: 'number_ranges.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $this->passwordConfirmation->require($context);
        $fields = new BodyFields(JsonBody::decode($request), ['name', 'description', 'number']);
        $input = [
            // Length of the column "numbers" of the document types, which name the range
            'name' => $fields->text('name', 25),
            'description' => $fields->text('description', 255),
            'number' => $fields->integer('number', 0, NumberRanges::MAX),
        ];
        if ($fields->errors() === [] && preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $input['name']) !== 1) {
            $fields->error('name', 'format');
        }
        $fields->assertValid();

        $id = $this->connection->transactional(function () use ($input, $fields, $request, $context): int {
            if ($this->connection->fetchOne('SELECT 1 FROM s_order_number WHERE name = ? FOR UPDATE', [$input['name']]) !== false) {
                $fields->error('name', 'taken');
                $fields->assertValid();
            }
            $check = $this->ranges->check($input['name'], \PHP_INT_MAX, $input['number']);
            if ($check['decision'] !== NumberRangeRule::ALLOWED && $check['issuedAbove'] > 0) {
                // A missing range of documents that exist already
                $fields->error('number', 'issued');
                $fields->assertValid();
            }
            $range = new Number();
            $range->setName($input['name']);
            $range->setDescription($input['description']);
            $range->setNumber($input['number']);
            $this->models->persist($range);
            $this->models->flush();
            $this->log->write(sprintf('created: %s, last number %d', $input['name'], $input['number']), $context, $request);

            return (int) $range->getId();
        });

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * Changes the description. The name is fixed: shop, document types and plugins find the range by it.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/number-ranges/{id}', methods: ['PUT'], name: 'number_ranges.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($id, $body): void {
            $stored = self::editable($this->row($id, true));
            $fields = new BodyFields(ChangeGuard::check(ChangeGuard::fingerprint($stored), $body) + $stored, ['description']);
            $description = $fields->text('description', 255);
            $fields->assertValid();
            $this->range($id)->setDescription($description);
            $this->models->flush();
        });

        return $this->load($id);
    }

    /**
     * Sets the last number given. Critical action. "expected" is the value the user has seen: if the shop has given a
     * number since, the answer is 409 (code "number_changed"), and nothing can skip that. A value below numbers already
     * given answers 409: code "numbers_issued" if that lowers the range of accounting documents, which is never possible,
     * otherwise "confirm_lower" until "confirmed" is true. The latter also if it is not known which numbers were given.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/number-ranges/{id}/number', methods: ['PUT'], name: 'number_ranges.number', acl: 'config:update', requirements: self::ID)]
    public function number(Request $request, AdminApiContext $context): array
    {
        $this->passwordConfirmation->require($context);
        $id = (int) $request->attributes->get('id');
        $fields = new BodyFields(JsonBody::decode($request) + ['confirmed' => false], ['number', 'expected', 'confirmed']);
        $number = $fields->integer('number', 0, NumberRanges::MAX);
        $expected = $fields->integer('expected', -\PHP_INT_MAX, \PHP_INT_MAX);
        $confirmed = $fields->flag('confirmed');
        $fields->assertValid();

        $this->connection->transactional(function () use ($id, $number, $expected, $confirmed, $request, $context): void {
            $row = $this->row($id, true);
            $current = (int) $row['number'];
            if ($current !== $expected) {
                throw new ProblemException(409, 'Conflict', 'The shop has given a number in the meantime.', extensions: ['code' => 'number_changed', 'number' => $current]);
            }
            if ($number === $current) {
                return;
            }
            $check = $this->ranges->check((string) $row['name'], $current, $number);
            if ($check['decision'] === NumberRangeRule::REFUSED) {
                throw new ProblemException(409, 'Conflict', 'Accounting documents with higher numbers exist, their numbers would be given a second time.', extensions: ['code' => 'numbers_issued', 'check' => ['current' => $current] + $check]);
            }
            if ($check['decision'] === NumberRangeRule::CONFIRM && !$confirmed) {
                throw new ProblemException(409, 'Conflict', 'Higher numbers exist or may exist and would be given a second time. Send "confirmed": true to save it.', extensions: ['code' => 'confirm_lower', 'check' => ['current' => $current] + $check]);
            }
            $this->range($id)->setNumber($number);
            $this->models->flush();
            $this->log->write(sprintf('changed: %s from %d to %d, numbers already given above: %d', $row['name'], $current, $number, $check['issuedAbove']), $context, $request);
        });

        return $this->load($id);
    }

    /**
     * Deletes a range that neither the shop nor a document type needs (otherwise 409, code "range_in_use"). Critical
     * action.
     */
    #[AdminRoute(path: '/number-ranges/{id}', methods: ['DELETE'], name: 'number_ranges.delete', acl: 'config:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->passwordConfirmation->require($context);
        $id = (int) $request->attributes->get('id');
        $this->connection->transactional(function () use ($id, $request, $context): void {
            $row = $this->row($id, true);
            if (!$this->deletable((string) $row['name'])) {
                throw new ProblemException(409, 'Conflict', 'The shop needs this number range.', extensions: ['code' => 'range_in_use']);
            }
            $this->models->remove($this->range($id));
            $this->models->flush();
            $this->log->write(sprintf('deleted: %s, last number %d', $row['name'], $row['number']), $context, $request);
        });

        return ResponseFactory::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $row = $this->row($id);
        $name = (string) $row['name'];
        $stored = self::editable($row);
        $current = (int) $row['number'];

        return ['id' => $id, 'name' => $name] + $stored + [
            'changed' => ChangeGuard::fingerprint($stored),
            'number' => $current,
            'deletable' => $this->deletable($name),
            'check' => ['current' => $current] + $this->ranges->check($name, $current, $current),
        ] + $this->ranges->purpose($name);
    }

    private function deletable(string $name): bool
    {
        return !NumberRanges::isCore($name) && $this->ranges->purpose($name)['kind'] !== 'documents';
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{description: string}
     */
    private static function editable(array $row): array
    {
        return ['description' => (string) $row['description']];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT name, `desc` AS description, number FROM s_order_number WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? $row : throw ProblemException::notFound('Unknown number range.');
    }

    /**
     * Read again: the shop writes the number without the entity manager.
     */
    private function range(int $id): Number
    {
        $range = $this->models->find(Number::class, $id) ?? throw ProblemException::notFound('Unknown number range.');
        $this->models->refresh($range);

        return $range;
    }
}
