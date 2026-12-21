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

use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Bundle\PluginInstallerBundle\Context\PluginsByTechnicalNameRequest;
use Shopware\Components\Api\Resource\EmotionPreset;
use Shopware\Components\Emotion\Preset\EmotionToPresetDataTransformerInterface;
use Shopware\Components\Emotion\Preset\Exception\PresetAssetImportException;
use Shopware\Components\Emotion\Preset\PresetDataSynchronizerInterface;
use Shopware\Components\Emotion\Preset\PresetLoader;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Emotion\Preset;
use Shopware\Models\Shop\Locale as ShopLocale;

class Shopware_Controllers_Backend_EmotionPreset extends Shopware_Controllers_Backend_ExtJs
{
    private const IMAGE_TYPES = ['gif', 'jpg', 'jpeg', 'png', 'svg', 'webp'];

    /**
     * @return void
     */
    public function listAction()
    {
        $presets = $this->container->get(EmotionPreset::class)->getList($this->getLocale(), false);

        $presets = $this->enrichImagePaths($presets);
        $presets = $this->enrichPlugins($presets);

        $this->View()->assign([
            'success' => true,
            'data' => $presets,
        ]);
    }

    /**
     * @return void
     */
    public function previewAction()
    {
        $id = $this->Request()->getParam('id');

        if (!$id) {
            $this->View()->assign([
                'success' => false,
            ]);

            return;
        }

        $previewData = $this->container->get(ModelManager::class)->getRepository(Preset::class)->createQueryBuilder('preset')
            ->select('preset.presetData, preset.preview')
            ->where('preset.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getSingleResult(Query::HYDRATE_ARRAY);

        $previewData['previewUrl'] = $this->getImagePath($previewData['preview']);

        $this->View()->assign([
            'success' => true,
            'data' => $previewData,
        ]);
    }

    /**
     * @throws Enlight_Controller_Exception
     *
     * @return void
     */
    public function loadPresetAction()
    {
        $id = $this->Request()->getParam('id');

        if (!$id) {
            $this->View()->assign([
                'success' => false,
            ]);

            return;
        }

        $loader = $this->container->get(PresetLoader::class);

        try {
            $presetData = $loader->load($id);
        } catch (NoResultException $e) {
            $this->View()->assign([
                'success' => false,
                'message' => $e->getMessage(),
            ]);

            return;
        }

        $this->View()->assign([
            'success' => true,
            'data' => $presetData,
        ]);
    }

    /**
     * Model event listener function which fired when the user configure an emotion preset over the backend
     * module and clicks the save button.
     *
     * @throws Enlight_Controller_Exception
     *
     * @return void
     */
    public function saveAction()
    {
        $this->denyUnlessMaySave($this->Request()->getParam('id'));

        $resource = $this->container->get(EmotionPreset::class);
        $transformer = $this->container->get(EmotionToPresetDataTransformerInterface::class);
        $data = $this->Request()->getParams();

        if (!$data['emotionId']) {
            $this->View()->assign(['success' => false]);

            return;
        }

        $data = array_merge($data, $transformer->transform($data['emotionId']));

        if ($data['id']) {
            $resource->update($data['id'], $data, $this->getLocale());
        } else {
            $resource->create($data, $this->getLocale());
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * @throws Enlight_Controller_Exception
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = $this->Request()->getParam('id');

        $resource = $this->container->get(EmotionPreset::class);

        $resource->delete($id);

        $this->View()->assign(['success' => true]);
    }

    /**
     * Imports preset assets and synchronizes media path inside the
     * preset data based on unique asset key.
     *
     * @throws Enlight_Controller_Exception
     *
     * @return void
     */
    public function importAssetAction()
    {
        $id = $this->Request()->getParam('id');
        $syncKey = $this->Request()->getParam('syncKey');

        if (!$id || !$syncKey) {
            $this->View()->assign(['success' => false]);

            return;
        }

        $preset = $this->container->get(ModelManager::class)->getRepository(Preset::class)->find($id);

        if (!$preset instanceof Preset || $preset->getAssetsImported()) {
            $this->View()->assign(['success' => false]);

            return;
        }

        $synchronizerService = $this->container->get(PresetDataSynchronizerInterface::class);

        try {
            $synchronizerService->importElementAssets($preset, $syncKey);
        } catch (PresetAssetImportException $e) {
            $this->View()->assign([
                'success' => false,
                'message' => $e->getMessage(),
            ]);

            return;
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * {@inheritdoc}
     */
    protected function initAcl()
    {
        $this->setAclResourceName('emotion');
        $this->addAclPermissions('read', ['list', 'preview']);
        $this->addAclPermissionAnyOf(
            [['emotion', 'create'], ['emotion', 'update']],
            ['loadPreset', 'save', 'importAsset']
        );
        $this->addAclPermissions('delete', ['delete']);
    }

    private function getLocale(): string
    {
        $auth = $this->container->get('auth');
        if (!$auth instanceof Shopware_Components_Auth) {
            return 'de_DE';
        }

        $identity = $auth->getIdentity();
        if (!$identity instanceof stdClass) {
            return 'de_DE';
        }

        $locale = $identity->locale;
        if (!$locale instanceof ShopLocale) {
            return 'de_DE';
        }

        return $locale->getLocale();
    }

    /**
     * @param array<array<string, string>> $presets
     *
     * @return array<array<string, string>>
     */
    private function enrichImagePaths(array $presets): array
    {
        foreach ($presets as &$preset) {
            $preset['thumbnailUrl'] = $this->getImagePath($preset['thumbnail']);
            $preset['previewUrl'] = $this->getImagePath($preset['preview']);
        }

        return $presets;
    }

    private function getImagePath(?string $path): string
    {
        if (empty($path)) {
            return '';
        }

        // check if image is base64 encoded
        if (str_starts_with($path, 'data:image')) {
            return $path;
        }

        // URLs are loaded by the browser
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        $type = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!\in_array($type, self::IMAGE_TYPES, true)) {
            return '';
        }

        if (str_starts_with($path, 'media')) {
            $data = $this->container->get(MediaServiceInterface::class)->read($path);
        } else {
            $data = $this->readPluginImage($path);
        }
        if (!\is_string($data)) {
            return '';
        }

        return 'data:image/' . ($type === 'svg' ? 'svg+xml' : $type) . ';base64,' . base64_encode($data);
    }

    /**
     * Presets of plugins may name an image in the directory of the plugin.
     */
    private function readPluginImage(string $path): ?string
    {
        $path = realpath((string) preg_replace('#^file://#', '', $path));
        $rootDir = $this->container->getParameter('shopware.app.rootDir');
        if ($path === false || !\is_string($rootDir)) {
            return null;
        }

        foreach (['custom', 'engine/Shopware/Plugins'] as $directory) {
            $directory = realpath(rtrim($rootDir, '/') . '/' . $directory);
            if ($directory !== false && str_starts_with($path, $directory . DIRECTORY_SEPARATOR)) {
                return file_get_contents($path) ?: null;
            }
        }

        return null;
    }

    /**
     * @param array[] $presets
     *
     * @return array[]
     */
    private function enrichPlugins(array $presets): array
    {
        $pluginManager = $this->container->get('shopware_plugininstaller.plugin_service_view');
        $shopwareVersion = $this->container->getParameter('shopware.release.version');

        if (!\is_string($shopwareVersion)) {
            throw new RuntimeException('Parameter shopware.release.version has to be an string');
        }

        $names = [];
        foreach ($presets as $preset) {
            $names = array_merge($names, array_column($preset['requiredPlugins'], 'name'));
        }
        if (empty($names)) {
            return $presets;
        }

        try {
            $plugins = $pluginManager->getPlugins(
                new PluginsByTechnicalNameRequest($this->getLocale(), $shopwareVersion, $names)
            );
        } catch (Exception $e) {
            // catch store exception and continue.
            // Plugin store information is only used to display required plugins in plugin manager
            $plugins = [];
        }

        foreach ($presets as &$preset) {
            foreach ($preset['requiredPlugins'] as &$plugin) {
                $plugin['in_store'] = \array_key_exists(strtolower($plugin['name']), $plugins);
            }
        }

        return $presets;
    }
}
