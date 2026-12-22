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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Plugin\PluginPackageInspector;
use Nuevo5\AdminApi\Plugin\PluginUploads;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Upload of a plugin as ZIP file in two steps: check, then put the files in place (docs/backend/plugin-management.md).
 *
 * An uploaded plugin runs with all rights of the shop. That is why every step that writes needs the privilege
 * pluginmanager/upload and the own password, and config.php can switch the upload off ("plugin_management.upload").
 *
 * @phpstan-import-type Package from PluginPackageInspector
 */
final class PluginUploadController
{
    private const ID = ['id' => PluginUploads::ID];

    public function __construct(private readonly PluginUploads $uploads, private readonly PasswordConfirmation $passwordConfirmation)
    {
    }

    /**
     * @return array{enabled: bool, maxBytes: int}
     */
    #[AdminRoute(path: '/plugin-uploads', methods: ['GET'], name: 'plugin_uploads.info', acl: 'pluginmanager:read')]
    public function info(Request $request, AdminApiContext $context): array
    {
        return ['enabled' => $this->uploads->isEnabled(), 'maxBytes' => (int) UploadedFile::getMaxFilesize()];
    }

    #[AdminRoute(path: '/plugin-uploads', methods: ['POST'], name: 'plugin_uploads.create', acl: 'pluginmanager:upload')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $this->guard($context);
        $file = $request->files->get('plugin');
        if (!$file instanceof UploadedFile) {
            // PHP drops the whole body above post_max_size
            if ((int) $request->headers->get('Content-Length', '0') > (int) UploadedFile::getMaxFilesize()) {
                throw self::tooLarge();
            }
            throw ProblemException::badRequest('Send the ZIP file of the plugin as multipart/form-data in the field "plugin".');
        }
        if (!$file->isValid()) {
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw self::tooLarge();
            }
            throw ProblemException::badRequest('The upload failed.');
        }
        if (strtolower($file->getClientOriginalExtension()) !== 'zip') {
            throw new ProblemException(422, 'Unprocessable Content', 'Only ZIP files are accepted.', extensions: ['code' => 'not_zip']);
        }

        return ResponseFactory::json(self::present($this->uploads->create($file->getPathname(), self::userId($context))), 201);
    }

    /**
     * Body: "source", "plugin", "version" as in "packages" of GET /plugins/{name}/details.
     */
    #[AdminRoute(path: '/plugin-uploads/source', methods: ['POST'], name: 'plugin_uploads.source', acl: 'pluginmanager:upload')]
    public function source(Request $request, AdminApiContext $context): Response
    {
        $this->guard($context);
        $body = JsonBody::decode($request);
        $name = JsonBody::string($body, 'plugin', 100);
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $name) !== 1) {
            throw ProblemException::invalidFields([['field' => 'plugin', 'code' => 'invalid']]);
        }

        return ResponseFactory::json(self::present($this->uploads->createFromSource(
            JsonBody::string($body, 'source', 100),
            $name,
            JsonBody::string($body, 'version', 100),
            self::userId($context)
        )), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugin-uploads/{id}', methods: ['GET'], name: 'plugin_uploads.read', acl: 'pluginmanager:upload', requirements: self::ID)]
    public function read(Request $request, AdminApiContext $context): array
    {
        $id = (string) $request->attributes->get('id');

        return self::present(['id' => $id, 'package' => $this->uploads->read($id, self::userId($context)) ?? throw ProblemException::notFound()]);
    }

    #[AdminRoute(path: '/plugin-uploads/{id}', methods: ['DELETE'], name: 'plugin_uploads.delete', acl: 'pluginmanager:upload', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->uploads->delete((string) $request->attributes->get('id'), self::userId($context))) {
            throw ProblemException::notFound();
        }

        return ResponseFactory::noContent();
    }

    /**
     * Body: "force" to accept the warnings of the checks.
     *
     * @return array{plugin: string, installed: bool, active: bool, replaced: bool}
     */
    #[AdminRoute(path: '/plugin-uploads/{id}/apply', methods: ['POST'], name: 'plugin_uploads.apply', acl: 'pluginmanager:upload', requirements: self::ID)]
    public function apply(Request $request, AdminApiContext $context): array
    {
        $this->guard($context);
        $body = $request->getContent() === '' ? [] : JsonBody::decode($request);
        $package = $this->uploads->apply((string) $request->attributes->get('id'), self::userId($context), ($body['force'] ?? false) === true)
            ?? throw ProblemException::notFound();

        return ['plugin' => $package['name'], 'installed' => $package['installed'], 'active' => $package['active'], 'replaced' => $package['exists']];
    }

    private function guard(AdminApiContext $context): void
    {
        if (!$this->uploads->isEnabled()) {
            throw new ProblemException(403, 'Forbidden', 'The upload of plugins is switched off in config.php ("plugin_management").', extensions: ['code' => 'upload_disabled']);
        }
        $this->passwordConfirmation->require($context);
    }

    /**
     * @param array{id: string, package: Package} $upload
     *
     * @return array<string, mixed>
     */
    private static function present(array $upload): array
    {
        $package = $upload['package'];

        return [
            'id' => $upload['id'],
            'plugin' => $package['name'],
            'label' => $package['label'],
            'format' => $package['format'],
            'version' => $package['version'],
            'author' => $package['author'],
            'files' => $package['files'],
            'exists' => $package['exists'],
            'installed' => $package['installed'],
            'active' => $package['active'],
            'installedVersion' => $package['installedVersion'],
            'result' => PluginPackageInspector::level($package),
            'checks' => $package['checks'],
        ];
    }

    private static function userId(AdminApiContext $context): int
    {
        return (int) ($context->getIdentity()->id ?? 0);
    }

    private static function tooLarge(): ProblemException
    {
        return new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).', extensions: ['code' => 'size']);
    }
}
