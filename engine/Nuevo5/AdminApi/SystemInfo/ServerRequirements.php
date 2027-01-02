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
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Shopware\Components\Check\Requirements;
use Throwable;

/**
 * Whether the server meets the requirements of the shop: the checks of the classic module, the clock of the database
 * and the JIT compiler of OPcache.
 *
 * @phpstan-type Check array{name: string, group: string, required: string, version: string, maxVersion: string|null, status: string}
 */
class ServerRequirements
{
    /**
     * Only the web server Apache has it, and it answers the question itself: without it the shop shows no page.
     */
    private const HIDDEN = ['mod_rewrite'];

    public function __construct(
        private readonly Requirements $requirements,
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array{summary: array{ok: int, warning: int, error: int}, checks: list<Check>, time: array{phpZone: string, databaseZone: string|null, differenceMinutes: int}}
     */
    public function read(): array
    {
        $checks = [];
        foreach ($this->requirements->toArray()['checks'] as $check) {
            if (\in_array($check['name'], self::HIDDEN, true)) {
                continue;
            }
            $maximum = (string) ($check['maxCompatibleVersion'] ?? '');
            $checks[] = [
                'name' => (string) $check['name'],
                'group' => (string) $check['group'],
                'required' => (string) $check['required'],
                'version' => (string) $check['version'],
                'maxVersion' => $maximum !== '' ? str_replace('.99', '', $maximum) : null,
                'status' => (string) $check['status'],
            ];
        }
        $jit = self::jit();
        if ($jit !== null) {
            $checks[] = $jit;
        }
        $summary = ['ok' => 0, 'warning' => 0, 'error' => 0];
        foreach ($checks as $check) {
            ++$summary[$check['status'] === 'ok' || $check['status'] === 'error' ? $check['status'] : 'warning'];
        }

        return ['summary' => $summary, 'checks' => $checks, 'time' => $this->time()];
    }

    /**
     * With the function JIT, all PHP processes can crash after the caches were cleared (docs/handbuch/STICHPUNKTE.md,
     * "OPcache-JIT ausgeschaltet lassen"). Null without OPcache.
     *
     * @return Check|null
     */
    private static function jit(): ?array
    {
        if (!\extension_loaded('Zend OPcache') || \ini_get('opcache.jit') === false) {
            return null;
        }
        $status = \function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        // The status may be blocked (opcache.restrict_api); the settings tell it as well
        $on = \is_array($status) && isset($status['jit']['on'])
            ? (bool) $status['jit']['on']
            : !\in_array(strtolower((string) \ini_get('opcache.jit')), ['', '0', 'off', 'disable'], true) && (int) \ini_get('opcache.jit_buffer_size') > 0;

        return [
            'name' => 'opcache.jit',
            'group' => 'core',
            'required' => 'off',
            'version' => $on ? (string) \ini_get('opcache.jit') : 'off',
            'maxVersion' => null,
            'status' => $on ? 'warning' : 'ok',
        ];
    }

    /**
     * Differences make times of orders and cron jobs wrong. The shop sets the time zone of its connection to that of PHP
     * ({@see \Nuevo5\Components\Dbal\SessionTimeZone}); what remains comes from config.php or from wrong clocks.
     *
     * @return array{phpZone: string, databaseZone: string|null, differenceMinutes: int}
     */
    private function time(): array
    {
        // Compares what both would write as the current local time
        $database = (string) $this->connection->fetchOne("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')");
        $utc = new DateTimeZone('UTC');
        $difference = 0;
        try {
            $difference = (new DateTimeImmutable($database, $utc))->getTimestamp() - (new DateTimeImmutable(date('Y-m-d H:i:s'), $utc))->getTimestamp();
        } catch (Throwable) {
            // unreadable time of the database: no statement
        }
        $zone = $this->connection->fetchOne('SELECT IF(@@SESSION.time_zone = \'SYSTEM\', @@system_time_zone, @@SESSION.time_zone)');

        return [
            'phpZone' => date_default_timezone_get(),
            'databaseZone' => \is_string($zone) && $zone !== '' ? $zone : null,
            'differenceMinutes' => (int) round($difference / 60),
        ];
    }
}
