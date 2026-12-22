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

namespace Nuevo5\AdminApi\Shipping;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Country\ChangeConsequences;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Payment\ProductExports;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationType;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Category\Category;
use Shopware\Models\Country\Country;
use Shopware\Models\Dispatch\Dispatch;
use Shopware\Models\Dispatch\Holiday;
use Shopware\Models\Dispatch\ShippingCost;
use Shopware\Models\Payment\Payment;
use Throwable;

/**
 * Saves, copies and deletes shipping methods through the model, so the Doctrine events of plugins run as before.
 *
 * @phpstan-import-type Values from ShippingMethodInput
 * @phpstan-import-type Stored from ShippingMethodDetails
 * @phpstan-import-type Consequence from ChangeConsequences
 */
class ShippingMethodWriter
{
    public const TYPE = 'shipping-method';

    private const MAX_EXAMPLES = 5;

    private const MAX_BATCH = 100;

    /**
     * Fields that decide where a shipping method is offered
     */
    private const SCOPE = ['type', 'active', 'shopId', 'customerGroupId', 'countryIds', 'paymentIds'];

    private const MODELS = ['countryIds' => Country::class, 'paymentIds' => Payment::class, 'categoryIds' => Category::class, 'holidayIds' => Holiday::class];

    /**
     * Tables of the records and the condition for new assignments. Customer groups and taxes have no further one.
     */
    private const RECORDS = [
        'countryIds' => 's_core_countries', 'paymentIds' => 's_core_paymentmeans', 'categoryIds' => 's_categories', 'holidayIds' => 's_premium_holidays',
        'taxId' => 's_core_tax', 'customerGroupId' => 's_core_customergroups',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly DataPersisterInterface $attributePersister,
        private readonly ShippingMethodDetails $details,
        private readonly Coverage $coverage,
        private readonly SqlProbe $probe,
        private readonly ProductExports $exports,
        private readonly UsageCheck $usages,
        private readonly TranslationTypeRegistry $translationTypes,
        private readonly TranslationStore $translations,
    ) {
    }

    /**
     * @param int|null             $id   null for a new shipping method
     * @param array<string, mixed> $body
     *
     * @return int id of the shipping method
     */
    public function save(?int $id, array $body, AdminApiContext $context): int
    {
        $confirmed = self::confirmed($body);
        unset($body['confirmed']);

        return $this->transaction(fn (): int => $this->write($id, $body, $confirmed, $context));
    }

    /**
     * Copy under a new name with costs, assignments, conditions, free text fields and translations. It is inactive, so
     * nobody sees it before it was checked. Own SQL is copied as well, also if the user may not read it.
     */
    public function duplicate(int $id, string $name): int
    {
        return $this->transaction(function () use ($id, $name): int {
            $stored = $this->details->stored($id, true);
            $copy = $this->create();
            unset($stored['position']);
            $stored['name'] = $name;
            $stored['active'] = false;
            foreach (self::MODELS as $field => $class) {
                // Assignments to records that no longer exist are not copied
                $stored[$field] = array_map(intval(...), $this->existing(self::RECORDS[$field], $stored[$field]));
            }
            $this->fill($copy, $stored);
            $this->models->persist($copy);
            $this->models->flush();
            $copyId = (int) $copy->getId();
            $this->attributePersister->cloneAttribute(ShippingMethodDetails::ATTRIBUTES, $id, $copyId);
            $this->translations->copy($this->translationType(), $id, $copyId);

            return $copyId;
        });
    }

