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

namespace Nuevo5\AdminApi\Voucher;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Voucher\VoucherType;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Voucher\Voucher;
use Throwable;

/**
 * Saves and deletes vouchers through the model, so the Doctrine events of plugins run as before.
 *
 * @phpstan-import-type Values from VoucherInput
 */
class VoucherWriter
{
    /**
     * Records a voucher can be limited to: field => table
     */
    private const RECORDS = [
        'manufacturerId' => 's_articles_supplier',
        'shopId' => 's_core_shops',
        'customerGroupId' => 's_core_customergroups',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly VoucherDetails $details,
        private readonly VoucherCodeRuns $runs,
        private readonly UsageCheck $usages,
    ) {
    }

    /**
     * @param int|null             $id   null for a new voucher
     * @param array<string, mixed> $body
     *
     * @return int id of the voucher
     */
    public function save(?int $id, array $body, AdminApiContext $context): int
    {
        // No codes may be created between the check of the code and the end of the transaction
        return $this->runs->exclusive(function () use ($id, $body, $context): int {
            $this->connection->beginTransaction();
            try {
                $id = $this->write($id, $body, $context);
                $this->connection->commit();

                return $id;
            } catch (Throwable $exception) {
                $this->connection->rollBack();
                $this->models->clear();
                throw $exception;
            }
        });
    }

    /**
     * False if there is no such voucher; 409 (in_use) if it cannot be deleted or only with $force.
     */
    public function delete(int $id, bool $force, AdminApiContext $context): bool
    {
        return $this->runs->exclusive(function () use ($id, $force, $context): bool {
            $this->connection->beginTransaction();
            try {
                $found = $this->connection->fetchOne('SELECT 1 FROM s_emarketing_vouchers WHERE id = ? FOR UPDATE', [$id]);
                $voucher = $found !== false ? $this->models->find(Voucher::class, $id) : null;
                if (!$voucher instanceof Voucher) {
                    $this->connection->rollBack();

                    return false;
                }
                $this->usages->assertDeletable('voucher', $id, $force, $context);
                // Before the model is removed: it would load every code
                if (!$this->runs->removeAll($id)) {
                    // A customer was faster: name the codes in use
                    $this->usages->assertDeletable('voucher', $id, false, $context);
                    throw new ProblemException(409, 'Conflict', 'The codes of the voucher are in use.', extensions: ['code' => 'busy']);
                }
                $this->models->refresh($voucher);
                $this->models->remove($voucher);
                $this->models->flush();
                $this->connection->commit();

                return true;
            } catch (Throwable $exception) {
                $this->connection->rollBack();
                $this->models->clear();
                throw $exception;
            }
        });
    }

