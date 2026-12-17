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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Field descriptions of free text fields (step C2c). The modules of C3 read and write the values with their
 * records; this endpoint describes the form part.
 *
 * Every signed-in user may read the descriptions, as in the Ext JS backend (AttributeData::listAction; the
 * privilege attributes/read was removed in migration 758), because every module form shows them.
 */
final class AttributeController
{
    public function __construct(
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * @return array{table: string, fields: list<array<string, mixed>>, unsupported: list<array{name: string, label: string, reason: string}>}
     */
    #[AdminRoute(path: '/attributes/{table}', methods: ['GET'], name: 'attributes.fields', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function fields(Request $request, AdminApiContext $context): array
    {
        $table = (string) $request->attributes->get('table');
        if (!$this->attributeForm->isAttributeTable($table)) {
            throw ProblemException::notFound('No table with free text fields has this name.');
        }

        return ['table' => $table] + $this->attributeForm->describe($table, $context->getIdentity()->locale ?? null);
    }
}
