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

namespace Nuevo5\AdminApi\Form;

/**
 * Images of an article (step C3c5, docs/BACKEND-ARCHITEKTUR.md), as the tab "Bilder" of the Ext JS article module.
 * A client sends all images of the article in the order of the shop: existing images with "id", new ones with the
 * "mediaId" of a medium of the media manager; "main" marks the preview image, "description" is the text the shop
 * uses as alternative text of the image. Images not sent are removed from the article; the media stay in the media
 * manager. "mappings" (optional) replaces the assignment of an image to variants: a list of rules, each a list of
 * configurator option ids that a variant must all have (as the rules of the Ext JS module).
 *
 * This class checks the form of a request; the controller checks ids, media and options against the database.
 *
 * Error codes (field "images", "images.<index>" or "images.<index>.<name>"): "type", "unknown", "required" (neither
 * "id" nor "mediaId"), "min", "length", "duplicate", "main" (more than one preview image).
 *
 * Missing alternative texts are hints, not errors (decided 19.12.2026, R5): warnings() lists them.
 */
final class ArticleImageInput
{
    /**
     * Images per article; the Ext JS module had no limit.
     */
    public const MAX_IMAGES = 200;

    /**
     * s_articles_img.description
     */
    public const MAX_DESCRIPTION = 255;

    public const MAX_RULES = 50;

    public const MAX_OPTIONS_PER_RULE = 20;

    /**
     * Size of the preview the media manager creates for every image (Media::$defaultThumbnails).
     */
    public const PREVIEW_SIZE = '140x140';

    private const FIELDS = ['id', 'mediaId', 'main', 'description', 'mappings'];

