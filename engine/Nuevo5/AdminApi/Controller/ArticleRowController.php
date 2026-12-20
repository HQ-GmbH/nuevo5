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

use Nuevo5\AdminApi\Article\ArticleRowEditor;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Row editing of the article overview (step C3c13, docs/BACKEND-ARCHITEKTUR.md): PUT /articles/rows/{id} saves the
 * changed values of one row (variant) of GET /articles and answers with the row as the list shows it, with all free
 * text fields that can be columns. Checking and saving: {@see ArticleRowEditor}.
 *
 * Privileges as in the Ext JS module: the action saveSingleEntity needs "articlelist" / "editSingleArticle" (route),
 * and the list only offered its row editor to roles with "article" / "save", which editSingleArticle requires
 * (migration 1632); here the server checks both.
 */
final class ArticleRowController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly ArticleRowEditor $editor,
        private readonly ArticleController $articles,
    ) {
    }

    /**
     * @return array{row: array<string, mixed>|null, saved: bool, warnings: list<array{customerGroupKey: string, from: int, previousFrom: int, code: string}>}
     */
    #[AdminRoute(path: '/articles/rows/{id}', methods: ['PUT'], name: 'articles.rows.update', acl: 'articlelist:editSingleArticle', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        if (!$context->isAllowed('article', 'save')) {
            throw ProblemException::forbidden('Changing articles needs the privilege article/save.');
        }
        $id = (int) $request->attributes->get('id');
        $result = $this->editor->save($id, JsonBody::decode($request));

        return ['row' => $this->articles->row($id), 'saved' => $result['saved'], 'warnings' => $result['warnings']];
    }
}
