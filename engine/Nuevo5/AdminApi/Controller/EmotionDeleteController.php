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
use Nuevo5\AdminApi\Emotion\EmotionRemoval;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deletes shopping worlds (docs/backend/emotions.md).
 *
 * @phpstan-import-type Result from EmotionRemoval
 */
final class EmotionDeleteController
{
    private const MAX_IDS = 100;

    public function __construct(private readonly EmotionRemoval $removal)
    {
    }

    /**
     * 409 with the usages. "force" also deletes with links and replacements, never while landing pages belong to the
     * shopping world or a setting names it.
     */
    #[AdminRoute(path: '/emotions/{id}', methods: ['DELETE'], name: 'emotions.delete', acl: 'emotion:delete', requirements: ['id' => '[1-9][0-9]{0,9}'], query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->removal->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context);

        return ResponseFactory::noContent();
    }

    /**
     * @return array{results: list<Result>}
     */
    #[AdminRoute(path: '/emotions/batch-delete', methods: ['POST'], name: 'emotions.batch.delete', acl: 'emotion:delete')]
    public function batchDelete(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }

        return ['results' => $this->removal->deleteMany(JsonBody::ids($body, self::MAX_IDS), $force, $context)];
    }
}
