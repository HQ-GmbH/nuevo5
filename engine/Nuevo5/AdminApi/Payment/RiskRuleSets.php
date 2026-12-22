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

use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Payment\Payment;
use Shopware\Models\Payment\RuleSet;
use Throwable;

/**
 * Rules that block a payment method. Each has one condition or two that must both be met; one matching rule is enough.
 * Saves with Doctrine as the Ext JS backend does.
 *
 * @phpstan-type StoredRule array{id: int, rule1: string, value1: string, rule2: string, value2: string}
 * @phpstan-type Condition array{rule: string, value: string}
 */
class RiskRuleSets
{
    private const MAX_RULES = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly RiskRuleCatalog $catalog,
        private readonly RiskRuleValues $values,
        private readonly FallbackPayment $fallback,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $paymentId): array
    {
        $payment = $this->connection->fetchAssociative('SELECT id, name, description, active FROM s_core_paymentmeans WHERE id = ?', [$paymentId]);
        if ($payment === false) {
            throw ProblemException::notFound('Unknown payment method.');
        }
        $rules = $this->stored($paymentId);

        return [
            'payment' => [
                'id' => $paymentId,
                'name' => (string) $payment['name'],
                'description' => (string) $payment['description'],
                'active' => (int) $payment['active'] === 1,
                'fallbackShops' => $this->fallback->shops()[$paymentId] ?? [],
            ],
            'rules' => array_map(fn (array $rule): array => [
                'id' => $rule['id'],
                'first' => $this->describe($rule['rule1'], $rule['value1']),
                'second' => $this->describe($rule['rule2'], $rule['value2']),
            ], $rules),
            'changed' => ChangeGuard::fingerprint($rules),
        ];
    }

    /**
     * Replaces the rules of a payment method. Conditions that did not change are kept as they are, also those nobody
     * knows here; new and changed ones must be in the catalog.
     *
     * @param array<string, mixed> $body
     */
    public function save(int $paymentId, array $body, AdminApiContext $context): void
    {
        $this->connection->beginTransaction();
        try {
            if ($this->connection->fetchOne('SELECT 1 FROM s_core_paymentmeans WHERE id = ? FOR UPDATE', [$paymentId]) === false) {
                throw ProblemException::notFound('Unknown payment method.');
            }
            $stored = $this->stored($paymentId, true);
            $body = ChangeGuard::check(ChangeGuard::fingerprint($stored), $body, 'The rules were changed in the meantime.');
            $rules = $this->check($body, array_column($stored, null, 'id'));
            $removed = array_diff(array_column($stored, 'id'), array_column($rules, 'id'));
            if ($removed !== [] && !$context->isAllowed('riskmanagement', 'delete')) {
                throw ProblemException::forbidden('Removing rules needs the privilege riskmanagement/delete.');
            }
            foreach ($removed as $id) {
                $this->models->remove($this->model($id));
            }
            $payment = $this->models->getReference(Payment::class, $paymentId) ?? throw new LogicException('Missing payment method.');
            foreach ($rules as $rule) {
                $model = $rule['id'] !== null ? $this->model($rule['id']) : new RuleSet();
                $model->setPaymentId($paymentId);
                $model->setPayment($payment);
                $model->setRule1($rule['rule1']);
                $model->setValue1($rule['value1']);
                $model->setRule2($rule['rule2']);
                $model->setValue2($rule['value2']);
                $this->models->persist($model);
            }
            $this->models->flush();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        } finally {
            $this->models->clear();
        }
    }

    /**
     * @return array{rule: string, value: string, label: string|null, known: bool, issue: string|null}|null
     */
    private function describe(string $name, string $value): ?array
    {
        if ($name === '') {
            return null;
        }
        $rule = $this->catalog->get($name);

        return [
            'rule' => $name,
            'value' => $value,
            'label' => $rule !== null ? $this->values->label($rule, $value) : null,
            'known' => $rule !== null,
            'issue' => match (true) {
                !$this->catalog->isRunnable($name) => 'not_runnable',
                $rule !== null => $this->values->issue($rule, $value),
                default => null,
            },
        ];
    }

    /**
     * @param array<string, mixed>   $body
     * @param array<int, StoredRule> $stored by id
     *
     * @return list<array{id: int|null, rule1: string, value1: string, rule2: string, value2: string}>
     */
    private function check(array $body, array $stored): array
    {
        $errors = [];
        foreach (array_diff(array_keys($body), ['rules']) as $name) {
            $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
        }
        $input = $body['rules'] ?? null;
        if (!\is_array($input) || !array_is_list($input) || \count($input) > self::MAX_RULES) {
            throw ProblemException::invalidFields([...$errors, ['field' => 'rules', 'code' => match (true) {
                $input === null => 'required',
                \is_array($input) && array_is_list($input) => 'too_many',
                default => 'type',
            }]]);
        }
        $rules = [];
        foreach ($input as $index => $entry) {
            $field = 'rules.' . $index;
            if (!\is_array($entry) || array_diff(array_keys($entry), ['id', 'first', 'second']) !== []) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            $id = $entry['id'] ?? null;
            if ($id !== null && (!\is_int($id) || !isset($stored[$id]) || \in_array($id, array_column($rules, 'id'), true))) {
                $errors[] = ['field' => $field . '.id', 'code' => 'not_found'];
                continue;
            }
            $old = $id !== null ? $stored[$id] : null;
            $found = \count($errors);
            $first = $this->condition($entry['first'] ?? null, $old !== null ? ['rule' => $old['rule1'], 'value' => $old['value1']] : null, $field . '.first', $errors);
            $second = $this->condition($entry['second'] ?? null, $old !== null ? ['rule' => $old['rule2'], 'value' => $old['value2']] : null, $field . '.second', $errors);
            if ($first['rule'] === '' && \count($errors) === $found && ($old === null || $old['rule1'] !== '' || $second['rule'] !== $old['rule2'])) {
                // The shop ignores rules without the first condition; a wrong one has its own error
                $errors[] = ['field' => $field . '.first', 'code' => 'required'];
            }
            $rules[] = [
                'id' => $id,
                'rule1' => $first['rule'],
                'value1' => $first['value'],
                'rule2' => $second['rule'],
                'value2' => $second['value'],
            ];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $rules;
    }

    /**
     * @param Condition|null                           $old
     * @param list<array{field: string, code: string}> $errors
     *
     * @return Condition
     */
    private function condition(mixed $input, ?array $old, string $field, array &$errors): array
    {
        $empty = ['rule' => '', 'value' => ''];
        if ($input === null) {
            return $old !== null && $old['rule'] === '' ? $old : $empty;
        }
        if (!\is_array($input) || array_diff(array_keys($input), ['rule', 'value']) !== [] || !\is_string($input['rule'] ?? null) || !\is_string($input['value'] ?? '')) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return $empty;
        }
        $condition = ['rule' => $input['rule'], 'value' => $input['value'] ?? ''];
        if ($condition === $old) {
            return $old;
        }
        $rule = $this->catalog->get($condition['rule']);
        if ($rule === null) {
            $errors[] = ['field' => $field . '.rule', 'code' => $condition['rule'] === '' ? 'required' : 'option'];

            return $empty;
        }
        ['value' => $value, 'error' => $error] = $this->values->check($rule, $condition['value']);
        if ($error !== null) {
            $errors[] = ['field' => $field . '.value', 'code' => $error];
        }

        return ['rule' => $rule->name, 'value' => $value];
    }

    /**
     * @return list<StoredRule>
     */
    private function stored(int $paymentId, bool $lock = false): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'rule1' => (string) $row['rule1'],
            'value1' => (string) $row['value1'],
            'rule2' => (string) $row['rule2'],
            'value2' => (string) $row['value2'],
        ], $this->connection->fetchAllAssociative('SELECT id, rule1, value1, rule2, value2 FROM s_core_rulesets WHERE paymentID = ? ORDER BY id' . ($lock ? ' FOR UPDATE' : ''), [$paymentId]));
    }

    private function model(int $id): RuleSet
    {
        $model = $this->models->find(RuleSet::class, $id) ?? throw ProblemException::notFound('Unknown rule.');
        $this->models->refresh($model);

        return $model;
    }
}