    /**
     * 409 with code "in_use" if records need it, "confirm_changes" if countries or payment methods are left without a
     * shipping method. All of them are deleted or none.
     *
     * @param non-empty-list<int> $ids
     */
    public function delete(array $ids, bool $force, bool $confirmed, AdminApiContext $context): void
    {
        $this->transaction(function () use ($ids, $force, $confirmed, $context): void {
            foreach ($ids as $id) {
                $this->details->stored($id, true);
            }
            foreach ($ids as $id) {
                $this->usages->assertDeletable(self::TYPE, $id, $force, $context);
            }
            $methods = $this->coverage->methods();
            ChangeConsequences::assertConfirmed($this->coverage->lost($methods, array_diff_key($methods, array_flip($ids))), $confirmed);
            foreach ($ids as $id) {
                $this->translations->remove($this->translationType(), $id);
                // Its assignments, costs and free text fields go with it; the tables have no foreign keys
                $this->models->remove($this->model($id));
                $this->models->flush();
                $this->connection->delete('s_premium_shippingcosts', ['dispatchID' => $id]);
                foreach (ShippingMethodDetails::ASSIGNMENTS as [$table]) {
                    $this->connection->delete($table, ['dispatchID' => $id]);
                }
            }
        });
    }

    /**
     * @return non-empty-list<int>
     */
    public static function batchIds(mixed $ids): array
    {
        if (!\is_array($ids) || !array_is_list($ids) || $ids === [] || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            throw ProblemException::invalidFields([['field' => 'ids', 'code' => $ids === null || $ids === [] ? 'required' : 'type']]);
        }
        if (\count($ids) > self::MAX_BATCH) {
            throw ProblemException::invalidFields([['field' => 'ids', 'code' => 'too_many']]);
        }
        /** @var non-empty-list<int> $unique */
        $unique = array_values(array_unique($ids));

        return $unique;
    }

