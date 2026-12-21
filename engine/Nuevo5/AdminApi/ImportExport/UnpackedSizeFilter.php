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

namespace Nuevo5\AdminApi\ImportExport;

use php_user_filter;

/**
 * Stream filter that stops reading after a number of bytes: the unpacked content of a part of an XLSX file may not
 * be larger than its size in the directory of the package, which was checked before reading
 * ({@see TableReader::checkUnpackedSize()}). Used as "php://filter/read=nuevo5.unpacked_size.<bytes>/resource=…".
 */
final class UnpackedSizeFilter extends php_user_filter
{
    public const NAME = 'nuevo5.unpacked_size';

    /**
     * Set when a stream read through the filter went beyond its limit (reset by {@see self::uri()}).
     */
    public static bool $exceeded = false;

    private int $limit = 0;

    private int $read = 0;

    /**
     * Address of $resource read through the filter with a limit of $bytes.
     */
    public static function uri(string $resource, int $bytes): string
    {
        if (!\in_array(self::NAME . '.*', stream_get_filters(), true)) {
            stream_filter_register(self::NAME . '.*', self::class);
        }
        self::$exceeded = false;

        return 'php://filter/read=' . self::NAME . '.' . max(0, $bytes) . '/resource=' . $resource;
    }

    public function onCreate(): bool
    {
        $limit = substr($this->filtername, \strlen(self::NAME) + 1);
        if (!ctype_digit($limit)) {
            return false;
        }
        $this->limit = (int) $limit;
        $this->read = 0;

        return true;
    }

    /**
     * @param resource $in
     * @param resource $out
     * @param int      $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $this->read += (int) $bucket->datalen;
            if ($this->read > $this->limit) {
                self::$exceeded = true;

                return \PSFS_ERR_FATAL;
            }
            $consumed += (int) $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }

        return \PSFS_PASS_ON;
    }
}
