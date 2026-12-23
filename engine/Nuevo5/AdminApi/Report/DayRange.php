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

namespace Nuevo5\AdminApi\Report;

use DateTimeImmutable;
use Nuevo5\AdminApi\Http\ProblemException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Range of days of a report, both included, from the query parameters "from" and "to" (YYYY-MM-DD).
 */
final class DayRange
{
    private function __construct(public readonly DateTimeImmutable $from, public readonly DateTimeImmutable $to)
    {
    }

    /**
     * @param string $default beginning without "from", relative to the last day, e.g. "-29 days"
     */
    public static function fromRequest(Request $request, string $default, int $maxDays): self
    {
        $to = self::day($request, 'to') ?? new DateTimeImmutable('today');
        $from = self::day($request, 'from') ?? $to->modify($default);
        if ($from > $to) {
            throw ProblemException::badRequest('"from" must not be after "to".');
        }
        if ((int) $from->diff($to)->days >= $maxDays) {
            throw ProblemException::badRequest(\sprintf('The range must not be longer than %d days.', $maxDays));
        }

        return new self($from, $to);
    }

    /**
     * First day after the range, for "< until".
     */
    public function until(): string
    {
        return $this->to->modify('+1 day')->format('Y-m-d');
    }

    /**
     * Beginnings of all intervals the range touches: days, weeks from Monday or months.
     *
     * @param 'day'|'week'|'month' $interval
     *
     * @return list<DateTimeImmutable>
     */
    public function steps(string $interval): array
    {
        $step = match ($interval) {
            'day' => $this->from,
            'week' => $this->from->modify('monday this week'),
            'month' => $this->from->modify('first day of this month'),
        };
        $steps = [];
        for (; $step <= $this->to; $step = $step->modify('+1 ' . $interval)) {
            $steps[] = $step;
        }

        return $steps;
    }

    private static function day(Request $request, string $name): ?DateTimeImmutable
    {
        $value = $request->query->all()[$name] ?? null;
        if ($value === null) {
            return null;
        }
        $day = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($day === false || $day->format('Y-m-d') !== $value || $day->format('Y') < 1000) {
            throw ProblemException::badRequest(\sprintf('"%s" must be a day (YYYY-MM-DD).', $name));
        }

        return $day;
    }
}
