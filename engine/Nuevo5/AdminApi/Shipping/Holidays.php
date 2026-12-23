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

use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\HolidayTableUpdater;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Dispatch\Holiday;
use Throwable;

/**
 * Holidays on which shipping methods can be switched off.
 *
 * @phpstan-import-type Rule from HolidayRule
 */
class Holidays
{
    private const TYPE = 'holiday';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly UsageCheck $usages,
        private readonly HolidayTableUpdater $dates,
    ) {
    }

    /**
     * All holidays, the next one first.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $holidays = array_map($this->describe(...), $this->rows(''));
        usort($holidays, static fn (array $a, array $b): int => [$a['date'], $a['name'], $a['id']] <=> [$b['date'], $b['name'], $b['id']]);

        return $holidays;
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id): array
    {
        return $this->describe($this->row($id));
    }

    /**
     * @param array<string, mixed> $body
     */
    public function save(?int $id, array $body): int
    {
        return $this->transaction(function () use ($id, $body): int {
            $stored = $id !== null ? $this->row($id, true) : null;
            if ($stored !== null) {
                $body = ChangeGuard::check(self::fingerprint($stored), $body, 'The holiday was changed in the meantime.');
            } else {
                $body += ['name' => null, 'rule' => null];
            }
            $fields = new BodyFields($body, ['name', 'rule']);
            $holiday = $id !== null ? $this->models->find(Holiday::class, $id) ?? throw ProblemException::notFound('Unknown holiday.') : new Holiday();
            if (\array_key_exists('name', $body)) {
                $name = $fields->text('name', 255);
                if (!TranslationStore::isStorable($name)) {
                    // The database would cut the name off there
                    $fields->error('name', 'characters');
                }
                $holiday->setName($name);
            }
            $current = $stored !== null ? HolidayRule::parse($stored['calculation']) : null;
            if (\array_key_exists('rule', $body) && $body['rule'] !== $current) {
                $rule = self::rule($fields, $body['rule']);
                if ($rule !== null) {
                    $holiday->setCalculation($rule['type'] === 'fixed' ? HolidayRule::sql('fixed', $rule['month'], $rule['day']) : HolidayRule::sql('easter', $rule['offset']));
                    $next = HolidayRule::next($rule, new DateTimeImmutable());
                    \assert($next !== null);
                    $holiday->setDate(DateTime::createFromImmutable($next));
                }
            }
            $fields->assertValid();
            $this->models->persist($holiday);
            $this->models->flush();

            return (int) $holiday->getId();
        });
    }

    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->transaction(function () use ($id, $force, $context): void {
            $this->row($id, true);
            $this->usages->assertDeletable(self::TYPE, $id, $force, $context);
            $this->connection->delete('s_premium_dispatch_holidays', ['holidayID' => $id]);
            $holiday = $this->models->find(Holiday::class, $id);
            if ($holiday !== null) {
                $this->models->remove($holiday);
                $this->models->flush();
            }
        });
    }

    /**
     * @return array{type: 'fixed', month: int, day: int}|array{type: 'easter', offset: int}|null
     */
    private static function rule(BodyFields $fields, mixed $value): ?array
    {
        if (!\is_array($value)) {
            $fields->error('rule', $value === null ? 'required' : 'type');

            return null;
        }
        $type = $value['type'] ?? null;
        if ($type === 'fixed') {
            $input = new BodyFields($value, ['type', 'month', 'day'], 'rule.');
            $rule = ['type' => 'fixed', 'month' => $input->integer('month', 1, 12), 'day' => $input->integer('day', 1, 31)];
            if ($input->errors() === [] && !HolidayRule::isDay($rule['month'], $rule['day'])) {
                $input->error('day', $rule['month'] === 2 && $rule['day'] === 29 ? 'leap_day' : 'day');
            }
        } elseif ($type === 'easter') {
            $input = new BodyFields($value, ['type', 'offset'], 'rule.');
            $rule = ['type' => 'easter', 'offset' => $input->integer('offset', -HolidayRule::MAX_OFFSET, HolidayRule::MAX_OFFSET)];
        } else {
            $fields->error('rule.type', 'option');

            return null;
        }
        foreach ($input->errors() as $error) {
            $fields->error($error['field'], $error['code']);
        }

        return $rule;
    }

    /**
     * @param array{id: int, name: string, calculation: string, date: string, methods: int} $row
     *
     * @return array<string, mixed>
     */
    private function describe(array $row): array
    {
        $rule = HolidayRule::parse($row['calculation']);
        $next = HolidayRule::next($rule, new DateTimeImmutable());

        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'rule' => $rule,
            // The shop updates the stored date when a customer opens the checkout, so it may have passed
            'date' => $next?->format('Y-m-d') ?? ($row['date'] < date('Y-m-d') ? $this->dates->getNextDate($row['calculation']) : null) ?? $row['date'],
            'shippingMethodCount' => $row['methods'],
            'changed' => self::fingerprint($row),
        ];
    }

    /**
     * @return array{id: int, name: string, calculation: string, date: string, methods: int}
     */
    private function row(int $id, bool $lock = false): array
    {
        if ($lock) {
            $this->connection->fetchOne('SELECT 1 FROM s_premium_holidays WHERE id = ? FOR UPDATE', [$id]);
        }

        return $this->rows('WHERE h.id = ?', [$id])[0] ?? throw ProblemException::notFound('Unknown holiday.');
    }

    /**
     * @param list<int> $parameters
     *
     * @return list<array{id: int, name: string, calculation: string, date: string, methods: int}>
     */
    private function rows(string $where, array $parameters = []): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'calculation' => (string) $row['calculation'],
            'date' => (string) $row['date'],
            'methods' => (int) $row['methods'],
        ], $this->connection->fetchAllAssociative(
            'SELECT h.id, h.name, h.calculation, h.date, (SELECT COUNT(*) FROM s_premium_dispatch_holidays dh JOIN s_premium_dispatch d ON d.id = dh.dispatchID WHERE dh.holidayID = h.id) AS methods FROM s_premium_holidays h ' . $where,
            $parameters
        ));
    }

    /**
     * @param array{name: string, calculation: string, ...} $row
     */
    private static function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint(['name' => $row['name'], 'calculation' => $row['calculation']]);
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
