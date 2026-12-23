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

namespace Nuevo5\Components\Template;

use Nuevo5\Components\Cache\CacheDirectory;
use Smarty;
use Smarty_Internal_Runtime_WriteFile;
use SmartyException;

/**
 * Writes compiled templates with the permissions configured for the template manager
 * (backend options "cache_file_perm" and "hashed_directory_perm"). Smarty 4 no longer offers
 * the properties $_file_perms and $_dir_perms that Smarty 3.1 used for this.
 */
class WriteFile extends Smarty_Internal_Runtime_WriteFile
{
    private int $filePermissions;

    private int $directoryPermissions;

    public function __construct(int $filePermissions, int $directoryPermissions)
    {
        $this->filePermissions = $filePermissions;
        $this->directoryPermissions = $directoryPermissions;
    }

    /**
     * @param string $_filepath
     * @param string $_contents
     *
     * @throws SmartyException
     *
     * @return bool
     */
    public function writeFile($_filepath, $_contents, Smarty $smarty)
    {
        $directory = \dirname($_filepath);
        for ($attempt = 1;; ++$attempt) {
            if ($directory !== '.') {
                $umask = umask(0);
                $exists = CacheDirectory::ensure($directory, $this->directoryPermissions);
                umask($umask);
                if (!$exists) {
                    throw new SmartyException("unable to create directory {$directory}");
                }
            }

            try {
                $result = parent::writeFile($_filepath, $_contents, $smarty);
                @chmod($_filepath, $this->filePermissions);

                return $result;
            } catch (SmartyException $exception) {
                // The cache can be cleared while the file is written
                if ($attempt === 3) {
                    throw $exception;
                }
            }
        }
    }
}