    /**
     * Order in the checkout. $ids must name every shipping method once; 409 if one was added or deleted meanwhile.
     */
    public function order(mixed $ids): void
    {
        if (!\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            throw ProblemException::invalidFields([['field' => 'ids', 'code' => $ids === null ? 'required' : 'type']]);
        }
        $this->transaction(function () use ($ids): void {
            $positions = $this->connection->fetchAllKeyValue('SELECT id, position FROM s_premium_dispatch ORDER BY id FOR UPDATE');
            $sorted = $ids;
            sort($sorted);
            if ($sorted !== array_keys($positions)) {
                throw new ProblemException(409, 'Conflict', 'The list was changed in the meantime.', extensions: ['code' => 'changed']);
            }
            foreach ($ids as $index => $id) {
                if ((int) $positions[$id] !== $index + 1) {
                    $this->model($id)->setPosition($index + 1);
                }
            }
            $this->models->flush();
        });
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function confirmed(array $body): bool
    {
        $confirmed = $body['confirmed'] ?? false;
        if (!\is_bool($confirmed)) {
            throw ProblemException::badRequest('"confirmed" must be true or false.');
        }

        return $confirmed;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function write(?int $id, array $body, bool $confirmed, AdminApiContext $context): int
    {
        $stored = $id !== null ? $this->details->stored($id, true) : null;
        if ($id !== null && $stored !== null) {
            $body = ChangeGuard::check(ShippingMethodDetails::fingerprint($stored, $this->details->attributeValues($id, $context)), $body, 'The shipping method was changed in the meantime.');
        }
        $input = $body['attributes'] ?? [];
        unset($body['attributes']);
        $mayUseSql = ShippingMethodDetails::mayUseSql($context);
        ['values' => $values, 'errors' => $errors] = ShippingMethodInput::check($body, $stored, $mayUseSql);
        $attributes = $this->attributes->validate($this->details->attributeFields($context), $input, 'attributes.', ShippingMethodDetails::ATTRIBUTES, $id ?? 0, $context);
        $errors = [...$errors, ...$attributes['errors'], ...$this->recordErrors($values, $stored)];
        if ($errors === []) {
            $errors = $this->sqlErrors($id, $values, $stored, $mayUseSql);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if ($id !== null && $stored !== null) {
            ChangeConsequences::assertConfirmed($this->consequences($id, $values, $stored), $confirmed);
        }

        if ($id !== null && isset($values['costs'])) {
            // The new rows would collide with the old ones, which Doctrine deletes last
            $this->connection->delete('s_premium_shippingcosts', ['dispatchID' => $id]);
        }
        $dispatch = $id !== null ? $this->model($id) : $this->create();
        $this->fill($dispatch, $values);
        $this->models->persist($dispatch);
        $this->models->flush();
        $id = (int) $dispatch->getId();
        if ($attributes['values'] !== []) {
            $this->attributes->persist(ShippingMethodDetails::ATTRIBUTES, $id, $attributes['values']);
        }

        return $id;
    }

    /**
     * Tries own SQL that is new or gets into use. Without the privilege "sql_rule" the user only learns that it fails.
     *
     * @param Values      $values
     * @param Stored|null $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function sqlErrors(?int $id, array $values, ?array $stored, bool $mayUseSql): array
    {
        $result = $values + ($stored ?? []);
        $changed = static fn (string $field): bool => \array_key_exists($field, $values);
        $activated = ($values['active'] ?? false) || ($changed('type') && ($result['active'] ?? false));
        $errors = [];
        $condition = $result['bindSql'] ?? null;
        if ($condition !== null && ($changed('bindSql') || $activated)) {
            $problem = $this->probe->condition($condition, $id)['problem'];
            if ($problem !== null) {
                $errors[] = ['field' => 'bindSql', 'code' => 'sql_' . $problem['code']];
            }
        }
        $calculation = $result['calculationSql'] ?? null;
        if ($calculation !== null && ($changed('calculationSql') || (($result['calculation'] ?? 0) === CostScale::CUSTOM && ($activated || $changed('calculation'))))) {
            $problem = $this->probe->calculation($calculation)['problem'];
            if ($problem !== null) {
                $errors[] = ['field' => 'calculationSql', 'code' => 'sql_' . $problem['code']];
            }
        }

        return $mayUseSql || $errors === [] ? $errors : [['field' => $changed('active') ? 'active' : ($changed('type') ? 'type' : 'calculation'), 'code' => 'sql_faulty']];
    }

    /**
     * @param Values $values
     * @param Stored $stored
     *
     * @return list<Consequence>
     */
    private function consequences(int $id, array $values, array $stored): array
    {
        $consequences = [];
        if (array_intersect(self::SCOPE, array_keys($values)) !== []) {
            $methods = $this->coverage->methods();
            $consequences = $this->coverage->lost($methods, [$id => array_intersect_key($values + $stored, array_flip(self::SCOPE))] + $methods);
        }
        if (isset($values['name'])) {
            $exports = array_values($this->exports->usingShippingMethods([$id => $stored['name']], false)[$id] ?? []);
            if ($exports !== []) {
                $consequences[] = ['type' => 'product_exports', 'effect' => 'check', 'count' => \count($exports), 'examples' => \array_slice($exports, 0, self::MAX_EXAMPLES)];
            }
        }

        return $consequences;
    }

    /**
     * @param Values      $values
     * @param Stored|null $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function recordErrors(array $values, ?array $stored): array
    {
        $errors = [];
        foreach (self::RECORDS as $field => $table) {
            $new = array_values(array_diff((array) ($values[$field] ?? []), (array) ($stored[$field] ?? [])));
            if ($new !== [] && \count($this->existing($table, $new)) < \count($new)) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            }
        }
        if (isset($values['shopId'])) {
            $shop = $this->connection->fetchAssociative('SELECT main_id FROM s_core_shops WHERE id = ?', [$values['shopId']]);
            // The checkout compares with the main shop, so a language shop would never match
            if ($shop === false || $shop['main_id'] !== null) {
                $errors[] = ['field' => 'shopId', 'code' => $shop === false ? 'not_found' : 'language_shop'];
            }
        }

        return $errors;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<mixed>
     */
    private function existing(string $table, array $ids): array
    {
        return $ids !== [] ? $this->connection->fetchFirstColumn('SELECT id FROM ' . $table . ' WHERE id IN (?) ORDER BY id', [$ids], [ArrayParameterType::INTEGER]) : [];
    }

    /**
     * New shipping methods are inactive and calculate by weight until something else is sent.
     */
    private function create(): Dispatch
    {
        $dispatch = new Dispatch();
        $dispatch->setType(ShippingMethodInput::TYPE_STANDARD);
        $dispatch->setDescription('');
        $dispatch->setComment('');
        $dispatch->setStatusLink('');
        $dispatch->setActive(false);
        $dispatch->setCalculation(CostScale::WEIGHT);
        $dispatch->setSurchargeCalculation(Dispatch::SURCHARGE_CALCULATION_ALWAYS);
        $dispatch->setTaxCalculation(0);
        $dispatch->setBindShippingFree(0);
        $dispatch->setBindInStock(0);
        $dispatch->setBindLastStock(0);
        $dispatch->setPosition((int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), 0) + 1 FROM s_premium_dispatch'));

        return $dispatch;
    }

    /**
     * @param Values $values
     */
    private function fill(Dispatch $dispatch, array $values): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'name' => $dispatch->setName($value),
                'description' => $dispatch->setDescription($value),
                'comment' => $dispatch->setComment($value),
                'statusLink' => $dispatch->setStatusLink($value),
                'active' => $dispatch->setActive($value),
                'position' => $dispatch->setPosition($value),
                'type' => $dispatch->setType($value),
                'calculation' => $dispatch->setCalculation($value),
                'surchargeCalculation' => $dispatch->setSurchargeCalculation($value),
                'taxId' => $dispatch->setTaxCalculation($value ?? 0),
                'shippingFreeFrom' => $dispatch->setShippingFree($value),
                'shopId' => $dispatch->setMultiShopId($value),
                'customerGroupId' => $dispatch->setCustomerGroupId($value),
                'countryIds' => $dispatch->setCountries($this->records('countryIds', $value)),
                'paymentIds' => $dispatch->setPayments($this->records('paymentIds', $value)),
                'categoryIds' => $dispatch->setCategories($this->records('categoryIds', $value)),
                'holidayIds' => $dispatch->setHolidays($this->records('holidayIds', $value)),
                'bindShippingFree' => $dispatch->setBindShippingFree($value),
                'bindInStock' => $dispatch->setBindInStock($value),
                'bindLastStock' => $dispatch->setBindLastStock((int) $value),
                'timeFrom' => $dispatch->setBindTimeFrom(ShippingMethodDetails::seconds($value)),
                'timeTo' => $dispatch->setBindTimeTo(ShippingMethodDetails::seconds($value)),
                'weekdayFrom' => $dispatch->setBindWeekdayFrom($value),
                'weekdayTo' => $dispatch->setBindWeekdayTo($value),
                'weightFrom' => $dispatch->setBindWeightFrom($value),
                'weightTo' => $dispatch->setBindWeightTo($value),
                'priceFrom' => $dispatch->setBindPriceFrom($value),
                'priceTo' => $dispatch->setBindPriceTo($value),
                'costs' => $this->fillCosts($dispatch, $value),
                'bindSql' => $dispatch->setBindSql($value),
                'calculationSql' => $dispatch->setCalculationSql($value),
            };
        }
    }

    /**
     * @param list<array{from: float, to: float|null, value: float, factor: float}> $rows
     */
    private function fillCosts(Dispatch $dispatch, array $rows): void
    {
        foreach ($rows as $row) {
            $cost = new ShippingCost();
            $cost->setFrom($row['from']);
            $cost->setValue($row['value']);
            $cost->setFactor($row['factor']);
            $cost->setDispatch($dispatch);
            $this->models->persist($cost);
        }
    }

    /**
     * @param list<int> $ids
     *
     * @return ArrayCollection<int, object>
     */
    private function records(string $field, array $ids): ArrayCollection
    {
        return new ArrayCollection($this->models->getRepository(self::MODELS[$field])->findBy(['id' => $ids]));
    }

    private function translationType(): TranslationType
    {
        return $this->translationTypes->get(self::TYPE) ?? throw new LogicException('No translation type for shipping methods.');
    }

    private function model(int $id): Dispatch
    {
        $dispatch = $this->models->find(Dispatch::class, $id) ?? throw ProblemException::notFound('Unknown shipping method.');
        $this->models->refresh($dispatch);

        return $dispatch;
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        } finally {
            $this->models->clear();
        }
    }
}
