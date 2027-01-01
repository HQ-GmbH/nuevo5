<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-21; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\PluginInstallerBundle\Service;

use Exception;
use Nuevo5\Components\Filesystem\ZipEntries;
use RuntimeException;
use ZipArchive;

class LegacyPluginExtractor
{
    /**
     * Extracts the provided zip file to the provided destination
     *
     * @param ZipArchive $archive
     * @param string     $destination
     *
     * @throws Exception
     */
    public function extract($archive, $destination)
    {
        if (!is_writable($destination)) {
            throw new Exception(sprintf('Destination directory "%s" is not writable', $destination));
        }

        // nuevo5: same checks and limits as for every other upload; the old files stay until the new ones are complete
        $directory = ZipEntries::directory($archive->filename, 2);
        if (!\in_array(explode('/', $directory)[0], ['Frontend', 'Backend', 'Core'], true)) {
            throw new RuntimeException('Uploaded zip archive contains no plugin namespace directory');
        }
        // Plugins of the former system can have files of the operator in their directory; an update always left them there
        ZipEntries::install($archive->filename, $directory, $destination, true);

        $this->clearOpcodeCache();
    }

    /**
     * Clear opcode caches to make sure that the
     * updated plugin files are used in the following requests.
     */
    private function clearOpcodeCache()
    {
        if (\function_exists('opcache_reset')) {
            opcache_reset();
        }

        if (\function_exists('apcu_clear_cache')) {
            apcu_clear_cache();
        }
    }
}