    /**
     * @param array<string, mixed> $body
     */
    private function write(?int $id, array $body, AdminApiContext $context): int
    {
        $stored = null;
        if ($id !== null) {
            $row = $this->connection->fetchAssociative('SELECT * FROM s_emarketing_vouchers WHERE id = ? FOR UPDATE', [$id]);
            if ($row === false) {
                throw ProblemException::notFound('Unknown voucher.');
            }
            $body = ChangeGuard::check($this->details->fingerprint($row), $body, 'The voucher was changed in the meantime.');
            $stored = VoucherDetails::fields($row);
        }
        ['values' => $values, 'attributes' => $input, 'errors' => $errors] = VoucherInput::check($body, $id === null);
        $attributes = $this->attributes->validate($this->details->attributeFields($context), $input, 'attributes.', VoucherDetails::ATTRIBUTES, $id ?? 0, $context);
        $errors = [...$errors, ...$attributes['errors'], ...$this->ruleErrors($values, $stored), ...$this->recordErrors($values, $stored)];
        if (array_filter($errors, static fn (array $error): bool => \in_array($error['field'], ['mode', 'voucherCode', 'orderCode'], true)) === []) {
            $errors = [...$errors, ...$this->codeErrors($id, $values, $stored)];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $voucher = $id !== null ? $this->models->find(Voucher::class, $id) : new Voucher();
        if (!$voucher instanceof Voucher) {
            throw ProblemException::notFound('Unknown voucher.');
        }
        if ($id !== null) {
            $this->models->refresh($voucher);
        }
        $this->fill($voucher, $values, $stored);
        $this->models->persist($voucher);
        $this->models->flush();
        $id = (int) $voucher->getId();
        $this->models->detach($voucher);
        if ($attributes['values'] !== []) {
            $this->attributes->persist(VoucherDetails::ATTRIBUTES, $id, $attributes['values']);
        }

        return $id;
    }

    /**
     * @param Values                    $values
     * @param array<string, mixed>|null $stored
     */
    private function fill(Voucher $voucher, array $values, ?array $stored): void
    {
        $mode = $values['mode'] ?? $stored['mode'] ?? VoucherInput::GENERAL;
        if ($stored === null) {
            $value = $values['value'] ?? 0.0;
            $values += [
                'type' => VoucherType::Discount->value,
                'numberOfUnits' => 0,
                'perCustomer' => 1,
                'percental' => false,
                'minimumCharge' => ($values['percental'] ?? false) ? 0.0 : $value,
                'shippingFree' => false,
                'validFrom' => null,
                'validTo' => null,
                'tax' => 'default',
                'manufacturerId' => null,
                'strict' => false,
                'articleNumbers' => [],
                'shopId' => null,
                'customerGroupId' => null,
                'customerStreamIds' => [],
            ];
        }
        if ($mode === VoucherInput::INDIVIDUAL) {
            // Follows from the codes, see VoucherCodeRuns
            if ($stored === null || $stored['mode'] !== $mode) {
                $values['numberOfUnits'] = 0;
            } else {
                unset($values['numberOfUnits']);
            }
            $values['voucherCode'] = null;
        }
        foreach ($values as $name => $value) {
            match ($name) {
                'description' => $voucher->setDescription($value),
                'type' => $voucher->setType($value !== VoucherInput::NO_TYPE ? $value : null),
                'mode' => $voucher->setModus($value === VoucherInput::INDIVIDUAL ? 1 : 0),
                'voucherCode' => $voucher->setVoucherCode((string) $value),
                'orderCode' => $voucher->setOrderCode($value),
                'numberOfUnits' => $voucher->setNumberOfUnits($value),
                'perCustomer' => $voucher->setNumOrder($value),
                'percental' => $voucher->setPercental((int) $value),
                'value' => $voucher->setValue($value),
                'minimumCharge' => $voucher->setMinimumCharge($value),
                'shippingFree' => $voucher->setShippingFree((int) $value),
                'validFrom' => $voucher->setValidFrom($value),
                'validTo' => $voucher->setValidTo($value),
                'tax' => $voucher->setTaxConfig($value),
                'manufacturerId' => $voucher->setBindToSupplier($value),
                'strict' => $voucher->setStrict((int) $value),
                'articleNumbers' => $voucher->setRestrictArticles($value !== [] ? ';' . implode(';', $value) . ';' : ''),
                'shopId' => $voucher->setShopId($value),
                'customerGroupId' => $voucher->setCustomerGroup($value),
                'customerStreamIds' => $voucher->setCustomerStreamIds($value !== [] ? '|' . implode('|', $value) . '|' : null),
            };
        }
    }

    /**
     * Fields that belong together. Checked only if one of them is sent, so that old vouchers stay editable.
     *
     * @param Values                    $values
     * @param array<string, mixed>|null $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function ruleErrors(array $values, ?array $stored): array
    {
        $errors = [];
        $merged = $values + ($stored ?? []);
        if (isset($values['value']) || isset($values['minimumCharge']) || isset($values['percental']) || isset($values['type'])) {
            $value = (float) ($merged['value'] ?? 0);
            if (($merged['percental'] ?? false) === true) {
                if ($value > 100) {
                    $errors[] = ['field' => 'value', 'code' => 'max'];
                } elseif ($value <= 0) {
                    $errors[] = ['field' => 'value', 'code' => 'min'];
                }
            } elseif (($merged['type'] ?? VoucherType::Discount->value) === VoucherInput::NO_TYPE && ($merged['minimumCharge'] ?? $value) < $value) {
                // It would leave smaller carts again; a discount promotion is reduced
                $errors[] = ['field' => 'minimumCharge', 'code' => 'below_value'];
            }
        }
        if ((isset($values['validFrom']) || isset($values['validTo'])) && ($merged['validFrom'] ?? null) !== null && ($merged['validTo'] ?? null) !== null && $merged['validTo'] < $merged['validFrom']) {
            $errors[] = ['field' => 'validTo', 'code' => 'before_start'];
        }

        return $errors;
    }

    /**
     * Records that do not exist. Those the voucher has already stay valid.
     *
     * @param Values                    $values
     * @param array<string, mixed>|null $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function recordErrors(array $values, ?array $stored): array
    {
        $errors = [];
        foreach (self::RECORDS as $field => $table) {
            $id = $values[$field] ?? null;
            if ($id !== null && $id !== ($stored[$field] ?? null) && $this->missing($table, 'id', [$id])) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            }
        }
        $tax = $values['tax'] ?? null;
        if ($tax !== null && !\in_array($tax, VoucherInput::TAX_WORDS, true) && $tax !== ($stored['tax'] ?? null) && $this->missing('s_core_tax', 'id', [(int) $tax])) {
            $errors[] = ['field' => 'tax', 'code' => 'not_found'];
        }
        if ($this->missing('s_articles_details', 'ordernumber', array_diff($values['articleNumbers'] ?? [], $stored['articleNumbers'] ?? []))) {
            $errors[] = ['field' => 'articleNumbers', 'code' => 'not_found'];
        }
        if ($this->missing('s_customer_streams', 'id', array_diff($values['customerStreamIds'] ?? [], $stored['customerStreamIds'] ?? []))) {
            $errors[] = ['field' => 'customerStreamIds', 'code' => 'not_found'];
        }

        return $errors;
    }

    /**
     * @param array<int|string> $keys
     */
    private function missing(string $table, string $column, array $keys): bool
    {
        return $keys !== [] && (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT ' . $column . ') FROM ' . $table . ' WHERE ' . $column . ' IN (?)',
            [array_values($keys)],
            [$column === 'id' ? ArrayParameterType::INTEGER : ArrayParameterType::STRING]
        ) < \count($keys);
    }

