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

namespace Nuevo5\AdminApi\Emotion;

use JsonException;
use Nuevo5\AdminApi\Form\UploadContentType;
use Nuevo5\AdminApi\Http\ArchiveProblem;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\SvgCheck;
use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use Shopware\Bundle\MediaBundle\MediaExtensionMappingServiceInterface;
use Shopware\Models\Media\Media;

/**
 * File of an exported shopping world: a ZIP file with "emotion.json" and the pictures and videos in "images/", as this
 * backend, the Ext JS module and Shopware 5 write it. Nothing outside of the file is ever read.
 *
 * @phpstan-type Translation array{key: string, locale: string, shop: string, emotion: array<string, string>, elements: array<int, array<string, mixed>>, cleaned?: bool}
 * @phpstan-type Package array{requiredPlugins: list<mixed>, presetData: array<string, mixed>, translations: list<Translation>}
 */
final class EmotionImportPackage
{
    public const MAX_ZIP_BYTES = 104857600;

    /**
     * Directory of the extracted files below that of the import
     */
    public const FILES = 'files';

    private const MAX_ENTRIES = 1000;
    private const MAX_FILE_BYTES = 104857600;
    private const MAX_TOTAL_BYTES = 314572800;
    private const MAX_JSON_BYTES = 8388608;
    private const MAX_DEPTH = 64;
    private const MAX_TRANSLATIONS = 20000;
    private const MAX_NAMED = 20;

    /**
     * Types of videos fileinfo knows by other names
     */
    private const VIDEO_TYPES = ['application/ogg', 'application/mp4', 'application/octet-stream'];

    public function __construct(private readonly MediaExtensionMappingServiceInterface $extensions)
    {
    }

    /**
     * Extracts and checks the file. The media are named by their path in "syncData.assets" (elements with a component
     * handler) and "syncData.nuevo5Media" (others, by the value of the field).
     *
     * @param string $directory own directory of the import
     *
     * @return Package
     */
    public function open(string $zipFile, string $directory): array
    {
        $files = $directory . '/' . self::FILES;
        try {
            self::extractor()->extract($zipFile, $files);
        } catch (ExtractionException $exception) {
            throw ArchiveProblem::from($exception);
        }
        $file = $files . '/emotion.json';
        if (!is_file($file) || filesize($file) > self::MAX_JSON_BYTES) {
            throw self::unreadable();
        }
        $content = self::decode((string) file_get_contents($file));
        $data = self::decode($content['presetData'] ?? null);
        if (!\is_array($data['elements'] ?? null) || !array_is_list($data['elements'])) {
            throw self::unreadable();
        }
        foreach ($data['elements'] as $index => $element) {
            if (!\is_array($element)) {
                throw self::unreadable();
            }
            // Own keys: those of the file may be missing or twice
            $data['elements'][$index]['syncKey'] = 'nuevo5-' . $index;
            // The services that adopt the media expect texts, also for lists
            foreach (\is_array($element['data'] ?? null) ? $element['data'] : [] as $number => $row) {
                if (\is_array($row) && \is_array($row['value'] ?? null)) {
                    $data['elements'][$index]['data'][$number]['value'] = json_encode($row['value'], \JSON_THROW_ON_ERROR);
                }
            }
        }
        $syncData = \is_array($data['syncData'] ?? null) ? $data['syncData'] : [];
        $data['syncData'] = ['assets' => $this->files($syncData['assets'] ?? null, $files)];
        $media = $this->files($syncData['nuevo5Media'] ?? null, $files);
        if ($media !== []) {
            $data['syncData']['nuevo5Media'] = $media;
        }
        $this->assertContent(array_values(array_unique([...array_values($data['syncData']['assets']), ...array_values($media)])), $files);
        $plugins = $content['requiredPlugins'] ?? [];

        return [
            'requiredPlugins' => \is_array($plugins) ? array_values($plugins) : [],
            'presetData' => $data,
            'translations' => self::translations($content['emotionTranslations'] ?? null, \count($data['elements'])),
        ];
    }

    /**
     * Rules and limits for the files of an exported shopping world, also for the classic module
     */
    public static function extractor(): SafeZipExtractor
    {
        return new SafeZipExtractor(self::MAX_ENTRIES, self::MAX_FILE_BYTES, self::MAX_TOTAL_BYTES);
    }

    public static function unreadable(): ProblemException
    {
        return ProblemException::invalidFields([['field' => 'file', 'code' => 'format']]);
    }

