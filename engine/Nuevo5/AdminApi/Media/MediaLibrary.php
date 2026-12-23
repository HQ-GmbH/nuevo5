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

namespace Nuevo5\AdminApi\Media;

use Closure;
use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ArticleImageInput;
use Nuevo5\AdminApi\Form\UploadContentType;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionIsBlacklistedException;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionNotAllowedException;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Thumbnail\Manager as ThumbnailManager;
use Shopware\Models\Media\Album;
use Shopware\Models\Media\Media;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * Media of the media manager to choose from and to upload, shared by /v1/media and /v1/articles/media.
 *
 * Uploads go through the media model of the core like the media manager of the Ext JS backend: the same lists of
 * allowed and forbidden file extensions and the thumbnails of the album. The content must fit the extension
 * (UploadContentType).
 *
 * @phpstan-type Medium array{mediaId: int, name: string, description: string, extension: string, fileSize: int|null, width: int|null, height: int|null, albumId: int|null, album: string|null, created: string|null, url: string|null, path: string|null, previewPath: string|null, type: string, file: string|null}
 */
final class MediaLibrary
{
    /**
     * Album "Unsortiert" (unsorted) of the media manager.
     */
    public const UNSORTED_ALBUM_ID = -10;

    /**
     * Album "Papierkorb" (trash) of the media manager.
     */
    public const TRASH_ALBUM_ID = -13;

    private const COLUMNS = 'm.id, m.name, m.description, m.extension, m.path, m.type, m.file_size, m.width, m.height, m.albumID, a.name AS album_name, m.created';

    private const FROM = 's_media m LEFT JOIN s_media_album a ON a.id = m.albumID';

    /**
     * @param Closure(): MediaServiceInterface $mediaService
     * @param Closure(): ThumbnailManager      $thumbnails
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Closure $mediaService,
        private readonly Closure $thumbnails,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('mediaId', 'm.id', ListColumn::TYPE_INTEGER, operators: ['eq', 'in']),
            new ListColumn('name', 'm.name', searchable: true, operators: ['eq', 'contains']),
            new ListColumn('description', 'm.description', sortable: false, searchable: true, operators: ['contains']),
            new ListColumn('extension', 'm.extension', sortable: false, operators: ['eq', 'in']),
            new ListColumn('type', 'm.type', sortable: false, operators: ['eq', 'in']),
            new ListColumn('albumId', 'm.albumID', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in']),
            new ListColumn('fileSize', 'm.file_size', ListColumn::TYPE_INTEGER, operators: ['gt', 'lt']),
            new ListColumn('created', 'm.created', ListColumn::TYPE_DATE, operators: ['gte', 'lt']),
        ], '-created,-mediaId', 'm.id');
    }

    /**
     * List of /v1/media. The trash is only listed when the request filters by album.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public function list(ListQuery $query): array
    {
        $builder = $this->connection->createQueryBuilder()
            ->select(self::COLUMNS)
            ->from('s_media', 'm')
            ->leftJoin('m', 's_media_album', 'a', 'a.id = m.albumID');
        $album = array_filter($query->filters, static fn (array $filter): bool => $filter['column']->name === 'albumId');
        if ($album === []) {
            $builder->andWhere('m.albumID <> ' . self::TRASH_ALBUM_ID);
        }
        $total = self::definition()->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map($this->present(...), $rows), $total, $query, $rows);
    }

    /**
     * Media for the choice on the article page, newest first: images, or files of every type without the trash.
     *
     * @return array{data: list<Medium>, total: int}
     */
    public function choose(bool $imagesOnly, ?string $search, ?int $albumId, int $page, int $limit): array
    {
        if ($imagesOnly) {
            $where = 'm.type = :type';
            $params = ['type' => Media::TYPE_IMAGE];
        } else {
            $where = 'm.albumID <> :trash';
            $params = ['trash' => self::TRASH_ALBUM_ID];
        }
        if ($search !== null && trim($search) !== '') {
            $where .= ' AND m.name LIKE :search';
            $params['search'] = '%' . addcslashes(trim($search), '%_\\') . '%';
        }
        if ($albumId !== null) {
            $where .= ' AND m.albumID = :album';
            $params['album'] = $albumId;
        }
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media m WHERE ' . $where, $params);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE ' . $where . '
             ORDER BY m.created DESC, m.id DESC
             LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $params
        );

