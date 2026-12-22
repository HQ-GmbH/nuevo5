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

/**
 * Compares the files of the shop with the check sums of the release package. A development version has no check sums.
 */
class FileIntegrity
{
    private const MAX_PROBLEMS = 1000;

    public function __construct(
        private readonly string $rootDir,
        private readonly string $sumsFile,
    ) {
    }

    /**
     * @return array{available: bool, checked: int, changed: int, missing: int, problems: list<array{name: string, problem: string}>}
     */
    public function check(): array
    {
        $result = ['available' => false, 'checked' => 0, 'changed' => 0, 'missing' => 0, 'problems' => []];
        $handle = is_file($this->sumsFile) ? @fopen($this->sumsFile, 'r') : false;
        if ($handle === false) {
            return $result;
        }
        try {
            while (($line = fgets($handle)) !== false) {
                if (preg_match('/^([0-9a-f]{32})  (.+)$/D', rtrim($line, "\r\n"), $match) !== 1 || str_contains($match[2], '..')) {
                    continue;
                }
                $result['available'] = true;
                ++$result['checked'];
                $path = $this->rootDir . '/' . ltrim($match[2], '/');
                $problem = !is_file($path) ? 'missing' : (@md5_file($path) !== $match[1] ? 'changed' : null);
                if ($problem === null) {
                    continue;
                }
                ++$result[$problem];
                if (\count($result['problems']) < self::MAX_PROBLEMS) {
                    $result['problems'][] = ['name' => $match[2], 'problem' => $problem];
                }
            }
        } finally {
            fclose($handle);
        }

        return $result;
    }
}
