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

namespace Nuevo5\AdminApi\Controller;

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionIsBlacklistedException;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Thumbnail\Manager as ThumbnailManager;
use Shopware\Models\Media\Album;
use Shopware\Models\Media\Media;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Files of the media manager for the article page (steps C3c8 and C3c9, docs/BACKEND-ARCHITEKTUR.md): choosing a
 * download or the image of the durability guarantee label, as the media selection of the Ext JS module
 * (Shopware.MediaManager.MediaSelection), and uploading a new file.
 *
 * Uploads go through the media model of the core as the media manager of the Ext JS backend does
 * (Shopware_Controllers_Backend_MediaManager::uploadAction): the same check of the file extension (blacklist), the
 * same storage (media service) and thumbnails for images. Downloads go to the album "Dateien" (as the article
 * resource does for downloads from links), label images to the album "Artikel".
 *
 * Privileges: "article" / "read" plus "mediamanager" / "read" to search, "article" / "save" plus "mediamanager" /
 * "upload" to upload, as the Ext JS module, which opens the media manager for both.
 */
final class ArticleMediaController
{
    public const ALBUM_FILES = -6;

    public const ALBUM_ARTICLES = -1;

    public const ALBUM_TRASH = -13;

    public const MAX_LIMIT = 100;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly MediaServiceInterface $mediaService,
        private readonly ThumbnailManager $thumbnails,
    ) {
    }

    /**
     * Files of the media manager by name, newest first; "type=image" only images. Not the trash.
     *
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    #[AdminRoute(path: '/articles/media-search', methods: ['GET'], name: 'articles.media_search', acl: 'article:read')]
    public function search(Request $request, AdminApiContext $context): array
    {
        if (!$context->isAllowed('mediamanager', 'read')) {
            throw ProblemException::forbidden('The media manager may not be read.');
        }
        $query = $request->query->get('q', '');
        if (!\is_string($query) || mb_strlen($query) > 100) {
            throw ProblemException::badRequest('"q" must be text of at most 100 characters.');
        }
        $type = $request->query->get('type', 'any');
        if (!\in_array($type, ['any', 'image'], true)) {
            throw ProblemException::badRequest('"type" must be "any" or "image".');
        }
        $limit = $request->query->get('limit', '25');
        if (!\is_string($limit) || preg_match('/^\d{1,3}$/', $limit) !== 1 || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT) {
            throw ProblemException::badRequest('"limit" must be between 1 and ' . self::MAX_LIMIT . '.');
        }

        $where = 'm.albumID <> ' . self::ALBUM_TRASH;
        $params = [];
        if (trim($query) !== '') {
            $where .= " AND (m.name LIKE ? ESCAPE '\\\\' OR m.description LIKE ? ESCAPE '\\\\')";
            $like = '%' . addcslashes(trim($query), '%_\\') . '%';
            array_push($params, $like, $like);
        }
        if ($type === 'image') {
            $where .= ' AND m.type = ?';
            $params[] = Media::TYPE_IMAGE;
        }
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media m WHERE ' . $where, $params);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT m.id, m.name, m.path, m.type, m.extension, m.file_size, a.name AS album
             FROM s_media m LEFT JOIN s_media_album a ON a.id = m.albumID
             WHERE ' . $where . ' ORDER BY m.created DESC, m.id DESC LIMIT ' . (int) $limit,
            $params
        );

        return ['data' => array_map(fn (array $row): array => $this->present($row), $rows), 'total' => $total];
    }

    /**
     * Uploads a file into the media manager: multipart/form-data with the file in "file" and "purpose" "download"
     * (album "Dateien") or "label" (album "Artikel", images only). Answers 201 with the file as in the search.
     */
    #[AdminRoute(path: '/articles/media-upload', methods: ['POST'], name: 'articles.media_upload', acl: 'article:save')]
    public function upload(Request $request, AdminApiContext $context): Response
    {
        if (!$context->isAllowed('mediamanager', 'upload')) {
            throw ProblemException::forbidden('Uploading into the media manager is not allowed.');
        }
        $purpose = $request->request->get('purpose');
        if (!\in_array($purpose, ['download', 'label'], true)) {
            throw ProblemException::badRequest('"purpose" must be "download" or "label".');
        }
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send the file as multipart/form-data in the field "file".');
        }
        if (!$file->isValid()) {
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).');
            }
            throw ProblemException::badRequest('The upload failed.');
        }

        $album = $this->models->find(Album::class, $purpose === 'label' ? self::ALBUM_ARTICLES : self::ALBUM_FILES);
        if (!$album instanceof Album) {
            throw new ProblemException(409, 'Conflict', 'The album of the media manager is missing.', 'about:blank', [], null, ['code' => 'album_missing']);
        }

        $media = new Media();
        $media->setAlbum($album);
        $media->setDescription('');
        $media->setCreated(new DateTime());
        $media->setUserId((int) ($context->getIdentity()->id ?? 0));
        try {
            // Checks the extension against the blacklist of the core and prepares name, type and path
            $media->setFile($file);
        } catch (MediaFileExtensionIsBlacklistedException) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'extension']]);
        }
        if ($purpose === 'label' && $media->getType() !== Media::TYPE_IMAGE) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'image']]);
        }

        try {
            $this->models->persist($media);
            $this->models->flush();
        } catch (Throwable $exception) {
            $this->models->clear();
            throw $exception;
        }
        // As the media manager: thumbnails for images that GD can read
        if ($media->getType() === Media::TYPE_IMAGE && !\in_array(strtolower((string) $media->getExtension()), ['tif', 'tiff'], true)) {
            $this->thumbnails->createMediaThumbnail($media, [], true);
        }
        $row = $this->connection->fetchAssociative(
            'SELECT m.id, m.name, m.path, m.type, m.extension, m.file_size, a.name AS album FROM s_media m LEFT JOIN s_media_album a ON a.id = m.albumID WHERE m.id = ?',
            [(int) $media->getId()]
        );
        if ($row === false) {
            throw new ProblemException(500, 'Internal Server Error', 'The file was not stored.');
        }

        return ResponseFactory::json($this->present($row), 201);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, name: string, path: string, url: string|null, type: string, extension: string, size: int, album: string|null}
     */
    private function present(array $row): array
    {
        $path = $this->mediaService->normalize((string) $row['path']);

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'path' => $path,
            'url' => $this->mediaService->getUrl($path),
            'type' => (string) $row['type'],
            'extension' => (string) $row['extension'],
            'size' => (int) $row['file_size'],
            'album' => $row['album'] !== null ? (string) $row['album'] : null,
        ];
    }
}
