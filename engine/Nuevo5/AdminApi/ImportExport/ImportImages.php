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

use Closure;
use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use finfo;
use Nuevo5\AdminApi\Controller\ArticleImageController;
use Nuevo5\AdminApi\Form\ArticleImageInput;
use Nuevo5\AdminApi\Form\UploadContentType;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionIsBlacklistedException;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionNotAllowedException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Thumbnail\Manager as ThumbnailManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Image;
use Shopware\Models\Media\Album;
use Shopware\Models\Media\Media;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * Images in the article import and export (second stage, decided 2026-12-20): column "images", the images of the
 * article in their order, separated by "|"; the first is the preview image ("Hauptbild"). An entry is a medium of
 * the media manager, by its path ("media/image/schuh.jpg", as the export writes it) or its file name
 * ("schuh.jpg"), or, only with the basic setting "nuevo5ArticleImportImageUrls" (default off), an http/https
 * address ({@see ImageDownloader}).
 *
 * Saved like the tab "Bilder" of the article page ({@see ArticleImageController::update()}): images of media that
 * stay keep their description and their rules for variants, the others are removed from the article (the medium stays
 * in the media manager), new ones are added through the article resource. Downloads happen while the import saves,
 * in the background run; a downloaded medium lands in the album "Artikel" with the address as its description and is
 * used again for the same address. The content must be an image of the type of its extension, as an upload.
 */
final class ImportImages
{
    public const MAX_IMAGES = 50;

    /**
     * @param Closure(): ArticleResource  $articles
     * @param Closure(): ThumbnailManager $thumbnails
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Closure $articles,
        private readonly Closure $thumbnails,
        private readonly ImageDownloader $downloader,
        private readonly ImportExportSettings $settings,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Entries of a cell, or the error code "images" (empty entry, more than {@see self::MAX_IMAGES}).
     *
     * @return array{refs: list<string>}|array{error: string}
     */
    public static function parse(string $text): array
    {
        $refs = [];
        foreach (explode('|', $text) as $part) {
            $part = trim($part);
            if ($part === '') {
                return ['error' => 'images'];
            }
            if (!\in_array($part, $refs, true)) {
                $refs[] = $part;
            }
        }

        return \count($refs) > self::MAX_IMAGES ? ['error' => 'images'] : ['refs' => $refs];
    }

    public static function isUrl(string $ref): bool
    {
        return preg_match('#^[a-z][a-z0-9+.-]*://#i', $ref) === 1;
    }