        return ['data' => array_map($this->present(...), $rows), 'total' => $total];
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, Medium> by id, only existing media
     */
    public function byIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $media = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE m.id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $media[(int) $row['id']] = $this->present($row);
        }

        return $media;
    }

    /**
     * Media by their stored path or by their address on this server; addresses of other servers are not found. Only
     * s_media is searched, never the file system.
     *
     * @param list<string> $paths
     *
     * @return array<string, Medium> by the given path, only existing media
     */
    public function byPaths(array $paths): array
    {
        $service = ($this->mediaService)();
        $normalized = [];
        foreach ($paths as $path) {
            $normalized[$path] = $service->normalize($path);
        }
        if ($normalized === []) {
            return [];
        }
        $rows = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE m.path IN (?) ORDER BY m.id DESC',
            [array_values(array_unique($normalized))],
            [ArrayParameterType::STRING]
        ) as $row) {
            $rows[(string) $row['path']] = $row;
        }
        $media = [];
        foreach ($normalized as $path => $stored) {
            if (!isset($rows[$stored])) {
                continue;
            }
            $medium = $this->present($rows[$stored]);
            // normalize() drops the server of an address, so a file of another server would become ours
            $server = self::server((string) $path);
            if ($server === null || $server === self::server((string) $medium['url'])) {
                $media[(string) $path] = $medium;
            }
        }

        return $media;
    }

    /**
     * Path as it is stored for a path or an address on this server. Whether the medium exists is not checked.
     */
    public function storedPath(string $path): string
    {
        return ($this->mediaService)()->normalize($path);
    }

    /**
     * Type of the media (IMAGE, VIDEO, ...) that exist, by id.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    public function typesById(array $ids): array
    {
        $types = [];
        if ($ids !== []) {
            foreach ($this->connection->fetchAllKeyValue('SELECT id, type FROM s_media WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]) as $id => $type) {
                $types[(int) $id] = (string) $type;
            }
        }

        return $types;
    }

    /**
     * Type of the media that exist, by the given path or address.
     *
     * @param list<string> $paths
     *
     * @return array<string, string>
     */
    public function typesByPath(array $paths): array
    {
        return array_map(static fn (array $medium): string => $medium['type'], $this->byPaths($paths));
    }

    /**
     * Albums in the order of the media manager.
     *
     * @return list<array{id: int, name: string}>
     */
    public function albumNames(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $this->connection->fetchAllAssociative('SELECT id, name FROM s_media_album ORDER BY position, name, id')
        );
    }

    /**
     * Tree of all albums with the number of their media.
     *
     * @return list<array<string, mixed>>
     */
    public function albums(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT a.id, a.name, a.parentID, a.position,
                    (SELECT s.icon FROM s_media_album_settings s WHERE s.albumID = a.id ORDER BY s.id LIMIT 1) AS icon,
                    (SELECT COUNT(*) FROM s_media m WHERE m.albumID = a.id) AS media_count
             FROM s_media_album a
             ORDER BY a.position, a.name, a.id'
        );
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $children = [];
        foreach ($rows as $row) {
            $parentId = (int) ($row['parentID'] ?? 0);
            // Albums whose parent is missing are shown at the top instead of being lost
            $children[$parentId !== 0 && $parentId !== (int) $row['id'] && \in_array($parentId, $ids, true) ? $parentId : 0][] = $row;
        }

        return self::branch($children, 0, []);
    }

    /**
     * A medium as the pages show it: "url" is the public address of the file (from the media service, also for a
     * CDN); "path" and "previewPath" are paths below the installation, only when the media are stored locally, so that
     * the new backend shows them from its own origin (Content-Security-Policy img-src 'self').
     *
     * @param array<string, mixed> $row columns of s_media, "album_name"; "media_id" if "id" is another record
     *
     * @return Medium
     */
    public function present(array $row): array
    {
        $service = ($this->mediaService)();
        $local = $service->getAdapterType() === 'local';
        $path = (string) ($row['path'] ?? '');

        return [
            'mediaId' => (int) ($row['media_id'] ?? $row['id']),
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'extension' => (string) ($row['extension'] ?? ''),
            'fileSize' => isset($row['file_size']) ? (int) $row['file_size'] : null,
            'width' => isset($row['width']) && (int) $row['width'] > 0 ? (int) $row['width'] : null,
            'height' => isset($row['height']) && (int) $row['height'] > 0 ? (int) $row['height'] : null,
            'albumId' => isset($row['albumID']) ? (int) $row['albumID'] : null,
            'album' => isset($row['album_name']) ? (string) $row['album_name'] : null,
            'created' => \is_string($row['created'] ?? null) && $row['created'] !== '' ? substr($row['created'], 0, 10) : null,
            'url' => $path !== '' ? $service->getUrl($path) : null,
            'path' => $local && $path !== '' ? $service->encode($path) : null,
            'previewPath' => $this->previewPath((string) ($row['type'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['extension'] ?? '')),
            // Type of the media manager and the stored path, which modules that store paths refer to
            'type' => (string) ($row['type'] ?? ''),
            'file' => $path !== '' ? $path : null,
        ];
    }

    /**
     * Path of the small preview below the installation; null for other files and other storage than the local one.
     */
    public function previewPath(string $type, string $name, string $extension): ?string
    {
        $service = ($this->mediaService)();
        $preview = ArticleImageInput::previewPath($type, $name, $extension);

        return $preview !== null && $service->getAdapterType() === 'local' ? $service->encode($preview) : null;
    }

    /**
     * Stores an uploaded file as a new medium.
     *
     * @throws ProblemException 400, 409 "album_missing", 413, 422 for "file" ("extension", "not_image", "content_type", "active_content")
     *
     * @return Medium
     */
    public function upload(UploadedFile $file, int $albumId, bool $imageOnly, int $userId): array
    {
        self::assertUploaded($file);
        $album = $this->models->find(Album::class, $albumId);
        if (!$album instanceof Album) {
            throw new ProblemException(409, 'Conflict', 'The album of the media manager is missing.', 'about:blank', [], null, ['code' => 'album_missing']);
        }

        $media = new Media();
        $media->setAlbum($album);
        $media->setDescription('');
        $media->setCreated(new DateTime());
        $media->setUserId($userId);
        try {
            // The model checks the extension against the lists of the core (allowed types, forbidden extensions)
            $media->setFile($file);
        } catch (MediaFileExtensionNotAllowedException|MediaFileExtensionIsBlacklistedException) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'extension']]);
        }
        if ($imageOnly && $media->getType() !== Media::TYPE_IMAGE) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'not_image']]);
        }
        // The real type of the content must fit the extension (decided 19.12.2026), the core checks the name only
        if (UploadContentType::check($file->getPathname(), (string) $media->getExtension(), $imageOnly) !== null) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => UploadContentType::CODE]]);
        }
        if ($media->getExtension() === 'svg' && !SvgCheck::isSafe((string) file_get_contents($file->getPathname()))) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => SvgCheck::CODE]]);
        }

        try {
            $this->models->persist($media);
            $this->models->flush();
        } catch (Throwable $exception) {
            $this->models->clear();
            if (is_file($file->getPathname())) {
                unlink($file->getPathname());
            }
            $this->logger->error('Admin API: media upload failed', ['exception' => $exception]);
            throw new ProblemException(500, 'Internal Server Error', 'The file could not be stored.');
        }

        // As the media manager: GD cannot read TIFF; the media exists also if a thumbnail fails
        if ($media->getType() === Media::TYPE_IMAGE && !\in_array($media->getExtension(), ['tif', 'tiff'], true)) {
            try {
                ($this->thumbnails)()->createMediaThumbnail($media, [], true);
            } catch (Throwable $exception) {
                $this->logger->warning('Admin API: thumbnails of an uploaded image could not be created', ['exception' => $exception, 'mediaId' => $media->getId()]);
            }
        }
        $mediaId = (int) $media->getId();
        $this->models->clear();

        return $this->byIds([$mediaId])[$mediaId]
            ?? throw new ProblemException(500, 'Internal Server Error', 'The file could not be stored.');
    }

    /**
     * @throws ProblemException 400 or 413 if the file did not arrive
     */
    public static function assertUploaded(UploadedFile $file): void
    {
        if ($file->isValid()) {
            return;
        }
        if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).');
        }
        throw ProblemException::badRequest('The upload failed.');
    }

    /**
     * Server of an address in lower case, with the port; null for a path.
     */
    private static function server(string $address): ?string
    {
        return preg_match('~^(?:[a-z][a-z0-9+.-]*:/*|//)([^/?#]*)~i', trim($address), $match) === 1 ? strtolower($match[1]) : null;
    }

    /**
     * @param array<int, list<array<string, mixed>>> $children albums by parent id, 0 for the top level
     * @param list<int>                              $above    protects against albums that are their own parents
     *
     * @return list<array<string, mixed>>
     */
    private static function branch(array $children, int $parentId, array $above): array
    {
        $albums = [];
        foreach ($children[$parentId] ?? [] as $row) {
            $id = (int) $row['id'];
            if (\in_array($id, $above, true)) {
                continue;
            }
            $albums[] = [
                'id' => $id,
                'name' => (string) $row['name'],
                'parentId' => $parentId !== 0 ? $parentId : null,
                'position' => (int) $row['position'],
                'icon' => (string) ($row['icon'] ?? '') !== '' ? (string) $row['icon'] : null,
                'mediaCount' => (int) $row['media_count'],
                'trash' => $id === self::TRASH_ALBUM_ID,
                'children' => self::branch($children, $id, [...$above, $id]),
            ];
        }

        return $albums;
    }
}
