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
use Nuevo5\AdminApi\Emotion\EmotionInput;
use Nuevo5\AdminApi\Emotion\EmotionPreview;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Preview of a shopping world with changes that are not saved yet (docs/backend/emotion-preview.md).
 */
final class EmotionPreviewController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly EmotionPreview $preview)
    {
    }

    /**
     * Body as when saving, without "changed". The stored shopping world stays as it is.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotions/{id}/preview', methods: ['POST'], name: 'emotions.preview', acl: 'emotion:update', requirements: self::ID)]
    public function show(Request $request, AdminApiContext $context): array
    {
        return $this->preview->show((int) $request->attributes->get('id'), JsonBody::decode($request, EmotionInput::MAX_BYTES), $request, $context);
    }

    /**
     * Also succeeds without a preview.
     */
    #[AdminRoute(path: '/emotions/{id}/preview', methods: ['DELETE'], name: 'emotions.preview.remove', acl: 'emotion:update', requirements: self::ID)]
    public function remove(Request $request, AdminApiContext $context): Response
    {
        $this->preview->remove((int) $request->attributes->get('id'));

        return ResponseFactory::noContent();
    }
}
