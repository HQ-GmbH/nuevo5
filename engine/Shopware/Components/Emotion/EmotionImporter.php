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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Emotion;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Exception;
use Nuevo5\AdminApi\Emotion\EmotionImportPackage;
use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use Shopware\Components\Api\Resource\EmotionPreset;
use Shopware\Components\Emotion\Exception\EmotionImportException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\ParameterBag;
use ZipArchive;

class EmotionImporter implements EmotionImporterInterface
{
    /**
     * @var EmotionPreset
     */
    private $presetResource;

    /**
     * @var Filesystem
     */
    private $filesystem;

    /**
     * @var Connection
     */
    private $connection;

    public function __construct(EmotionPreset $presetResource, Filesystem $filesystem, Connection $connection)
    {
        $this->presetResource = $presetResource;
        $this->filesystem = $filesystem;
        $this->connection = $connection;
    }

    /**
     * {@inheritdoc}
     */
    public function import($filePath)
    {
        $extractPath = $this->getExtractPath($filePath);
        $emotionData = $this->extractEmotionArchive($filePath, $extractPath);

        if (!$emotionData['presetData']) {
            throw new EmotionImportException('No emotion data available');
        }

        if ($emotionData['requiredPlugins']) {
            $this->checkRequiredPlugins($emotionData['requiredPlugins']);
        }

        $presetData = json_decode($emotionData['presetData'], true);
        $syncData = new ParameterBag($presetData['syncData']);

        $this->setFilePaths($syncData, $extractPath);

        $presetData['syncData'] = $syncData->all();

        $presetData = json_encode($presetData);

        $preset = $this->presetResource->create([
            'name' => pathinfo($filePath, PATHINFO_FILENAME),
            'presetData' => $presetData,
            'hidden' => true,
            'assetsImported' => false,
            'emotionTranslations' => $emotionData['emotionTranslations'],
        ]);

        return $preset;
    }

    /**
     * {@inheritdoc}
     */
    public function cleanupImport($filePath, $presetId = null)
    {
        // The archive itself is already removed after extracting, but not if the import failed before.
        $this->filesystem->remove([$filePath, $this->getExtractPath($filePath)]);

        if ($presetId) {
            $this->presetResource->delete($presetId);
        }
    }

    /**
     * @param string $filePath
     * @param string $extractPath
     *
     * @throws Exception
     *
     * @return array
     */
    private function extractEmotionArchive($filePath, $extractPath)
    {
        $zip = new ZipArchive();

        if ($zip->open($filePath) !== true) {
            throw new EmotionImportException(sprintf('Could not open zip file "%s"!', $filePath));
        }

        if ($zip->locateName('emotion.json') === false) {
            throw new EmotionImportException(sprintf('Missing emotion.json in %s!', $filePath));
        }

        $zip->close();

        // Remains of an earlier import of the same file, they belong to this directory only
        if (is_dir($extractPath) && !is_link($extractPath) && is_file($extractPath . '/emotion.json')) {
            $this->filesystem->remove($extractPath);
        }

        try {
            EmotionImportPackage::extractor()->extract($filePath, $extractPath);
        } catch (ExtractionException $e) {
            throw new EmotionImportException(sprintf('Could not extract zip file %s: %s', basename($filePath), $e->getMessage()), 0, $e);
        }

        $this->filesystem->remove($filePath);

        return json_decode(file_get_contents($extractPath . '/emotion.json'), true);
    }

    /**
     * @throws EmotionImportException
     */
    private function checkRequiredPlugins(array $requiredPlugins)
    {
        $technicalNames = array_column($requiredPlugins, 'name');
        $missingPlugins = [];

        $plugins = $this->connection->createQueryBuilder()
            ->select(
                'plugin.name as array_key',
                '(plugin.id > 0) as plugin_exists',
                'plugin.name as plugin_name',
                'plugin.label as plugin_label',
                'plugin.active',
                'plugin.installation_date IS NOT NULL as installed',
                'plugin.version as currentVersion',
            )
            ->from('s_core_plugins', 'plugin')
            ->where('plugin.name IN (:names)')
            ->setParameter('names', $technicalNames, ArrayParameterType::STRING)
            ->executeQuery()->fetchAllAssociativeIndexed();

        foreach ($requiredPlugins as $requiredPlugin) {
            $plugin = $plugins[$requiredPlugin['name']];

            if (!$plugin
                || !$plugin['plugin_exists']
                || !$plugin['active']
                || !$plugin['installed']
                || version_compare($plugin['currentVersion'], $requiredPlugin['version'], '<')
            ) {
                $missingPlugins[] = sprintf('%s (%s)', $requiredPlugin['name'], $requiredPlugin['version']);
            }
        }

        if ($missingPlugins) {
            throw new EmotionImportException(sprintf('The following plugins are required to use this shopping world: <br>%s', implode('<br>', $missingPlugins)));
        }
    }

    /**
     * Assets are files of the archive, named by their relative path. Others (e.g. a file that was missing at the
     * export) are left out, the element keeps its value.
     *
     * @param string $extractPath
     */
    private function setFilePaths(ParameterBag $syncData, $extractPath)
    {
        $assets = (array) $syncData->get('assets', []);

        foreach ($assets as $key => $path) {
            if (!\is_string($path) || SafeZipExtractor::safeName($path) === null) {
                unset($assets[$key]);
                continue;
            }
            $assets[$key] = 'file://' . $extractPath . '/' . $path;
        }

        $syncData->set('assets', $assets);
    }

    /**
     * @param string $filePath
     */
    private function getExtractPath($filePath): string
    {
        return \dirname($filePath) . '/' . pathinfo($filePath, PATHINFO_FILENAME);
    }
}
