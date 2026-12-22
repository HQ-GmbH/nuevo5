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
use Nuevo5\AdminApi\DocumentType\DocumentPreview;
use Nuevo5\AdminApi\DocumentType\DocumentTypeReader;
use Nuevo5\AdminApi\DocumentType\RenderedDocument;
use Nuevo5\AdminApi\Form\DocumentTypeInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Preview of a document type, always with invented data (docs/backend/document-settings.md). Nothing is saved, no
 * document number is taken.
 *
 * @phpstan-import-type Draft from DocumentPreview
 */
final class DocumentTypePreviewController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const NO_DRAFT = ['values' => [], 'elements' => [], 'translation' => []];

    public function __construct(private readonly DocumentPreview $preview, private readonly DocumentTypeReader $reader)
    {
    }

    /**
     * The type as it is stored.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/document-types/{id}/preview', methods: ['GET'], name: 'document_types.preview', acl: 'config:read', requirements: self::ID, query: ['multiplePages', 'shopId'])]
    public function preview(Request $request, AdminApiContext $context): array
    {
        return $this->stored($request, false)->toArray();
    }

    /**
     * With settings that are not saved. It runs texts of the request, therefore the privilege to change the type.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/document-types/{id}/preview', methods: ['POST'], name: 'document_types.preview_draft', acl: 'config:update', requirements: self::ID)]
    public function previewDraft(Request $request, AdminApiContext $context): array
    {
        return $this->draft($request, false)->toArray();
    }

    #[AdminRoute(path: '/document-types/{id}/preview-pdf', methods: ['GET'], name: 'document_types.preview_pdf', acl: 'config:read', requirements: self::ID, query: ['multiplePages', 'shopId'])]
    public function pdf(Request $request, AdminApiContext $context): Response
    {
        return self::file($this->stored($request, true));
    }

    #[AdminRoute(path: '/document-types/{id}/preview-pdf', methods: ['POST'], name: 'document_types.preview_pdf_draft', acl: 'config:update', requirements: self::ID)]
    public function pdfDraft(Request $request, AdminApiContext $context): Response
    {
        return self::file($this->draft($request, true));
    }

    private function stored(Request $request, bool $withPdf): RenderedDocument
    {
        return $this->preview->render(
            (int) $request->attributes->get('id'),
            self::NO_DRAFT,
            QueryValue::int($request, 'shopId', 0, 0, 2147483647) ?: null,
            QueryValue::flag($request, 'multiplePages') === true,
            $withPdf
        );
    }

    private function draft(Request $request, bool $withPdf): RenderedDocument
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_diff(array_keys($body), ['shopId', 'multiplePages', 'values', 'translation']) as $field) {
            $errors[] = ['field' => $field, 'code' => 'unknown'];
        }
        $shopId = $body['shopId'] ?? null;
        if ($shopId !== null && (!\is_int($shopId) || $shopId < 1)) {
            $errors[] = ['field' => 'shopId', 'code' => 'type'];
            $shopId = null;
        }
        $multiplePages = $body['multiplePages'] ?? false;
        if (!\is_bool($multiplePages)) {
            $errors[] = ['field' => 'multiplePages', 'code' => 'type'];
        }

        $names = DocumentTypeReader::elementNames($this->reader->stored($id));
        $values = $body['values'] ?? [];
        $checked = ['values' => [], 'elements' => []];
        if (!\is_array($values) || ($values !== [] && array_is_list($values))) {
            $errors[] = ['field' => 'values', 'code' => 'type'];
        } else {
            $checked = DocumentTypeInput::check($values, [], $names);
            foreach ($checked['errors'] as $error) {
                $errors[] = ['field' => 'values.' . $error['field'], 'code' => $error['code']];
            }
        }
        [$translation, $found] = self::translation($body['translation'] ?? [], $names);
        $errors = [...$errors, ...$found];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $this->preview->render($id, ['values' => $checked['values'], 'elements' => $checked['elements'], 'translation' => $translation], $shopId, $multiplePages === true, $withPdf);
    }

    /**
     * Texts of the shop by the names of the translation type "document-type": "<element>_Value" and "<element>_Style".
     *
     * @param list<string> $names
     *
     * @return array{0: array<string, string|null>, 1: list<array{field: string, code: string}>}
     */
    private static function translation(mixed $body, array $names): array
    {
        if (!\is_array($body) || ($body !== [] && array_is_list($body))) {
            return [[], [['field' => 'translation', 'code' => 'type']]];
        }
        $known = [];
        foreach ($names as $name) {
            $known[$name . '_Value'] = true;
            $known[$name . '_Style'] = true;
        }
        $texts = [];
        $errors = [];
        foreach ($body as $field => $text) {
            $error = match (true) {
                !isset($known[$field]) => 'unknown',
                $text !== null && !\is_string($text) => 'type',
                mb_strlen((string) $text) > DocumentTypeInput::MAX_ELEMENT => 'length',
                str_ends_with((string) $field, '_Style') && !DocumentTypeInput::isStyle((string) $text) => 'invalid',
                default => null,
            };
            if ($error !== null) {
                $errors[] = ['field' => 'translation.' . $field, 'code' => $error];
            } else {
                $texts[(string) $field] = $text !== null ? (string) $text : null;
            }
        }

        return [$texts, $errors];
    }

    private static function file(RenderedDocument $document): Response
    {
        if ($document->error !== null || $document->pdf === null) {
            throw new ProblemException(409, 'Conflict', 'The document could not be created.', 'about:blank', [], null, [
                'code' => 'template_error',
                'templateErrors' => $document->error !== null ? [$document->error->toArray()] : [],
            ]);
        }

        return OrderDocumentController::pdf($document->pdf, 'preview.pdf', false);
    }
}
