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
use Nuevo5\AdminApi\Emotion\AutofillPreview;
use Nuevo5\AdminApi\Emotion\AutofillPreviewInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Symfony\Component\HttpFoundation\Request;

/**
 * Free areas of a shopping world filled with articles, before saving (docs/backend/emotion-autofill.md).
 */
final class EmotionAutofillController
{
    public function __construct(private readonly AutofillPreview $preview)
    {
    }

    /**
     * Stores nothing. The articles of a product stream also need the privilege to read product streams.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/emotions/autofill/preview', methods: ['POST'], name: 'emotions.autofill.preview', acl: 'emotion:read')]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $input = AutofillPreviewInput::fromBody(JsonBody::decode($request));
        if ($input->namesStream()) {
            RegisteredRights::assert($context, [['productstream', 'read']]);
        }

        return $this->preview->calculate($input);
    }
}
