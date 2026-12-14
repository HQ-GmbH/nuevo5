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

namespace Shopware\Tests\Functional\Helper;

use Doctrine\Deprecations\Deprecation;
use LogicException;
use Nuevo5\Components\BridgeDeprecation;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Makes sure that the core no longer relies on the bridge for parameter names with a leading colon
 * (Nuevo5\Components\Dbal\Connection::normalizeNames(), see docs/handbuch/STICHPUNKTE.md).
 *
 * Registered in tests/Functional/bootstrap.php: every use of the bridge during the functional tests throws
 * a LogicException with the calling code, unless the test runs it inside allow() on purpose. Uses that are
 * swallowed by a catch block are collected and reported when the test run ends; the run then exits with 1.
 */
final class ColonParameterBridgeGuard extends AbstractLogger
{
    public const LINK = BridgeDeprecation::DOCUMENTATION . '#dbal-parameter-colon';

    private static bool $registered = false;

    private static int $allowed = 0;

    /**
     * @var array<string, int>
     */
    private static array $violations = [];

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        // Without deduplication every use reaches the logger, not only the first one of the run.
        Deprecation::withoutDeduplication();
        Deprecation::enableWithPsrLogger(new self());
        register_shutdown_function([self::class, 'reportViolations']);
    }

    /**
     * Runs the callback with the bridge allowed; only for tests of the bridge itself.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public static function allow(callable $callback): mixed
    {
        ++self::$allowed;
        try {
            return $callback();
        } finally {
            --self::$allowed;
        }
    }

    /**
     * @param string|Stringable    $message
     * @param array<string, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        if (($context['link'] ?? null) !== self::LINK || self::$allowed > 0) {
            return;
        }

        $caller = self::findCaller();
        self::$violations[$caller] = (self::$violations[$caller] ?? 0) + 1;

        throw new LogicException(sprintf('Parameter name with a leading colon passed to the database connection by %s. Pass the name without the colon, e.g. "id" instead of ":id".', $caller));
    }

    /**
     * Returns and forgets the uses recorded for one file; only for the test of this guard.
     *
     * @return array<string, int> calling code (file:line) => number of uses
     */
    public static function takeViolations(string $file): array
    {
        $taken = [];
        foreach (self::$violations as $caller => $count) {
            if (str_starts_with($caller, $file . ':')) {
                $taken[$caller] = $count;
                unset(self::$violations[$caller]);
            }
        }

        return $taken;
    }

    /**
     * @internal called on shutdown
     */
    public static function reportViolations(): void
    {
        if (self::$violations === []) {
            return;
        }

        fwrite(\STDERR, \PHP_EOL . 'Parameter names with a leading colon (bridge dbal-parameter-colon) used by:' . \PHP_EOL);
        foreach (self::$violations as $caller => $count) {
            fwrite(\STDERR, sprintf('  %s (%dx)', $caller, $count) . \PHP_EOL);
        }
        exit(1);
    }

    /**
     * First frame outside the bridge, Doctrine and this guard, i.e. the code that executed the query.
     */
    private static function findCaller(): string
    {
        foreach (debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = $frame['file'] ?? '';
            if ($file === ''
                || $file === __FILE__
                || str_contains($file, '/vendor/')
                || str_contains($file, '/engine/Nuevo5/Components/Dbal/')
                || str_contains($file, '/engine/Nuevo5/Components/BridgeDeprecation.php')
                || str_contains($file, '/engine/Library/Doctrine/')
            ) {
                continue;
            }

            return $file . ':' . ($frame['line'] ?? 0);
        }

        return 'unknown caller';
    }
}