    /**
     * @return array{images: list<array{id: int|null, mediaId: int|null, main: bool, description: string, mappings: list<list<int>>|null}>, errors: list<array{field: string, code: string}>}
     */
    public static function check(mixed $input): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            return ['images' => [], 'errors' => [['field' => 'images', 'code' => 'type']]];
        }
        if (\count($input) > self::MAX_IMAGES) {
            return ['images' => [], 'errors' => [['field' => 'images', 'code' => 'length']]];
        }

        $images = [];
        $errors = [];
        $ids = [];
        $mediaIds = [];
        $mains = 0;
        foreach ($input as $index => $row) {
            $field = 'images.' . $index;
            if (!\is_array($row) || ($row !== [] && array_is_list($row))) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            foreach (array_keys($row) as $name) {
                if (!\in_array($name, self::FIELDS, true)) {
                    $errors[] = ['field' => $field . '.' . $name, 'code' => 'unknown'];
                }
            }

            $id = $row['id'] ?? null;
            $mediaId = $row['mediaId'] ?? null;
            if ($id !== null) {
                if (!\is_int($id) || $id < 1) {
                    $errors[] = ['field' => $field . '.id', 'code' => \is_int($id) ? 'min' : 'type'];
                    $id = null;
                } elseif (\in_array($id, $ids, true)) {
                    $errors[] = ['field' => $field . '.id', 'code' => 'duplicate'];
                } else {
                    $ids[] = $id;
                }
                // An existing image keeps its medium
                $mediaId = null;
            } elseif ($mediaId !== null) {
                if (!\is_int($mediaId) || $mediaId < 1) {
                    $errors[] = ['field' => $field . '.mediaId', 'code' => \is_int($mediaId) ? 'min' : 'type'];
                    $mediaId = null;
                } elseif (\in_array($mediaId, $mediaIds, true)) {
                    $errors[] = ['field' => $field . '.mediaId', 'code' => 'duplicate'];
                } else {
                    $mediaIds[] = $mediaId;
                }
            } else {
                $errors[] = ['field' => $field . '.id', 'code' => 'required'];
            }

            $main = $row['main'] ?? false;
            if (!\is_bool($main)) {
                $errors[] = ['field' => $field . '.main', 'code' => 'type'];
                $main = false;
            }
            if ($main) {
                ++$mains;
            }

            $description = $row['description'] ?? '';
            if (!\is_string($description)) {
                $errors[] = ['field' => $field . '.description', 'code' => 'type'];
                $description = '';
            } elseif (mb_strlen($description) > self::MAX_DESCRIPTION) {
                $errors[] = ['field' => $field . '.description', 'code' => 'length'];
            }

            $mappings = null;
            if (\array_key_exists('mappings', $row)) {
                $result = self::mappings($row['mappings'], $field . '.mappings');
                $mappings = $result['rules'];
                array_push($errors, ...$result['errors']);
            }

            $images[] = [
                'id' => \is_int($id) ? $id : null,
                'mediaId' => \is_int($mediaId) ? $mediaId : null,
                'main' => $main,
                // Line breaks and tabs make no sense in an alternative text
                'description' => trim((string) preg_replace('/[\r\n\t]+/', ' ', $description)),
                'mappings' => $mappings,
            ];
        }
        if ($mains > 1) {
            $errors[] = ['field' => 'images', 'code' => 'main'];
        }

        return ['images' => $images, 'errors' => $errors];
    }

    /**
     * Preview image first: the one marked "main", otherwise the first image, as the article resource and the shop do.
     *
     * @param list<array<string, mixed>> $images images with the key "main" (bool), e.g. from check()
     */
    public static function mainIndex(array $images): ?int
    {
        foreach ($images as $index => $image) {
            if (($image['main'] ?? false) === true) {
                return $index;
            }
        }

        return $images === [] ? null : 0;
    }

    /**
     * Hints for the accessibility of the shop (R5): images without alternative text. The shop falls back to the
     * article name, which does not describe the image.
     *
     * @param list<array{id: int, description: string}> $images
     *
     * @return list<array{imageId: int, code: string}>
     */
    public static function warnings(array $images): array
    {
        $warnings = [];
        foreach ($images as $image) {
            if (trim($image['description']) === '') {
                $warnings[] = ['imageId' => $image['id'], 'code' => 'missing_alt'];
            }
        }

        return $warnings;
    }

    /**
     * Path of the preview (thumbnail of 140 × 140 pixels) of an image medium, relative to the media storage, as
     * Media::getThumbnailFilePaths() builds it; null for other media types.
     */
    public static function previewPath(string $type, string $name, string $extension): ?string
    {
        if ($type !== 'IMAGE' || $name === '' || $extension === '') {
            return null;
        }

        return 'media/image/thumbnail/' . $name . '_' . self::PREVIEW_SIZE . '.' . $extension;
    }

    /**
     * @return array{rules: list<list<int>>, errors: list<array{field: string, code: string}>}
     */
    private static function mappings(mixed $input, string $field): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            return ['rules' => [], 'errors' => [['field' => $field, 'code' => 'type']]];
        }
        if (\count($input) > self::MAX_RULES) {
            return ['rules' => [], 'errors' => [['field' => $field, 'code' => 'length']]];
        }
        $rules = [];
        $errors = [];
        foreach ($input as $index => $rule) {
            $ruleField = $field . '.' . $index;
            if (!\is_array($rule) || !array_is_list($rule) || $rule === []) {
                $errors[] = ['field' => $ruleField, 'code' => \is_array($rule) && $rule === [] ? 'required' : 'type'];
                continue;
            }
            if (\count($rule) > self::MAX_OPTIONS_PER_RULE) {
                $errors[] = ['field' => $ruleField, 'code' => 'length'];
                continue;
            }
            $options = [];
            foreach ($rule as $optionId) {
                if (!\is_int($optionId) || $optionId < 1) {
                    $errors[] = ['field' => $ruleField, 'code' => 'type'];
                    continue 2;
                }
                if (\in_array($optionId, $options, true)) {
                    $errors[] = ['field' => $ruleField, 'code' => 'duplicate'];
                    continue 2;
                }
                $options[] = $optionId;
            }
            sort($options);
            if (\in_array($options, $rules, true)) {
                $errors[] = ['field' => $ruleField, 'code' => 'duplicate'];
                continue;
            }
            $rules[] = $options;
        }

        return ['rules' => $rules, 'errors' => $errors];
    }
}
