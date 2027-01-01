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

namespace Nuevo5\Build;

use DateTimeImmutable;
use JsonException;

/**
 * Proof that the dependencies of a package were checked for known vulnerabilities, written by
 * .github/scripts/dependency-audit.php next to the package. Without a valid one nothing is built and nothing is signed.
 *
 * @phpstan-type Evidence array{format: int, commit: string, checkedAt: string, lockFiles: array<string, string>, exceptions: list<array{id: string, package: string, expires: string}>, packages: array<string, string>}
 */
final class AuditEvidence
{
    public const FORMAT = 1;

    /**
     * New advisories appear every day
     */
    public const MAX_HOURS = 24;

    /**
     * File next to a package: "nuevo5-1.0.0.zip" and "nuevo5-1.0.0-installation.zip" share "nuevo5-1.0.0.audit.json".
     */
    public static function file(string $package): string
    {
        return preg_replace('/(?:-installation)?\.zip$/D', '', $package) . '.audit.json';
    }

    /**
     * @param array<string, string>                                         $lockFiles  SHA-256 by path
     * @param list<array{id: string, package: string, expires: string}> $exceptions those that were needed
     */
    public static function create(string $commit, DateTimeImmutable $now, array $lockFiles, array $exceptions): string
    {
        return self::encode(['format' => self::FORMAT, 'commit' => $commit, 'checkedAt' => gmdate('Y-m-d\TH:i:s\Z', $now->getTimestamp()), 'lockFiles' => $lockFiles, 'exceptions' => $exceptions, 'packages' => []]);
    }

    /**
     * @param array<string, string> $packages SHA-256 by file name
     */
    public static function withPackages(string $evidence, array $packages): string
    {
        $data = self::decode($evidence);

        return $data !== null ? self::encode(['packages' => $packages] + $data) : $evidence;
    }

    /**
     * @return array<string, string> SHA-256 of the packages by file name
     */
    public static function packages(string $evidence): array
    {
        return self::decode($evidence)['packages'] ?? [];
    }

    /**
     * Why the evidence does not count, null if it does.
     *
     * @param string|null $commit  commit it must belong to, null: not known
     * @param string|null $package file it must belong to, null: none yet
     */
    public static function problem(string $evidence, DateTimeImmutable $now, ?string $commit, ?string $package = null): ?string
    {
        $data = self::decode($evidence);
        if ($data === null) {
            return 'it cannot be read';
        }
        if ($commit !== null && $data['commit'] !== $commit) {
            return sprintf('it belongs to commit %s', $data['commit']);
        }
        if ($package !== null && !hash_equals($data['packages'][basename($package)] ?? '', (string) hash_file('sha256', $package))) {
            return 'it belongs to another package';
        }
        $age = $now->getTimestamp() - (int) strtotime($data['checkedAt']);
        // A clock may be a little slow
        if ($age > self::MAX_HOURS * 3600 || $age < -600) {
            return sprintf('it is from %s, at most %d hours are allowed', $data['checkedAt'], self::MAX_HOURS);
        }
        foreach ($data['exceptions'] as $exception) {
            if ($exception['expires'] < gmdate('Y-m-d', $now->getTimestamp())) {
                return sprintf('the exception for %s (%s) has expired', $exception['id'], $exception['package']);
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function encode(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * @return Evidence|null
     */
    private static function decode(string $evidence): ?array
    {
        try {
            $data = json_decode($evidence, true, 8, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!\is_array($data) || ($data['format'] ?? null) !== self::FORMAT || !\is_string($data['commit'] ?? null)
            || !\is_string($data['checkedAt'] ?? null) || strtotime($data['checkedAt']) === false
            || !\is_array($data['lockFiles'] ?? null) || !\is_array($data['exceptions'] ?? null) || !\is_array($data['packages'] ?? null)
        ) {
            return null;
        }
        foreach ($data['exceptions'] as $exception) {
            if (!\is_array($exception) || !\is_string($exception['id'] ?? null) || !\is_string($exception['package'] ?? null) || !\is_string($exception['expires'] ?? null)) {
                return null;
            }
        }
        foreach ($data['packages'] as $hash) {
            if (!\is_string($hash)) {
                return null;
            }
        }

        /** @var Evidence $data */
        return $data;
    }
}
