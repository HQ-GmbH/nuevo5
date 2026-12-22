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

namespace Nuevo5\AdminApi\SystemInfo;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Shopware\Components\Check\MySQLVersionExtractor;

/**
 * How long PHP and the database get security updates from their makers. The dates are part of the release and are not
 * asked on the internet: they belong to the day AS_OF and need care with every release (docs/backend/system-info.md).
 * A Linux distribution can supply updates for longer.
 */
class SupportEnd
{
    public const PHP = 'php';
    public const MYSQL = 'mysql';
    public const MARIADB = 'mariadb';

    /**
     * Day on which the dates were looked through
     */
    public const AS_OF = '2026-12-22';

    /**
     * From then on newer dates may exist
     */
    private const OUTDATED_AFTER_DAYS = 550;

    private const SOON_DAYS = 180;

    /**
     * product => version => last day with security updates of the maker
     */
    private const DATES = [
        // PHP: end of security support, 31 December of the fourth year
        self::PHP => ['8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31'],
        // MySQL: end of support of the long-term versions (Premier Support for 8.4)
        self::MYSQL => ['8.0' => '2026-04-30', '8.4' => '2029-04-30'],
        // MariaDB: end of life of the community versions with long-term support
        self::MARIADB => ['10.6' => '2026-07-06', '10.11' => '2028-02-16', '11.4' => '2029-05-29', '11.8' => '2028-06-04'],
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{0: string, 1: string} product and version
     */
    public function database(): array
    {
        [$platform, $version] = MySQLVersionExtractor::extract((string) $this->connection->fetchOne('SELECT VERSION()'));

        return [$platform === 'mariadb' ? self::MARIADB : self::MYSQL, (string) $version];
    }

    /**
     * Last day with security updates, null if this list does not know the version.
     */
    public static function date(string $product, string $version): ?string
    {
        return preg_match('/^(\d+\.\d+)/', $version, $match) === 1 ? self::DATES[$product][$match[1]] ?? null : null;
    }

    /**
     * @return array{asOf: string, products: list<array{product: string, version: string, until: string|null, state: string}>}
     */
    public function describe(DateTimeImmutable $now): array
    {
        [$database, $databaseVersion] = $this->database();
        $products = [];
        foreach ([[self::PHP, \PHP_VERSION], [$database, $databaseVersion]] as [$product, $version]) {
            $products[] = ['product' => $product, 'version' => $version, 'until' => self::date($product, $version), 'state' => self::state(self::date($product, $version), $now)];
        }

        return ['asOf' => self::AS_OF, 'products' => $products];
    }

    /**
     * @return list<CheckFinding>
     */
    public function findings(string $product, string $version, DateTimeImmutable $now): array
    {
        $until = self::date($product, $version);
        $params = ['version' => $version, 'until' => (string) $until, 'asOf' => self::AS_OF];
        $findings = match (self::state($until, $now)) {
            'ended' => [CheckFinding::of('ended', Severity::Warning, $params)],
            'soon' => [CheckFinding::of('soon', Severity::Hint, $params)],
            'unknown' => [CheckFinding::of('unknown', Severity::Unknown, ['version' => $version, 'asOf' => self::AS_OF])],
            default => [],
        };
        if ($now > (new DateTimeImmutable(self::AS_OF))->modify('+' . self::OUTDATED_AFTER_DAYS . ' days')) {
            $findings[] = CheckFinding::of('outdated', Severity::Hint, ['asOf' => self::AS_OF]);
        }

        return $findings;
    }

    private static function state(?string $until, DateTimeImmutable $now): string
    {
        $today = $now->format('Y-m-d');

        return match (true) {
            $until === null => 'unknown',
            $until < $today => 'ended',
            $until < $now->modify('+' . self::SOON_DAYS . ' days')->format('Y-m-d') => 'soon',
            default => 'supported',
        };
    }
}
