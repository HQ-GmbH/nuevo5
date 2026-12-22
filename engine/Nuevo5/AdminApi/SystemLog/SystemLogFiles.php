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

namespace Nuevo5\AdminApi\SystemLog;

use DirectoryIterator;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * The log files that may be read: the daily files in the log directory whose names the loggers create, e.g.
 * "core_production-2026-12-22.log". A name from a request is only compared with this list, it never becomes a path.
 *
 * The names of the API have no extension: web servers block addresses that end with ".log" (nginx.conf.dist).
 *
 * @phpstan-type LogFile array{name: string, channel: string, environment: string, date: string, size: int, modifiedAt: string}
 */
final class SystemLogFiles
{
    private const EXTENSION = '.log';

    private const NAME = '/^(?<channel>[A-Za-z0-9_.-]+)_(?<environment>[^_-]+)-(?<date>\d{4}-\d{2}-\d{2})\.log$/D';

    public function __construct(private readonly string $directory)
    {
    }

    /**
     * Newest day first, then by name.
     *
     * @return list<LogFile>
     */
    public function all(): array
    {
        if (!is_dir($this->directory) || !is_readable($this->directory)) {
            return [];
        }
        $files = [];
        foreach (new DirectoryIterator($this->directory) as $file) {
            if ($file->isLink() || !$file->isFile() || !$file->isReadable() || preg_match(self::NAME, $file->getFilename(), $match) !== 1) {
                continue;
            }
            $files[] = [
                'name' => $file->getBasename(self::EXTENSION),
                'channel' => $match['channel'],
                'environment' => $match['environment'],
                'date' => $match['date'],
                'size' => (int) $file->getSize(),
                'modifiedAt' => date(DATE_ATOM, (int) $file->getMTime()),
            ];
        }
        usort($files, static fn (array $a, array $b): int => [$b['date'], $a['name']] <=> [$a['date'], $b['name']]);

        return $files;
    }

    /**
     * @return LogFile
     */
    public function get(string $name): array
    {
        foreach ($this->all() as $file) {
            if ($file['name'] === $name) {
                return $file;
            }
        }

        throw ProblemException::notFound('Unknown log file.');
    }

    /**
     * @param LogFile $file from all() or get()
     */
    public function path(array $file): string
    {
        return $this->directory . '/' . $file['name'] . self::EXTENSION;
    }
}
