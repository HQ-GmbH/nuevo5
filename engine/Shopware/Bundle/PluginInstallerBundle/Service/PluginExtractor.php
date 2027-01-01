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
use Nuevo5\Components\Filesystem\DirectorySwap;
use Nuevo5\Components\Filesystem\ZipEntries;
use Shopware\Components\Plugin\RequirementValidator;
use Shopware\Components\ShopwareReleaseStruct;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

class PluginExtractor
{
    private string $pluginDir;

    private Filesystem $filesystem;

    /**
     * @var string[]
     */
    private array $pluginDirectories;

    private ShopwareReleaseStruct $release;

    private RequirementValidator $requirementsValidator;

    /**
     * @param string[] $pluginDirectories
     */
    public function __construct(
        string $pluginDir,
        Filesystem $filesystem,
        array $pluginDirectories,
        ShopwareReleaseStruct $release,
        RequirementValidator $requirementValidator
    ) {
        $this->pluginDir = $pluginDir;
        $this->filesystem = $filesystem;
        $this->pluginDirectories = $pluginDirectories;
        $this->release = $release;
        $this->requirementsValidator = $requirementValidator;
    }

    /**
     * Extracts the provided zip file to the provided destination
     *
     * @param ZipArchive $archive
     *
     * @throws Exception
     *
     * @return void
     */
    public function extract($archive)
    {
        $destination = $this->pluginDir;

        if (!is_writable($destination)) {
            throw new Exception(sprintf('Destination directory "%s" is not writable', $destination));
        }

        // nuevo5: same checks and limits as for every other upload; the old files stay until the new ones are complete
        $zipFile = $archive->filename;
        $prefix = ZipEntries::directory($zipFile, 1);
        $this->validatePluginRequirements($prefix, $archive);

        $oldFile = $this->findOldFile($prefix);
        ZipEntries::install($zipFile, $prefix, $destination);

        // The plugin was in one of the directories of the former plugin system
        if ($oldFile !== false && realpath($oldFile) !== realpath($destination . '/' . $prefix)) {
            is_link($oldFile) ? $this->filesystem->remove($oldFile) : (new DirectorySwap(\dirname($oldFile, 2)))->remove($oldFile);
        }
        $this->filesystem->remove($zipFile);

        $this->clearOpcodeCache();
    }

    /**
     * Clear opcode caches to make sure that the
     * updated plugin files are used in the following requests.
     */
    private function clearOpcodeCache(): void
    {
        if (\function_exists('opcache_reset')) {
            opcache_reset();
        }

        if (\function_exists('apcu_clear_cache')) {
            apcu_clear_cache();
        }
    }

    /**
     * @return false|string
     */
    private function findOldFile(string $pluginName)
    {
        $dir = $this->pluginDir . '/' . $pluginName;
        if ($this->filesystem->exists($dir)) {
            return $dir;
        }

        foreach ($this->pluginDirectories as $directory) {
            $namespaces = ['Core', 'Frontend', 'Backend'];
            foreach ($namespaces as $namespace) {
                $dir = $directory . $namespace . '/' . $pluginName;

                if ($this->filesystem->exists($dir)) {
                    return $dir;
                }
            }
        }

        return false;
    }

    private function validatePluginRequirements(string $prefix, ZipArchive $archive): void
    {
        $xml = $archive->getFromName($prefix . '/plugin.xml');
        if (!$xml) {
            return;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), uniqid()) . '.xml';
        file_put_contents($tmpFile, $xml);
        try {
            $this->requirementsValidator->validate($tmpFile, $this->release->getVersion());
        } finally {
            unlink($tmpFile);
        }
    }
}
