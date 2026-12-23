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

namespace Nuevo5\AdminApi\Setup;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRegistry;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRunner;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What is still missing after the installation or the change to nuevo5. Nothing about the state is stored except for
 * the items marked as not needed: every call reads the data of the shop.
 *
 * @phpstan-import-type Skip from SetupSkips
 *
 * @phpstan-type Entry array{key: string, status: string, restricted: bool, findings: list<array{code: string, count: int, check: string|null, shops: list<string>}>, facts: list<string>, factCount: int, skipped: Skip|null}
 * @phpstan-type Counts array{open: int, done: int, skipped: int, unknown: int}
 */
class SetupChecklist
{
    public const OPEN = 'open';
    public const DONE = 'done';
    public const SKIPPED = 'skipped';
    /**
     * Could not be found out
     */
    public const UNKNOWN = 'unknown';

    private const MAX_FACTS = 5;
    private const MAX_SHOPS = 5;

    public function __construct(
        private readonly SetupItems $items,
        private readonly SetupSkips $skips,
        private readonly SystemCheckRegistry $checks,
        private readonly SystemCheckRunner $runner,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{complete: bool, counts: Counts, items: list<Entry>}
     */
    public function read(AdminApiContext $context): array
    {
        $skips = $this->skips->all();
        $checkContext = new CheckContext();
        $shops = $this->items->shopNames();
        $entries = [];
        foreach ($this->items->all() as $key => $item) {
            $skip = $skips[$key] ?? null;
            [$findings, $failed] = $this->findings($item, $checkContext);
            try {
                $facts = $item->facts !== null ? ($item->facts)() : [];
            } catch (Throwable $exception) {
                $facts = [];
                $this->log($key, $exception);
            }
            $status = self::status($findings !== [], $failed, $skip !== null);
            $allowed = $item->isAllowed($context);
            $entries[] = [
                'key' => $key,
                'status' => $status,
                'restricted' => !$allowed,
                'findings' => $allowed ? array_map(static fn (SetupFinding $finding): array => self::describe($finding, $shops), $findings) : [],
                'facts' => $allowed ? \array_slice($facts, 0, self::MAX_FACTS) : [],
                'factCount' => $allowed ? \count($facts) : 0,
                'skipped' => $allowed && $status === self::SKIPPED ? $skip : null,
            ];
        }

        $counts = array_count_values(array_column($entries, 'status'));
        $counts = [
            'open' => $counts[self::OPEN] ?? 0,
            'done' => $counts[self::DONE] ?? 0,
            'skipped' => $counts[self::SKIPPED] ?? 0,
            'unknown' => $counts[self::UNKNOWN] ?? 0,
        ];

        return ['complete' => $counts['open'] === 0 && $counts['unknown'] === 0, 'counts' => $counts, 'items' => $entries];
    }

    /**
     * For the start page: ends with the first item that is open.
     */
    public function hasOpenItems(): bool
    {
        $context = new CheckContext();
        foreach (array_diff_key($this->items->all(), $this->skips->all()) as $item) {
            if ($this->findings($item, $context)[0] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * An item that is done needs no reason any more; one that cannot be read does not count as open.
     */
    public static function status(bool $found, bool $failed, bool $skipped): string
    {
        return match (true) {
            !$found && !$failed => self::DONE,
            $skipped => self::SKIPPED,
            $found => self::OPEN,
            default => self::UNKNOWN,
        };
    }

    /**
     * @return array{0: list<SetupFinding>, 1: bool} findings and whether something could not be read
     */
    private function findings(SetupItem $item, CheckContext $context): array
    {
        $findings = [];
        try {
            foreach (($item->find)() as $finding) {
                $findings[] = $finding;
            }
        } catch (Throwable $exception) {
            $this->log($item->key, $exception);

            return [$findings, true];
        }
        // A cause of its own explains the findings of the system check as well
        if ($findings !== []) {
            return [$findings, false];
        }
        $failed = false;
        foreach ($item->checks as $check) {
            $result = $this->runner->evaluate($this->checks->get($check), $context);
            $failed = $failed || $result->status === Severity::Unknown;
            $count = 0;
            foreach ($result->details as $detail) {
                if (\in_array($detail['severity'], [Severity::Warning->value, Severity::Error->value], true)) {
                    $count += $detail['count'];
                }
            }
            if ($count > 0) {
                $findings[] = new SetupFinding($check, $count, $check);
            }
        }

        return [$findings, $failed];
    }

    /**
     * @param array<int, string> $shops names of the active shops
     *
     * @return array{code: string, count: int, check: string|null, shops: list<string>}
     */
    private static function describe(SetupFinding $finding, array $shops): array
    {
        // With a single shop there is no question which one
        $names = \count($shops) > 1 ? array_values(array_intersect_key($shops, array_flip($finding->shops))) : [];

        return ['code' => $finding->code, 'count' => $finding->count, 'check' => $finding->check, 'shops' => \array_slice($names, 0, self::MAX_SHOPS)];
    }

    private function log(string $key, Throwable $exception): void
    {
        // The message may contain SQL: only for the log
        $this->logger->error(sprintf('Setup checklist: "%s" could not be read: %s', $key, $exception->getMessage()), ['exception' => $exception]);
    }
}
