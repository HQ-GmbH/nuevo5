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

namespace Nuevo5\AdminApi\NumberRange;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Number;
use Symfony\Component\HttpFoundation\Request;

/**
 * Changes the value of a number range and deletes ranges, for the Admin API and the classic form. The shop locks the same
 * row for each number (NumberRangeIncrementer), so both wait for each other.
 */
final class NumberRangeWriter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly NumberRanges $ranges,
        private readonly NumberRangeLog $log,
    ) {
    }

    /**
     * Sets the last number given.
     *
     * @param int  $expected  value the user has seen
     * @param bool $confirmed the user knows that numbers may be given a second time
     *
     * @throws ProblemException 404, or 409 with the code "number_changed", "numbers_issued" or "confirm_lower"
     */
    public function setNumber(int $id, int $number, int $expected, bool $confirmed, AdminApiContext $context, Request $request): void
    {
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
    }

    /**
     * @throws ProblemException 404, or 409 with the code "range_in_use" if the shop or a document type needs the range
     */
    public function delete(int $id, AdminApiContext $context, Request $request): void
    {
        $this->connection->transactional(function () use ($id, $request, $context): void {
            $row = $this->row($id, true);
            if (!$this->isDeletable((string) $row['name'])) {
                throw new ProblemException(409, 'Conflict', 'The shop needs this number range.', extensions: ['code' => 'range_in_use']);
            }
            $this->models->remove($this->range($id));
            $this->models->flush();
            $this->log->write(sprintf('deleted: %s, last number %d', $row['name'], $row['number']), $context, $request);
        });
    }

    public function isDeletable(string $name): bool
    {
        return !NumberRanges::isCore($name) && $this->ranges->purpose($name)['kind'] !== 'documents';
    }

    /**
     * @throws ProblemException 404
     *
     * @return array<string, mixed>
     */
    public function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT name, `desc` AS description, number FROM s_order_number WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? $row : throw ProblemException::notFound('Unknown number range.');
    }

    /**
     * Read again: the shop writes the number without the entity manager.
     *
     * @throws ProblemException 404
     */
    public function range(int $id): Number
    {
        $range = $this->models->find(Number::class, $id) ?? throw ProblemException::notFound('Unknown number range.');
        $this->models->refresh($range);

        return $range;
    }
}
