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

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Emotion\EmotionExport;
use Nuevo5\AdminApi\Emotion\EmotionImportPackage;
use Nuevo5\AdminApi\Emotion\EmotionImportRuns;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export and import of shopping worlds as ZIP files (docs/backend/emotion-transfer.md).
 */
final class EmotionTransferController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly EmotionExport $export, private readonly EmotionImportRuns $imports)
    {
    }

    /**
     * The ZIP file. 409 "media_missing" if pictures or videos are gone; with "skipMissing" it is made without them.
     */
    #[AdminRoute(path: '/emotions/{id}/export', methods: ['POST'], name: 'emotions.export', acl: 'emotion:read', requirements: self::ID)]
    public function export(Request $request, AdminApiContext $context): Response
    {
        $body = $request->getContent() !== '' ? JsonBody::decode($request) : [];
        $skipMissing = $body['skipMissing'] ?? false;
        if (!\is_bool($skipMissing) || array_diff(array_keys($body), ['skipMissing']) !== []) {
            throw ProblemException::badRequest('The body may only contain "skipMissing": true or false.');
        }
        ['name' => $name, 'size' => $size, 'stream' => $stream] = $this->export->export(self::id($request), $skipMissing);

        $response = new StreamedResponse(static function () use ($stream): void {
            $out = fopen('php://output', 'wb');
            if (\is_resource($out)) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
            }
            fclose($stream);
        }, Response::HTTP_OK, ['Content-Type' => 'application/zip', 'Content-Length' => (string) $size, 'Cache-Control' => 'no-store']);
        // Neither "/" nor "\" nor control characters are possible in a file name
        $name = trim((string) preg_replace('~[\x00-\x1F\x7F/\\\\:*?"<>|%]+~u', '-', $name), ' .-');
        $name = ($name !== '' ? mb_substr($name, 0, 100) : 'einkaufswelt') . '.zip';
        $fallback = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback));

        return $response;
    }

    /**
     * Upload (multipart/form-data, field "file") that is only checked; nothing of it is in the shop yet.
     */
    #[AdminRoute(path: '/emotion-imports', methods: ['POST'], name: 'emotions.import.upload', acl: 'emotion:create')]
    public function upload(Request $request, AdminApiContext $context): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            // Above "post_max_size" PHP drops the whole body
            if ((int) $request->headers->get('Content-Length') > UploadedFile::getMaxFilesize()) {
                throw self::tooLarge('The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).');
            }
            throw ProblemException::badRequest('Send the file as multipart/form-data in the field "file".');
        }
        MediaLibrary::assertUploaded($file);
        if ($file->getSize() > EmotionImportPackage::MAX_ZIP_BYTES) {
            throw self::tooLarge('The file is larger than 100 MB.');
        }
        try {
            $id = $this->imports->upload($file->getPathname(), $file->getClientOriginalName(), $context);
        } finally {
            if (is_file($file->getPathname())) {
                unlink($file->getPathname());
            }
        }

        return ResponseFactory::json($this->imports->get($id, $context), 201);
    }

    /**
     * Running imports of the user or access key, to find them again after leaving the page.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotion-imports', methods: ['GET'], name: 'emotions.import.running', acl: 'emotion:create')]
    public function running(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->imports->running($context)];
    }

    /**
     * What the file contains, and after the start how far the import is.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotion-imports/{id}', methods: ['GET'], name: 'emotions.import.detail', acl: 'emotion:create', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->imports->get(self::id($request), $context);
    }

    /**
     * Hands the import to the background processing; a small one is finished with the answer.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotion-imports/{id}/start', methods: ['POST'], name: 'emotions.import.start', acl: 'emotion:create', requirements: self::ID)]
    public function start(Request $request, AdminApiContext $context): array
    {
        $this->imports->start(self::id($request), JsonBody::decode($request), $context);

        return $this->imports->get(self::id($request), $context);
    }

    #[AdminRoute(path: '/emotion-imports/{id}', methods: ['DELETE'], name: 'emotions.import.remove', acl: 'emotion:create', requirements: self::ID)]
    public function remove(Request $request, AdminApiContext $context): Response
    {
        $this->imports->delete(self::id($request), $context);

        return ResponseFactory::noContent();
    }

    private static function tooLarge(string $detail): ProblemException
    {
        return new ProblemException(413, 'Content Too Large', $detail, extensions: ['code' => 'size']);
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
