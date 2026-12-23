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

use Doctrine\DBAL\Connection;
use Exception;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Api\Resource\EmotionPreset;
use Shopware\Components\Emotion\Preset\EmotionToPresetDataTransformerInterface;
use Shopware\Components\Emotion\Preset\PresetDataSynchronizerInterface;
use Shopware\Components\Slug\SlugInterface;
use Symfony\Component\HttpFoundation\ParameterBag;
use Throwable;
use ZipArchive;

class EmotionExporter implements EmotionExporterInterface
{
    /**
     * @var EmotionToPresetDataTransformerInterface
     */
    private $transformer;

    /**
     * @var PresetDataSynchronizerInterface
     */
    private $synchronizer;

    /**
     * @var EmotionPreset
     */
    private $presetResource;

    /**
     * @var MediaServiceInterface
     */
    private $mediaService;

    /**
     * @var string
     */
    private $rootDirectory;

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var SlugInterface
     */
    private $slug;

    /**
     * @param string $rootDirectory
     */
    public function __construct(
        EmotionToPresetDataTransformerInterface $transformer,
        PresetDataSynchronizerInterface $synchronizer,
        EmotionPreset $emotionPresetResource,
        MediaServiceInterface $mediaService,
        $rootDirectory,
        Connection $connection,
        SlugInterface $slug
    ) {
        $this->transformer = $transformer;
        $this->synchronizer = $synchronizer;
        $this->presetResource = $emotionPresetResource;
        $this->mediaService = $mediaService;
        $this->rootDirectory = $rootDirectory;
        $this->connection = $connection;
        $this->slug = $slug;
    }

    /**
     * @param int $emotionId
     *
     * @throws Exception
     *
     * @return string
     */
    public function export($emotionId)
    {
        $name = $this->connection->fetchOne('SELECT name FROM s_emotion WHERE id = :id', ['id' => $emotionId]);
        $name = strtolower($this->slug->slugify((string) $name));
        $filename = $this->rootDirectory . '/files/downloads/' . $name . time() . '-' . bin2hex(random_bytes(8)) . '.zip';
        $presetId = null;
        $files = [];

        try {
            $emotionData = $this->transformer->transform($emotionId, true);

            $preset = $this->createHiddenPreset($emotionData);
            $presetId = (int) $preset->getId();
            $preset = $this->synchronizer->prepareAssetExport($preset);

            $presetData = json_decode($preset->getPresetData(), true);
            $syncData = new ParameterBag($presetData['syncData']);

            $zip = new ZipArchive();
            if ($zip->open($filename, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new Exception(sprintf('Could not create zip file "%s"!', $filename));
            }
            $zip->addEmptyDir('images');
            $names = [];
            $syncData->set('assets', $this->addFiles($zip, $syncData->get('assets', []), $names, $files));
            $media = $this->addFiles($zip, $this->otherMedia($presetData['elements']), $names, $files);
            if ($media !== []) {
                // Pictures no component handler knows; their values keep the path, so that other shops can read the file
                $syncData->set('nuevo5Media', $media);
            }
            $presetData['syncData'] = $syncData->all();

            $exportData = [
                'requiredPlugins' => json_decode($preset->getRequiredPlugins(), true),
                // Not from the preset: its column is shorter than many translations
                'emotionTranslations' => $emotionData['emotionTranslations'],
                'presetData' => json_encode($presetData, JSON_THROW_ON_ERROR),
            ];

            $zip->addFromString('emotion.json', json_encode($exportData, JSON_THROW_ON_ERROR));

            if (!$zip->close()) {
                throw new Exception(sprintf('Could not close zip file "%s"!', $filename));
            }

            return $filename;
        } catch (Throwable $exception) {
            if (is_file($filename)) {
                unlink($filename);
            }
            throw $exception;
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
            if ($presetId !== null) {
                $this->deletePreset($presetId);
            }
        }
    }

    /**
     * Adds the files that exist. Pictures of different directories can have the same name, then the key comes first.
     *
     * @param array<array-key, string> $assets paths or addresses of media by key
     * @param array<string, true>      $names  names in the archive so far
     * @param list<string>             $files  temporary files, to be deleted after the archive is closed
     *
     * @return array<array-key, string> paths in the archive
     */
    private function addFiles(ZipArchive $zip, array $assets, array &$names, array &$files): array
    {
        $added = [];
        foreach ($assets as $key => $path) {
            $source = $this->mediaService->has($path) ? $this->mediaService->readStream($path) : false;
            if (!\is_resource($source)) {
                continue;
            }
            $file = tempnam(sys_get_temp_dir(), 'emotion-export-');
            if ($file === false) {
                throw new Exception('Could not create a temporary file!');
            }
            // Into a file: videos would not fit into the memory
            $files[] = $file;
            file_put_contents($file, $source);
            fclose($source);

            $name = basename($path);
            if (isset($names[strtolower($name)])) {
                $name = (preg_match('/^[0-9a-f]{32}$/D', (string) $key) === 1 ? $key : md5((string) $key)) . '-' . $name;
            }
            $names[strtolower($name)] = true;
            $zip->addFile($file, 'images/' . $name);
            $added[$key] = 'images/' . $name;
        }

        return $added;
    }

    /**
     * Media in fields of elements without a component handler, e.g. the preview picture of a YouTube video.
     *
     * @param array<array<string, mixed>> $elements
     *
     * @return array<string, string>
     */
    private function otherMedia(array $elements): array
    {
        $fields = [];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT component.x_type, field.name FROM s_library_component_field field
             INNER JOIN s_library_component component ON component.id = field.componentID
             WHERE field.x_type IN ('mediaselectionfield', 'mediatextfield', 'mediafield')"
        ) as $row) {
            $fields[$row['x_type']][$row['name']] = true;
        }
        $media = [];
        foreach ($elements as $element) {
            foreach ($element['data'] ?? [] as $data) {
                $value = $data['value'] ?? null;
                if (\is_string($value) && isset($fields[$element['componentId']][$data['key'] ?? ''])
                    && $this->connection->fetchOne('SELECT 1 FROM s_media WHERE path = ?', [$value]) !== false
                ) {
                    $media[$value] = $value;
                }
            }
        }

        return $media;
    }

    private function deletePreset(int $presetId): void
    {
        try {
            $this->presetResource->delete($presetId);
        } catch (Throwable $exception) {
            // After an error of the database the models cannot be used any more
            $this->connection->executeStatement('DELETE FROM s_emotion_presets WHERE id = ?', [$presetId]);
        }
    }

    /**
     * @return \Shopware\Models\Emotion\Preset
     */
    private function createHiddenPreset(array $emotionData)
    {
        return $this->presetResource->create([
            'name' => 'export-' . bin2hex(random_bytes(12)),
            'hidden' => true,
            'presetData' => $emotionData['presetData'],
            'requiredPlugins' => $emotionData['requiredPlugins'],
            'emotionTranslations' => '[]',
        ]);
    }
}
