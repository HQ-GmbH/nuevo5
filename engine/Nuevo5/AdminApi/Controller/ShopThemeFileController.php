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
use Nuevo5\AdminApi\Form\UploadContentType;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\AdminApi\Theme\ThemeCatalog;
use Nuevo5\AdminApi\Theme\ThemeFileManager;
use Nuevo5\AdminApi\Theme\ThemeProblem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates, uploads and deletes themes (docs/admin-api/shop-themes.md). Themes contain PHP code, so every action needs
 * the own password again.
 */
final class ShopThemeFileController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly PasswordConfirmation $passwords,
        private readonly ThemeFileManager $files,
        private readonly ThemeCatalog $catalog,
    ) {
    }

    /**
     * {"key": "MyTheme", "name": "My theme", "description": "", "author": "", "license": "", "parentId": 3}
     */
    #[AdminRoute(path: '/shop-themes', methods: ['POST'], name: 'shop_themes.create', acl: 'theme:createTheme')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $this->passwords->require($context);
        $id = $this->files->create(JsonBody::decode($request));

        return ResponseFactory::json($this->catalog->theme($id), Response::HTTP_CREATED);
    }

    /**
     * multipart/form-data with the ZIP file in the field "file"; "replace" = 1 replaces the files of an own theme.
     */
    #[AdminRoute(path: '/shop-themes/uploads', methods: ['POST'], name: 'shop_themes.upload', acl: 'theme:uploadTheme')]
    public function upload(Request $request, AdminApiContext $context): Response
    {
        $this->passwords->require($context);
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send the ZIP file as multipart/form-data in the field "file".');
        }
        if (!$file->isValid()) {
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).', extensions: ['code' => 'size']);
            }
            throw ProblemException::badRequest('The upload failed.');
        }
        if (strtolower($file->getClientOriginalExtension()) !== 'zip' || UploadContentType::check($file->getPathname(), 'zip', false) !== null) {
            throw ThemeProblem::unprocessable('no_zip', 'The file is no ZIP file.');
        }
        $result = $this->files->upload($file->getPathname(), $request->request->get('replace') === '1');
        $id = $result['id'];
        unset($result['id']);

        return ResponseFactory::json(['theme' => $this->catalog->theme($id)] + $result, $result['replaced'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    #[AdminRoute(path: '/shop-themes/{id}', methods: ['DELETE'], name: 'shop_themes.delete', acl: 'theme:createTheme', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->passwords->require($context);
        $this->files->delete((int) $request->attributes->get('id'));

        return ResponseFactory::noContent();
    }
}
