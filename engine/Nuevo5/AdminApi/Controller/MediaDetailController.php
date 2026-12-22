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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaEditor;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Single media of the media manager (docs/admin-api/media.md): show, change, replace, download, move, trash.
 *
 * Privileges: "update" for changing and moving, "delete" for the trash. Deleting for good is a run
 * ({@see MediaRunController}), because the whole database is searched for uses before.
 */
final class MediaDetailController
{
    /**
     * Media per request; moving creates thumbnails, so it takes fewer.
     */
    public const MAX_TRASH = 100;

    public const MAX_MOVE = 20;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly MediaEditor $editor,
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * What the pages need once: free text fields and the largest upload.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/options', methods: ['GET'], name: 'media.options', acl: 'mediamanager:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        return [
            'attributes' => $this->attributeForm->describe(MediaEditor::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null),
            'maxUploadBytes' => (int) UploadedFile::getMaxFilesize(),
            'maxNameLength' => MediaEditor::MAX_NAME,
            'maxTrash' => self::MAX_TRASH,
            'maxMove' => self::MAX_MOVE,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/{id}', methods: ['GET'], name: 'media.detail', acl: 'mediamanager:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->editor->detail(self::id($request), $context->getIdentity()->locale ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/{id}', methods: ['PUT'], name: 'media.update', acl: 'mediamanager:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        return $this->editor->update(self::id($request), JsonBody::decode($request), $context);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/{id}/file', methods: ['POST'], name: 'media.replace', acl: 'mediamanager:update', requirements: self::ID)]
    public function replace(Request $request, AdminApiContext $context): array
    {
        $file = $request->files->all()['file'] ?? null;
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send one file as multipart/form-data in the field "file".');
        }
        $changed = $request->request->all()['changed'] ?? null;
        $accepted = $request->request->all()['acceptUsages'] ?? '0';
        if (!\is_string($changed)) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read.');
        }
        if ($accepted !== '0' && $accepted !== '1') {
            throw ProblemException::badRequest('"acceptUsages" must be 0 or 1.');
        }

        return $this->editor->replace(self::id($request), $file, $changed, $accepted === '1', $context);
    }

    #[AdminRoute(path: '/media/{id}/download', methods: ['GET'], name: 'media.download', acl: 'mediamanager:read', requirements: self::ID)]
    public function download(Request $request, AdminApiContext $context): Response
    {
        $file = $this->editor->file(self::id($request));
        $stream = $file['stream'];
        $response = new StreamedResponse(static function () use ($stream): void {
            $out = fopen('php://output', 'wb');
            if (\is_resource($out)) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
            }
            fclose($stream);
        }, Response::HTTP_OK, [
            // Always as download, never shown in the browser
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        if ($file['size'] !== null) {
            $response->headers->set('Content-Length', (string) $file['size']);
        }
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name']) ?? 'download';
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, str_replace(['%', '/', '\\'], '_', $file['name']), $fallback));

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/move', methods: ['POST'], name: 'media.move', acl: 'mediamanager:update')]
    public function move(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['mediaIds', 'albumId']);
        $ids = self::ids($body, self::MAX_MOVE, $errors);
        $albumId = $body['albumId'] ?? null;
        if (!\is_int($albumId) || $albumId === MediaLibrary::TRASH_ALBUM_ID) {
            // The trash has its own endpoint with its own privilege
            $errors[] = ['field' => 'albumId', 'code' => $albumId === null ? 'required' : 'invalid'];
        } elseif ($this->connection->fetchOne('SELECT 1 FROM s_media_album WHERE id = ?', [$albumId]) === false) {
            $errors[] = ['field' => 'albumId', 'code' => 'not_found'];
        }
        if ($errors !== [] || !\is_int($albumId)) {
            throw ProblemException::invalidFields($errors);
        }

        return $this->editor->move($ids, $albumId);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/trash', methods: ['POST'], name: 'media.trash', acl: 'mediamanager:delete')]
    public function trash(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['mediaIds', 'used']);
        $ids = self::ids($body, self::MAX_TRASH, $errors);
        $used = $body['used'] ?? 'ask';
        if (!\in_array($used, ['ask', 'skip', 'include'], true)) {
            $errors[] = ['field' => 'used', 'code' => 'option'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $this->editor->trash($ids, $used, $context);
    }

    /**
     * Ids of the field "mediaIds", each once.
     *
     * @param array<string, mixed>                     $body
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<int>
     */
    public static function ids(array $body, int $max, array &$errors): array
    {
        $ids = $body['mediaIds'] ?? null;
        $error = match (true) {
            $ids === null, $ids === [] => 'required',
            !\is_array($ids) || !array_is_list($ids) => 'type',
            \count($ids) > $max => 'too_many',
            array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== [] => 'invalid',
            default => null,
        };
        if ($error !== null || !\is_array($ids)) {
            $errors[] = ['field' => 'mediaIds', 'code' => $error ?? 'type'];

            return [];
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $known
     *
     * @return list<array{field: string, code: string}>
     */
    public static function unknown(array $body, array $known): array
    {
        return array_map(static fn (int|string $name): array => ['field' => (string) $name, 'code' => 'unknown'], array_values(array_diff(array_keys($body), $known)));
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
