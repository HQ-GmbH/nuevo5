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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Media to choose from, albums and uploads for the modules of the new backend (docs/admin-api/media.md).
 */
final class MediaLibraryController
{
    private const MAX_IDS = 100;

    private const MAX_PATHS = 20;

    private const MAX_PATH_LENGTH = 500;

    public function __construct(private readonly Connection $connection, private readonly MediaLibrary $media)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/schema', methods: ['GET'], name: 'media.schema', acl: 'mediamanager:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return MediaLibrary::definition()->describe();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media', methods: ['GET'], name: 'media.list', acl: 'mediamanager:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('medien', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = MediaLibrary::definition();

        return $this->media->list($definition->parse($request));
    }

    /**
     * Media of stored values: ids or paths. Values without a medium are listed in "missing"; pages keep them.
     *
     * @return array{data: list<array{key: int|string, media: array<string, mixed>}>, missing: list<int|string>}
     */
    #[AdminRoute(path: '/media/resolve', methods: ['GET'], name: 'media.resolve', acl: 'mediamanager:read', query: ['ids', 'paths'])]
    public function resolve(Request $request, AdminApiContext $context): array
    {
        $ids = QueryValue::ids($request, 'ids', self::MAX_IDS);
        $paths = QueryValue::texts($request, 'paths', self::MAX_PATHS, self::MAX_PATH_LENGTH);
        if (($ids === null) === ($paths === null)) {
            throw ProblemException::badRequest('Send either "ids[]" or "paths[]".');
        }

        $keys = $ids ?? $paths ?? [];
        $found = $ids !== null ? $this->media->byIds($ids) : $this->media->byPaths($paths ?? []);
        $data = [];
        $missing = [];
        foreach ($keys as $key) {
            if (isset($found[$key])) {
                $data[] = ['key' => $key, 'media' => $found[$key]];
            } else {
                $missing[] = $key;
            }
        }

        return ['data' => $data, 'missing' => $missing];
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/media/albums', methods: ['GET'], name: 'media.albums', acl: 'mediamanager:read')]
    public function albums(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->media->albums()];
    }

    /**
     * One file per request (multipart/form-data), so that every file has its own errors.
     */
    #[AdminRoute(path: '/media', methods: ['POST'], name: 'media.upload', acl: 'mediamanager:upload')]
    public function upload(Request $request, AdminApiContext $context): Response
    {
        $file = $request->files->all()['file'] ?? null;
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send one file as multipart/form-data in the field "file".');
        }
        $accept = $request->request->all()['accept'] ?? 'any';
        $album = $request->request->all()['albumId'] ?? null;

        $errors = [];
        if ($accept !== 'image' && $accept !== 'any') {
            $errors[] = ['field' => 'accept', 'code' => 'option'];
        }
        $albumId = MediaLibrary::UNSORTED_ALBUM_ID;
        if ($album !== null) {
            if (!\is_string($album) || preg_match('/^-?\d{1,10}$/D', $album) !== 1 || (int) $album === MediaLibrary::TRASH_ALBUM_ID) {
                $errors[] = ['field' => 'albumId', 'code' => 'invalid'];
            } elseif ($this->connection->fetchOne('SELECT 1 FROM s_media_album WHERE id = ?', [(int) $album]) === false) {
                $errors[] = ['field' => 'albumId', 'code' => 'not_found'];
            } else {
                $albumId = (int) $album;
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $identity = $context->getIdentity();

        return ResponseFactory::json(
            $this->media->upload($file, $albumId, $accept === 'image', isset($identity->id) ? (int) $identity->id : 0),
            201
        );
    }
}
