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
 * Makes sure that the core does not rely on bridges that are meant for plugins only (see docs/handbuch/STICHPUNKTE.md):
 * - parameter names with a leading colon (Nuevo5\Components\Dbal\Connection::normalizeNames())
 * - offset and limit as strings or floats at setFirstResult()/setMaxResults() of the ORM and DBAL query builders
 *   (Nuevo5\Components\ResultLimit::normalize())
 * - SQL function calls given as strings to Zend_Db_Select::order()/group() (engine/Library/Zend/Db/Select.php)
 * - log processors that take the record as array (Monolog 1/2; Nuevo5\Components\Log\LegacyArrayProcessor)
 * - methods of Flysystem 1 on the filesystems of the core (Nuevo5\Components\Filesystem\LegacyFilesystemMethods)
 *
 * Registered in tests/Functional/bootstrap.php: every use of these bridges during the functional tests throws
 * a LogicException with the calling code, unless the test runs it inside allow() on purpose. Uses that are
 * swallowed by a catch block are collected and reported when the test run ends; the run then exits with 1.
 */
final class CoreBridgeGuard extends AbstractLogger
{
    public const LINK_PARAMETER_COLON = BridgeDeprecation::DOCUMENTATION . '#dbal-parameter-colon';

    public const LINK_ORM_RESULT_LIMIT = BridgeDeprecation::DOCUMENTATION . '#orm-querybuilder-result-limit';

    public const LINK_DBAL_RESULT_LIMIT = BridgeDeprecation::DOCUMENTATION . '#dbal-querybuilder-result-limit';

    public const LINK_ZEND_SELECT_EXPRESSION = BridgeDeprecation::DOCUMENTATION . '#zend-db-select-order-expression';

    public const LINK_MONOLOG_ARRAY_PROCESSOR = BridgeDeprecation::DOCUMENTATION . '#monolog-array-processor';

    /**
     * Prefix of the links of the Flysystem 1 methods (one identifier per method, e.g. "flysystem-put").
     */
    public const LINK_PREFIX_FLYSYSTEM = BridgeDeprecation::DOCUMENTATION . '#flysystem-';

    private const ADVICE_FLYSYSTEM = 'Method of Flysystem 1 called on a filesystem by %s. Use the method of League\Flysystem\FilesystemOperator (Flysystem 3), e.g. write() instead of put(), fileSize() instead of getSize().';

    /**
     * Guarded bridges: link of the deprecation => advice for the error message.
     */
    private const ADVICE = [
        self::LINK_PARAMETER_COLON => 'Parameter name with a leading colon passed to the database connection by %s. Pass the name without the colon, e.g. "id" instead of ":id".',
        self::LINK_ORM_RESULT_LIMIT => 'Offset or limit that is not an integer passed to setFirstResult()/setMaxResults() of the ORM query builder by %s. Cast the value, e.g. (int) $request->getParam(\'start\') or ResultLimit::toNullableInt() for an optional limit.',
        self::LINK_DBAL_RESULT_LIMIT => 'Offset or limit that is not an integer passed to setFirstResult()/setMaxResults() of the DBAL query builder by %s. Cast the value, e.g. (int) $request->getParam(\'start\') or ResultLimit::toNullableInt() for an optional limit.',
        self::LINK_ZEND_SELECT_EXPRESSION => 'SQL function call given as a string to Zend_Db_Select::order()/group() (or as $order to Zend_Db_Table::fetchAll()/fetchRow()) by %s. Pass a Zend_Db_Expr object, e.g. new Zend_Db_Expr(\'RAND()\').',
        self::LINK_MONOLOG_ARRAY_PROCESSOR => 'Log processor that takes the record as array (Monolog 1/2) used by %s. Declare the parameter as Monolog\LogRecord and change $record->extra.',
    ];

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
     * Runs the callback with the bridges allowed; only for tests of the bridges themselves.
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
        $link = $context['link'] ?? null;
        if (!\is_string($link) || self::$allowed > 0) {
            return;
        }
        $advice = self::ADVICE[$link] ?? (str_starts_with($link, self::LINK_PREFIX_FLYSYSTEM) ? self::ADVICE_FLYSYSTEM : null);
        if ($advice === null) {
            return;
        }

        $caller = self::findCaller();
        self::$violations[$caller] = (self::$violations[$caller] ?? 0) + 1;

        throw new LogicException(sprintf($advice, $caller));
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

        fwrite(\STDERR, \PHP_EOL . 'Bridges for plugins (see ' . BridgeDeprecation::DOCUMENTATION . ') used by the core:' . \PHP_EOL);
        foreach (self::$violations as $caller => $count) {
            fwrite(\STDERR, sprintf('  %s (%dx)', $caller, $count) . \PHP_EOL);
        }
        exit(1);
    }

    /**
     * First frame outside the bridges, Doctrine and this guard, i.e. the code that executed the query.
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
                || str_contains($file, '/engine/Nuevo5/Components/ResultLimit.php')
                || str_contains($file, '/engine/Shopware/Components/Model/QueryBuilder.php')
                || str_contains($file, '/engine/Library/Doctrine/')
                || str_contains($file, '/engine/Library/Zend/Db/')
                || str_contains($file, '/engine/Nuevo5/Components/Log/')
                || str_contains($file, '/engine/Shopware/Components/Logger.php')
                || str_contains($file, '/engine/Nuevo5/Components/Filesystem/')
                || str_contains($file, '/engine/Shopware/Components/Filesystem/PrefixFilesystem.php')
            ) {
                continue;
            }

            return $file . ':' . ($frame['line'] ?? 0);
        }

        return 'unknown caller';
    }
}