    /**
     * Images of articles in their order: image id, medium, its path.
     *
     * @param list<int> $articleIds
     *
     * @return array<int, list<array{imageId: int, mediaId: int, path: string, description: string}>>
     */
    public static function current(Connection $connection, array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $result = [];
        foreach ($connection->fetchAllAssociative(
            'SELECT i.id, i.articleID, i.media_id, i.description, m.path FROM s_articles_img i
             INNER JOIN s_media m ON m.id = i.media_id
             WHERE i.articleID IN (?) AND i.parent_id IS NULL
             ORDER BY i.articleID, i.position, i.id',
            [$articleIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $result[(int) $row['articleID']][] = ['imageId' => (int) $row['id'], 'mediaId' => (int) $row['media_id'], 'path' => (string) $row['path'], 'description' => (string) $row['description']];
        }

        return $result;
    }

    /**
     * What a row changes. $refs null: nothing; an empty list removes all images. Errors (field "images"):
     * "image_unknown", "image_ambiguous" (several media with this file name; use the path), "image_not_image",
     * "image_url_disabled", "image_url".
     *
     * @param list<string>|null $refs
     *
     * @return array{items: list<array{ref: string, mediaId: int|null}>, changed: bool, backup: list<array{mediaId: int, description: string}>|null, change: array<string, mixed>|null, errors: list<array{field: string, code: string}>}
     */
    public function plan(?int $articleId, ?array $refs): array
    {
        $result = ['items' => [], 'changed' => false, 'backup' => null, 'change' => null, 'errors' => []];
        if ($refs === null) {
            return $result;
        }
        $urls = $this->settings->imageUrls();
        foreach ($refs as $ref) {
            if (self::isUrl($ref)) {
                if (!$urls) {
                    $result['errors'][] = ['field' => 'images', 'code' => 'image_url_disabled'];
                } elseif (ImageDownloader::urlError($ref) !== null) {
                    $result['errors'][] = ['field' => 'images', 'code' => 'image_url'];
                } else {
                    $result['items'][] = ['ref' => $ref, 'mediaId' => $this->downloaded($ref)];
                }
                continue;
            }
            $found = $this->medium($ref);
            if (isset($found['error'])) {
                $result['errors'][] = ['field' => 'images', 'code' => $found['error']];
            } else {
                $result['items'][] = ['ref' => $ref, 'mediaId' => $found['id']];
            }
        }
        if ($result['errors'] !== []) {
            return $result;
        }

        $current = $articleId !== null ? (self::current($this->connection, [$articleId])[$articleId] ?? []) : [];
        $before = array_column($current, 'mediaId');
        $after = array_map(static fn (array $item): ?int => $item['mediaId'], $result['items']);
        $after = array_values(array_unique($after, \SORT_REGULAR));
        if ($after === $before) {
            return $result;
        }
        $result['changed'] = true;
        $result['backup'] = array_map(static fn (array $image): array => ['mediaId' => $image['mediaId'], 'description' => $image['description']], $current);
        $result['change'] = [
            'field' => 'images',
            'before' => implode('|', array_column($current, 'path')),
            'after' => implode('|', array_column($result['items'], 'ref')),
        ];

        return $result;
    }

    /**
     * Media of the planned images; addresses are downloaded now. Errors with the field "images" and the codes of
     * {@see ImageDownloader::download()} or "image_type" (content no image of its type).
     *
     * @param list<array{ref: string, mediaId: int|null}> $items
     *
     * @return array{mediaIds: list<int>, errors: list<array{field: string, code: string}>}
     */
    public function media(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $mediaId = $item['mediaId'] ?? $this->downloaded($item['ref']);
            if ($mediaId === null) {
                $created = $this->download($item['ref']);
                if (isset($created['error'])) {
                    return ['mediaIds' => [], 'errors' => [['field' => 'images', 'code' => $created['error']]]];
                }
                $mediaId = $created['mediaId'];
            }
            if (!\in_array($mediaId, $ids, true)) {
                $ids[] = $mediaId;
            }
        }

        return ['mediaIds' => $ids, 'errors' => []];
    }

    /**
     * Images for the article resource when creating an article.
     *
     * @param list<int> $mediaIds
     *
     * @return list<array<string, mixed>>
     */
    public static function createParams(array $mediaIds): array
    {
        $params = [];
        foreach ($mediaIds as $index => $mediaId) {
            $params[] = ['mediaId' => $mediaId, 'position' => $index + 1, 'main' => $index === 0 ? 1 : 2];
        }

        return $params;
    }

    /**
     * Sets the images of an existing article to these media in this order, as the tab "Bilder" does. Descriptions
     * are used for new images (restoring).
     *
     * @param list<int>          $mediaIds
     * @param array<int, string> $descriptions medium => description
     */
    public function save(int $articleId, array $mediaIds, array $descriptions = []): void
    {
        $existing = [];
        foreach (self::current($this->connection, [$articleId])[$articleId] ?? [] as $image) {
            $existing[$image['mediaId']] ??= $image['imageId'];
        }
        $params = [];
        $keep = [];
        foreach ($mediaIds as $index => $mediaId) {
            $entry = ['position' => $index + 1, 'main' => $index === 0 ? 1 : 2];
            if (isset($existing[$mediaId])) {
                $entry['id'] = $existing[$mediaId];
                $keep[] = $existing[$mediaId];
            } else {
                $entry['mediaId'] = $mediaId;
                if (isset($descriptions[$mediaId]) && $descriptions[$mediaId] !== '') {
                    $entry['description'] = mb_substr($descriptions[$mediaId], 0, ArticleImageInput::MAX_DESCRIPTION);
                }
            }
            $params[] = $entry;
        }

        $resource = ($this->articles)();
        $manager = $resource->getManager();
        $article = $manager->find(Article::class, $articleId);
        if (!$article instanceof Article) {
            throw new RuntimeException('Unknown article.');
        }
        // Removed through the collection: orphan removal deletes variant images and rules with it; the medium stays
        foreach ($article->getImages()->toArray() as $image) {
            if ($image instanceof Image && !\in_array((int) $image->getId(), $keep, true)) {
                $article->getImages()->removeElement($image);
            }
        }
        $resource->update($articleId, ['images' => $params, 'changed' => new DateTime()]);
        $manager->clear();
    }

    /**
     * Writes a backup back: the images before, of the media that still exist.
     *
     * @param array<mixed> $backup
     */
    public function restore(int $articleId, array $backup): void
    {
        $ids = [];
        $descriptions = [];
        foreach ($backup as $image) {
            if (\is_array($image) && \is_int($image['mediaId'] ?? null)) {
                $ids[] = $image['mediaId'];
                $descriptions[$image['mediaId']] = \is_string($image['description'] ?? null) ? $image['description'] : '';
            }
        }
        $existing = $ids !== [] ? array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_media WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER])) : [];
        $this->save($articleId, array_values(array_filter($ids, static fn (int $id): bool => \in_array($id, $existing, true))), $descriptions);
    }

    /**
     * File name for a downloaded image: the name of the address, with the extension of its content if the address
     * has none of an image; null if the content is no known image.
     */
    public static function fileName(string $path, string $file): ?string
    {
        $base = rawurldecode(basename($path));
        $extension = strtolower(pathinfo($base, \PATHINFO_EXTENSION));
        $stem = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($base, \PATHINFO_FILENAME));
        $stem = trim($stem, '-') !== '' ? mb_substr(trim($stem, '-'), 0, 100) : 'bild';
        if (isset(UploadContentType::IMAGE_TYPES[$extension])) {
            return $stem . '.' . $extension;
        }
        $type = \function_exists('finfo_open') ? (new finfo(\FILEINFO_MIME_TYPE))->file($file) : false;
        foreach (UploadContentType::IMAGE_TYPES as $known => $types) {
            if (\is_string($type) && \in_array($type, $types, true)) {
                return $stem . '.' . $known;
            }
        }

        return null;
    }

    /**
     * A medium of the type image by path or file name.
     *
     * @return array{id: int}|array{error: string}
     */
    private function medium(string $ref): array
    {
        $path = ltrim($ref, '/');
        $rows = $this->connection->fetchAllAssociative('SELECT id, type FROM s_media WHERE path = ? ORDER BY id LIMIT 2', [$path]);
        if ($rows === [] && !str_contains($path, '/')) {
            $rows = $this->connection->fetchAllAssociative("SELECT id, type FROM s_media WHERE CONCAT(name, '.', extension) = ? ORDER BY id LIMIT 2", [$path]);
        }
        if ($rows === []) {
            return ['error' => 'image_unknown'];
        }
        if (\count($rows) > 1) {
            return ['error' => 'image_ambiguous'];
        }
        if ($rows[0]['type'] !== Media::TYPE_IMAGE) {
            return ['error' => 'image_not_image'];
        }

        return ['id' => (int) $rows[0]['id']];
    }

    /**
     * The medium downloaded earlier from this address, or null.
     */
    private function downloaded(string $url): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT id FROM s_media WHERE albumID = ? AND type = ? AND description = ? ORDER BY id LIMIT 1',
            [ArticleImageController::ARTICLE_ALBUM_ID, Media::TYPE_IMAGE, $url]
        );

        return $id === false ? null : (int) $id;
    }

    /**
     * Downloads an image and stores it as a medium of the album "Artikel", as the upload of the tab "Bilder".
     *
     * @return array{mediaId: int}|array{error: string}
     */
    private function download(string $url): array
    {
        $temporary = $this->settings->directory() . '/image-' . bin2hex(random_bytes(8));
        try {
            $maxBytes = (int) UploadedFile::getMaxFilesize();
            $result = $this->downloader->download($url, $temporary, $maxBytes > 0 ? $maxBytes : 20 * 1024 * 1024);
            if (isset($result['error'])) {
                return ['error' => $result['error']];
            }
            $name = self::fileName((string) parse_url($result['url'], \PHP_URL_PATH), $temporary);
            if ($name === null) {
                return ['error' => 'image_type'];
            }
            $extension = strtolower(pathinfo($name, \PATHINFO_EXTENSION));
            if (UploadContentType::check($temporary, $extension, true) !== null) {
                return ['error' => 'image_type'];
            }

            $album = $this->models->find(Album::class, ArticleImageController::ARTICLE_ALBUM_ID);
            if (!$album instanceof Album) {
                return ['error' => 'image_download'];
            }
            $media = new Media();
            $media->setAlbum($album);
            $media->setDescription($url);
            $media->setCreated(new DateTime());
            $media->setUserId(0);
            try {
                $media->setFile(new UploadedFile($temporary, $name, null, null, true));
            } catch (MediaFileExtensionNotAllowedException|MediaFileExtensionIsBlacklistedException) {
                return ['error' => 'image_type'];
            }
            if ($media->getType() !== Media::TYPE_IMAGE) {
                return ['error' => 'image_type'];
            }
            $this->models->persist($media);
            $this->models->flush();
            if (!\in_array($extension, ['tif', 'tiff'], true)) {
                try {
                    ($this->thumbnails)()->createMediaThumbnail($media, [], true);
                } catch (Throwable $exception) {
                    $this->logger->warning('Article import: thumbnails of a downloaded image could not be created.', ['exception' => $exception, 'mediaId' => $media->getId()]);
                }
            }
            $mediaId = (int) $media->getId();
            $this->models->clear();

            return ['mediaId' => $mediaId];
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
