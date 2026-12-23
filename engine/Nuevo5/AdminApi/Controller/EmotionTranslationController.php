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
use Nuevo5\AdminApi\Emotion\ElementTranslations;
use Nuevo5\AdminApi\Emotion\EmotionInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Translations of the elements of a shopping world (docs/admin-api/emotions.md). Those of its name and SEO texts are at
 * /v1/translations/emotion.
 */
final class EmotionTranslationController
{
    private const PATH = '/emotions/{id}/elements/{elementId}/translations/{shopId}';
    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'elementId' => '[1-9][0-9]{0,9}', 'shopId' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly ElementTranslations $translations)
    {
    }

    /**
     * Each field with the original and the text of the fallback shop.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: self::PATH, methods: ['GET'], name: 'emotions.element_translation', acl: 'emotion:read', requirements: self::IDS)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->translations->read(...self::ids($request), context: $context);
    }

    /**
     * Fields that are not sent stay; null removes the translation of a field. "changed" of the last read is required,
     * "force" saves in spite of a change.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: self::PATH, methods: ['PUT'], name: 'emotions.element_translation.update', acl: 'emotion:update', requirements: self::IDS)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $ids = self::ids($request);
        $this->translations->save(...$ids, body: JsonBody::decode($request, EmotionInput::MAX_BYTES), context: $context);

        return $this->translations->read(...$ids, context: $context);
    }

    /**
     * @return array{emotionId: int, elementId: int, shopId: int}
     */
    private static function ids(Request $request): array
    {
        return [
            'emotionId' => (int) $request->attributes->get('id'),
            'elementId' => (int) $request->attributes->get('elementId'),
            'shopId' => (int) $request->attributes->get('shopId'),
        ];
    }
}