    /**
     * Kind, code and order number.
     *
     * @param Values                    $values
     * @param array<string, mixed>|null $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function codeErrors(?int $id, array $values, ?array $stored): array
    {
        $errors = [];
        $mode = $values['mode'] ?? $stored['mode'] ?? VoucherInput::GENERAL;
        $changedMode = $stored !== null && $mode !== $stored['mode'];
        if ($mode === VoucherInput::INDIVIDUAL) {
            if (($values['voucherCode'] ?? null) !== null) {
                $errors[] = ['field' => 'voucherCode', 'code' => 'individual'];
            }
        } else {
            $merged = $values + ($stored ?? []);
            $code = $merged['voucherCode'] ?? null;
            if ($code === null) {
                $errors[] = ['field' => 'voucherCode', 'code' => 'required'];
            } elseif ($code !== ($stored['voucherCode'] ?? null) && $this->codeExists($code, $id)) {
                $errors[] = ['field' => 'voucherCode', 'code' => 'taken'];
            }
            if (($stored === null || $changedMode) && !isset($values['numberOfUnits'])) {
                $errors[] = ['field' => 'numberOfUnits', 'code' => 'required'];
            }
        }
        if ($changedMode && $id !== null && (
            $this->connection->fetchOne('SELECT 1 FROM s_emarketing_voucher_codes WHERE voucherID = ? LIMIT 1', [$id]) !== false || $this->runs->openRun($id) !== null
        )) {
            $errors[] = ['field' => 'mode', 'code' => 'has_codes'];
        }
        $orderCode = $values['orderCode'] ?? null;
        if ($orderCode !== null && $orderCode !== ($stored['orderCode'] ?? null)) {
            if ($this->connection->fetchOne('SELECT 1 FROM s_emarketing_vouchers WHERE ordercode = ? AND id <> ? LIMIT 1', [$orderCode, $id ?? 0]) !== false) {
                $errors[] = ['field' => 'orderCode', 'code' => 'taken'];
            } elseif ($this->connection->fetchOne('SELECT 1 FROM s_articles_details WHERE ordernumber = ? LIMIT 1', [$orderCode]) !== false) {
                // Orders and statistics would mix up voucher and article
                $errors[] = ['field' => 'orderCode', 'code' => 'article'];
            } elseif ($stored !== null && $this->connection->fetchOne('SELECT 1 FROM s_order_basket WHERE modus = 2 AND ordernumber = ? LIMIT 1', [$stored['orderCode']]) !== false) {
                // The order finds the voucher by this number and would not mark the code as redeemed
                $errors[] = ['field' => 'orderCode', 'code' => 'in_cart'];
            }
        }

        return $errors;
    }

    private function codeExists(string $code, ?int $id): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_emarketing_vouchers WHERE modus <> 1 AND vouchercode = ? AND id <> ? LIMIT 1', [$code, $id ?? 0]) !== false
            || $this->connection->fetchOne('SELECT 1 FROM s_emarketing_voucher_codes WHERE code = ? LIMIT 1', [$code]) !== false;
    }
}