    /**
     * A part of the file is either JSON or text with JSON.
     *
     * @return array<array-key, mixed>
     */
    private static function decode(mixed $value): array
    {
        if (\is_string($value)) {
            try {
                $value = json_decode($value, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw self::unreadable();
            }
        }

        return \is_array($value) ? $value : throw self::unreadable();
    }

    /**
     * Files of the package by key; everything else, e.g. an address, is left out and never loaded.
     *
     * @return array<string, string>
     */
    private function files(mixed $assets, string $directory): array
    {
        $files = [];
        foreach (\is_array($assets) ? $assets : [] as $key => $path) {
            if (\is_string($path) && preg_match('~^images/[^/]+$~D', $path) === 1 && SafeZipExtractor::safeName($path) === $path
                && is_file($directory . '/' . $path) && !is_link($directory . '/' . $path)
            ) {
                $files[(string) $key] = $path;
            }
        }

        return $files;
    }

    /**
     * @param list<string> $paths
     */
    private function assertContent(array $paths, string $directory): void
    {
        $invalid = array_values(array_filter($paths, fn (string $path): bool => !$this->isMedia($directory . '/' . $path)));
        if ($invalid !== []) {
            throw new ProblemException(422, 'Unprocessable Content', 'The file contains something else than pictures and videos.', extensions: [
                'errors' => [['field' => 'file', 'code' => 'asset_invalid']],
                'assets' => array_map(basename(...), \array_slice($invalid, 0, self::MAX_NAMED)),
            ]);
        }
    }

    private function isMedia(string $file): bool
    {
        $extension = strtolower(pathinfo($file, \PATHINFO_EXTENSION));
        if (!$this->extensions->isAllowed($extension)) {
            return false;
        }
        if ($extension === 'svg') {
            return SvgCheck::isSafe((string) file_get_contents($file));
        }
        $type = $this->extensions->getType($extension);
        if ($type !== Media::TYPE_VIDEO) {
            return $type === Media::TYPE_IMAGE && UploadContentType::check($file, $extension, true) === null;
        }
        $content = UploadContentType::detect($file);

        return $content === null || str_starts_with($content, 'video/') || str_starts_with($content, 'audio/') || \in_array($content, self::VIDEO_TYPES, true);
    }

    /**
     * Translations by language and shop of the original.
     *
     * @return list<Translation>
     */
    private static function translations(mixed $list, int $elementCount): array
    {
        $list = $list === null || $list === '' ? [] : self::decode($list);
        if (\count($list) > self::MAX_TRANSLATIONS) {
            throw self::unreadable();
        }
        $translations = [];
        foreach ($list as $row) {
            $type = \is_array($row) ? $row['objecttype'] ?? null : null;
            $locale = \is_array($row) ? $row['locale'] ?? null : null;
            $shop = \is_array($row) ? $row['shop'] ?? null : null;
            $data = \is_array($row) && \is_string($row['objectdata'] ?? null) ? @unserialize($row['objectdata'], ['allowed_classes' => false]) : null;
            if (!\is_array($row) || !\is_string($locale) || !\is_string($shop) || !\is_array($data) || preg_match('/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]{2,8})*$/D', $locale) !== 1) {
                continue;
            }
            $group = $locale . "\n" . $shop;
            $translations[$group] ??= ['key' => 't' . \count($translations), 'locale' => $locale, 'shop' => mb_substr($shop, 0, 255), 'emotion' => [], 'elements' => [], 'cleaned' => false];
            if ($type === 'emotion') {
                $translations[$group]['emotion'] = self::texts($data, $translations[$group]['cleaned']);
            } elseif ($type === 'emotionElement' && preg_match('/^elementIndex-([0-9]{1,4})$/D', (string) ($row['objectkey'] ?? ''), $match) === 1 && (int) $match[1] < $elementCount) {
                $translations[$group]['elements'][(int) $match[1]] = self::texts($data, $translations[$group]['cleaned']);
            }
        }

        return array_values(array_filter($translations, static fn (array $translation): bool => $translation['emotion'] !== [] || $translation['elements'] !== []));
    }

    /**
     * @param array<array-key, mixed> $data
     * @param bool                    $cleaned becomes true if characters were left out
     *
     * @return array<string, string>
     */
    private static function texts(array $data, bool &$cleaned): array
    {
        $texts = [];
        foreach ($data as $name => $value) {
            // Lists are not translated; an unserialized object would be one of an unknown class
            if (\is_scalar($value) && !\is_bool($value)) {
                $texts[(string) $name] = EmotionPresetData::storable((string) $value);
                $cleaned = $cleaned || $texts[(string) $name] !== (string) $value;
            }
        }

        return $texts;
    }
}
