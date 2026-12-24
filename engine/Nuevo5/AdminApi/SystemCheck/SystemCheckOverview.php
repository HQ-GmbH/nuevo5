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

namespace Nuevo5\AdminApi\SystemCheck;

use DateTimeImmutable;
use Nuevo5\AdminApi\Controller\DashboardController;
use Nuevo5\AdminApi\Security\AdminApiContext;
use stdClass;

/**
 * The traffic light with the entries a user may see.
 *
 * Whoever lacks the right of a check sees only how serious its result is. Of the security checks not even that: the
 * name of a check with its state already tells the weak spot, so they appear as one entry with the worst state.
 *
 * @phpstan-import-type StoredResult from SystemCheckRunner
 * @phpstan-import-type PluginTexts from PluginChecks
 *
 * @phpstan-type Entry array{key: string, group: string, status: string|null, restricted: bool, count: int, details: list<array{code: string, severity: string, count: int, params: stdClass}>, acknowledged: int, checkedAt: string|null, live: bool, onDemand: bool, nightly: bool, listed: bool, acknowledgeable: bool, plugin: PluginTexts|null}
 */
class SystemCheckOverview
{
    public const UNCHECKED = 'unchecked';

    /**
     * The cron job checks once a day; after two days it seems to have stopped.
     */
    private const STALE = '-48 hours';

    private const TOP = 3;

    public function __construct(
        private readonly SystemCheckRegistry $registry,
        private readonly SystemCheckRunner $runner,
        private readonly Acknowledgements $acknowledgements,
        private readonly PluginChecks $plugins,
    ) {
    }

    /**
     * @return array{status: string, counts: array<string, int>, unchecked: int, stale: bool, checkedAt: string|null, checks: list<Entry>}
     */
    public function read(AdminApiContext $context, CheckContext $checkContext): array
    {
        $results = $this->runner->results();
        $acknowledged = $this->acknowledgements->counts($checkContext->now);
        $limit = $checkContext->now->modify(self::STALE);
        $entries = $statuses = [];
        $stale = false;
        $checkedAt = null;
        $hidden = null;
        foreach ($this->registry->all() as $check) {
            $result = $this->result($check, $checkContext, $results);
            if ($result !== null || !$check->onDemand || !$check->webOnly) {
                // Nothing ever runs the others by itself, so they must not keep the light from turning green
                $statuses[] = $result['status'] ?? null;
            }
            if ($result !== null && !$check->live) {
                $checkedAt = max($checkedAt, $result['checkedAt']);
                $stale = $stale || ($check->isNightly() && new DateTimeImmutable($result['checkedAt']) < $limit);
            }
            if ($check->group === SystemCheck::GROUP_SECURITY && !$context->isAllowed('systeminfo', 'security')) {
                $hidden = Severity::from($hidden ?? 'ok')->max(Severity::from($result['status'] ?? 'unknown'))->value;
                continue;
            }
            $entries[] = $this->entry($check, $context, $result, $acknowledged[$check->key] ?? 0);
        }
        if ($hidden !== null) {
            $entries[] = [
                'key' => SystemCheck::GROUP_SECURITY, 'group' => SystemCheck::GROUP_SECURITY, 'status' => $hidden, 'restricted' => true,
                'count' => 0, 'details' => [], 'acknowledged' => 0, 'checkedAt' => null,
                'live' => false, 'onDemand' => false, 'nightly' => false, 'listed' => false, 'acknowledgeable' => false, 'plugin' => null,
            ];
        }

        return self::light($statuses) + ['stale' => $stale, 'checkedAt' => $checkedAt, 'checks' => $entries];
    }

    /**
     * @return Entry
     */
    public function find(SystemCheck $check, AdminApiContext $context, CheckContext $checkContext): array
    {
        return $this->entry($check, $context, $this->result($check, $checkContext, $this->runner->results()), $this->acknowledgements->counts($checkContext->now)[$check->key] ?? 0);
    }

    /**
     * For the start page.
     *
     * @return array{status: string, counts: array<string, int>, unchecked: int, stale: bool, checkedAt: string|null, cron: string, closed: bool, top: list<Entry>}
     */
    public function summary(AdminApiContext $context, CheckContext $checkContext): array
    {
        $overview = $this->read($context, $checkContext);
        $byKey = array_column($overview['checks'], null, 'key');
        $serious = array_filter($overview['checks'], static fn (array $entry): bool => \in_array($entry['status'], [Severity::Error->value, Severity::Warning->value], true));
        usort($serious, static fn (array $a, array $b): int => Severity::from((string) $b['status'])->rank() <=> Severity::from((string) $a['status'])->rank());
        unset($overview['checks']);

        return $overview + [
            'cron' => $byKey['cron']['status'] ?? Severity::Unknown->value,
            'closed' => ($byKey['maintenance-mode']['status'] ?? null) === Severity::Warning->value,
            'top' => \array_slice($serious, 0, self::TOP),
        ];
    }

    /**
     * Hints and unknown results do not colour the light, but as long as a check has never run it is not green either.
     *
     * @param list<string|null> $statuses null: never checked
     *
     * @return array{status: string, counts: array<string, int>, unchecked: int}
     */
    public static function light(array $statuses): array
    {
        $counts = array_fill_keys(array_map(static fn (Severity $severity): string => $severity->value, array_reverse(Severity::cases())), 0);
        $unchecked = 0;
        foreach ($statuses as $status) {
            if ($status === null) {
                ++$unchecked;
            } else {
                ++$counts[$status];
            }
        }
        $status = match (true) {
            $counts['error'] > 0 => Severity::Error->value,
            $counts['warning'] > 0 => Severity::Warning->value,
            $unchecked > 0 || $statuses === [] => self::UNCHECKED,
            default => Severity::Ok->value,
        };

        return ['status' => $status, 'counts' => $counts, 'unchecked' => $unchecked];
    }

    /**
     * @param array<string, StoredResult> $results
     *
     * @return StoredResult|null
     */
    private function result(SystemCheck $check, CheckContext $context, array $results): ?array
    {
        if (!$check->live) {
            $result = $results[$check->key] ?? null;

            return $result !== null && Severity::tryFrom($result['status']) !== null ? $result : null;
        }
        $result = $this->runner->evaluate($check, $context);

        return ['status' => $result->status->value, 'count' => $result->count, 'details' => $result->details, 'checkedAt' => $context->now->format(DATE_ATOM)];
    }

    /**
     * @param StoredResult|null $result
     *
     * @return Entry
     */
    private function entry(SystemCheck $check, AdminApiContext $context, ?array $result, int $acknowledged): array
    {
        $allowed = $check->isAllowed($context);

        return [
            'key' => $check->key,
            'group' => $check->group,
            'status' => $result['status'] ?? null,
            'restricted' => !$allowed,
            'count' => $allowed ? $result['count'] ?? 0 : 0,
            'details' => $allowed ? array_map(static fn (array $detail): array => ['params' => (object) $detail['params']] + $detail, $result['details'] ?? []) : [],
            'acknowledged' => $allowed ? $acknowledged : 0,
            'checkedAt' => $result['checkedAt'] ?? null,
            'live' => $check->live,
            'onDemand' => $check->onDemand,
            'nightly' => $check->isNightly(),
            'listed' => $check->listed,
            'acknowledgeable' => $check->acknowledgeable !== false,
            'plugin' => $check instanceof PluginSystemCheck ? $this->plugins->describe($check, DashboardController::language($context)) : null,
        ];
    }
}
