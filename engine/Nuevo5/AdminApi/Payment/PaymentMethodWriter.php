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

namespace Nuevo5\AdminApi\Payment;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Country\ChangeConsequences;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Country;
use Shopware\Models\Payment\Payment;
use Shopware\Models\Shop\Shop;
use Throwable;

/**
 * Saves and deletes payment methods through the model, so the Doctrine events of plugins run as before.
 *
 * @phpstan-import-type Values from PaymentMethodInput
 * @phpstan-import-type Stored from PaymentMethodDetails
 * @phpstan-import-type Row from PaymentMethodDetails
 * @phpstan-import-type Consequence from ChangeConsequences
 */
class PaymentMethodWriter
{
    private const TYPE = 'payment-method';

    private const MAX_EXAMPLES = 5;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly PaymentMethodDetails $details,
        private readonly ProductExports $exports,
        private readonly UsageCheck $usages,
        private readonly TranslationTypeRegistry $translationTypes,
        private readonly TranslationStore $translations,
    ) {
    }

    /**
     * @param int|null             $id   null for a new payment method
     * @param array<string, mixed> $body
     *
     * @return int id of the payment method
     */
    public function save(?int $id, array $body, AdminApiContext $context): int
    {
        $confirmed = $body['confirmed'] ?? false;
        if (!\is_bool($confirmed)) {
            throw ProblemException::badRequest('"confirmed" must be true or false.');
        }
        unset($body['confirmed']);

        return $this->transaction(fn (): int => $this->write($id, $body, $confirmed, $context));
    }

    /**
     * 409 with code "protected" for payment methods of nuevo5 and of plugins, "in_use" if records need it.
     */
    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->transaction(function () use ($id, $force, $context): void {
            ['row' => $row] = $this->details->stored($id, true);
            if (!PaymentMethodDetails::deletable($row)) {
                throw new ProblemException(409, 'Conflict', 'Payment methods of the shop software or of a plugin cannot be deleted, only deactivated.', extensions: ['code' => 'protected']);
            }
            $this->usages->assertDeletable(self::TYPE, $id, $force, $context);
            // The database knows no references from these tables
            $this->connection->delete('s_core_rulesets', ['paymentID' => $id]);
            $this->connection->delete('s_premium_dispatch_paymentmeans', ['paymentID' => $id]);
            $this->connection->delete('s_core_payment_data', ['payment_mean_id' => $id]);
            $this->translations->remove($this->translationTypes->get(self::TYPE) ?? throw new LogicException('No translation type for payment methods.'), $id);
            // Its countries and shops go with it
            $this->models->remove($this->model($id));
            $this->models->flush();
        });
    }

    /**
     * Order in the checkout. $ids must name every payment method once; 409 if one was added or deleted meanwhile.
     */
    public function order(mixed $ids): void
    {
        if (!\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            throw ProblemException::invalidFields([['field' => 'ids', 'code' => $ids === null ? 'required' : 'type']]);
        }
        $this->transaction(function () use ($ids): void {
            $positions = $this->connection->fetchAllKeyValue('SELECT id, position FROM s_core_paymentmeans ORDER BY id FOR UPDATE');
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
    private function write(?int $id, array $body, bool $confirmed, AdminApiContext $context): int
    {
        $stored = $id !== null ? $this->details->stored($id, true) : null;
        if ($id !== null && $stored !== null) {
            $body = ChangeGuard::check(PaymentMethodDetails::fingerprint($stored['fields'], $this->details->attributeValues($id, $context)), $body, 'The payment method was changed in the meantime.');
        }
        $input = $body['attributes'] ?? [];
        unset($body['attributes']);
        ['values' => $values, 'errors' => $errors] = PaymentMethodInput::check($body, $stored['fields'] ?? null, isset($stored['row']['pluginID']));
        $attributes = $this->attributes->validate($this->details->attributeFields($context), $input, 'attributes.', PaymentMethodDetails::ATTRIBUTES, $id ?? 0, $context);
        $surcharges = isset($values['countrySurcharges']) ? CountrySurcharges::format($values['countrySurcharges'], $stored['row']['surchargestring'] ?? '') : null;
        if ($surcharges !== null && mb_strlen($surcharges) > CountrySurcharges::MAX_LENGTH) {
            $errors[] = ['field' => 'countrySurcharges', 'code' => 'length'];
        }
        $errors = [...$errors, ...$attributes['errors'], ...$this->recordErrors($id, $values, $stored['fields'] ?? null)];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if ($id !== null && $stored !== null) {
            ChangeConsequences::assertConfirmed($this->consequences($id, $values, $stored['fields']), $confirmed);
        }

        $payment = $id !== null ? $this->model($id) : $this->create();
        $this->fill($payment, $values, $surcharges);
        $this->models->persist($payment);
        $this->models->flush();
        $id = (int) $payment->getId();
        if ($attributes['values'] !== []) {
            $this->attributes->persist(PaymentMethodDetails::ATTRIBUTES, $id, $attributes['values']);
        }

        return $id;
    }

    /**
     * Without countries a payment method is offered in all of them, likewise without shops: taking the last one away
     * does the opposite of what it looks like.
     *
     * @param Values $values
     * @param Stored $stored
     *
     * @return list<Consequence>
     */
    private function consequences(int $id, array $values, array $stored): array
    {
        $consequences = [];
        foreach (['countryIds' => 'all_countries', 'shopIds' => 'all_shops'] as $field => $type) {
            if (($values[$field] ?? null) === [] && $stored[$field] !== []) {
                $consequences[] = ['type' => $type, 'effect' => 'check', 'count' => \count($stored[$field]), 'examples' => []];
            }
        }
        if (isset($values['name'])) {
            $exports = array_values($this->exports->using([$id => $stored['name']])[$id] ?? []);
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
    private function recordErrors(?int $id, array $values, ?array $stored): array
    {
        $errors = [];
        if (isset($values['name']) && $this->connection->fetchOne('SELECT 1 FROM s_core_paymentmeans WHERE name = ? AND id <> ?', [$values['name'], $id ?? 0]) !== false) {
            $errors[] = ['field' => 'name', 'code' => 'taken'];
        }
        foreach (['countryIds' => 's_core_countries', 'shopIds' => 's_core_shops'] as $field => $table) {
            $new = array_values(array_diff($values[$field] ?? [], $stored[$field] ?? []));
            if ($new !== [] && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE id IN (?)', [$new], [ArrayParameterType::INTEGER]) < \count($new)) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            }
        }
        $codes = array_column($stored['countrySurcharges'] ?? [], 'iso');
        foreach ($values['countrySurcharges'] ?? [] as $index => ['iso' => $iso]) {
            if (preg_match('/^[A-Z]{2}$/D', $iso) === 1 && !\in_array($iso, $codes, true) && $this->connection->fetchOne('SELECT 1 FROM s_core_countries WHERE countryiso = ?', [$iso]) === false) {
                $errors[] = ['field' => 'countrySurcharges.' . $index . '.iso', 'code' => 'not_found'];
            }
        }

        return $errors;
    }

    /**
     * New payment methods are inactive and offered everywhere until something else is sent.
     */
    private function create(): Payment
    {
        $payment = new Payment();
        // Marks payment methods of administrators, as in the Ext JS backend
        $payment->setSource(1);
        $payment->setAdditionalDescription('');
        $payment->setAction('');
        $payment->setActive(false);
        $payment->setEsdActive(false);
        $payment->setPosition((int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), 0) + 1 FROM s_core_paymentmeans'));

        return $payment;
    }

    /**
     * @param Values $values
     */
    private function fill(Payment $payment, array $values, ?string $surcharges): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'name' => $payment->setName($value),
                'description' => $payment->setDescription($value),
                'additionalDescription' => $payment->setAdditionalDescription($value),
                'active' => $payment->setActive($value),
                'position' => $payment->setPosition($value),
                'esdActive' => $payment->setEsdActive($value),
                'mobileInactive' => $payment->setMobileInactive($value),
                'surcharge' => $payment->setSurcharge($value),
                'debitPercent' => $payment->setDebitPercent($value),
                'countrySurcharges' => $payment->setSurchargeString((string) $surcharges),
                'countryIds' => $payment->setCountries(new ArrayCollection($this->models->getRepository(Country::class)->findBy(['id' => $value]))),
                'shopIds' => $payment->setShops(new ArrayCollection($this->models->getRepository(Shop::class)->findBy(['id' => $value]))),
                'class' => $payment->setClass($value),
                'template' => $payment->setTemplate($value),
                'table' => $payment->setTable($value),
                'embedIFrame' => $payment->setEmbedIFrame($value),
            };
        }
    }

    private function model(int $id): Payment
    {
        $payment = $this->models->find(Payment::class, $id) ?? throw ProblemException::notFound('Unknown payment method.');
        $this->models->refresh($payment);

        return $payment;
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
