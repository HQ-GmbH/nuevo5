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

use Closure;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ArchiveProblem;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\PluginMigration\PluginMigrationRuns;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Job\MigrationJob;
use Nuevo5\PluginMigration\Job\MigrationJobException;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use Nuevo5\PluginMigration\Job\TestShopInstaller;
use PhpParser\ParserFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Plugin migration in the backend (step M1c, docs/BACKEND-ARCHITEKTUR.md): upload a Shopware 5 plugin as ZIP file,
 * read the report, confirm the consent of the vendor if needed, view the changes, create the adapted copy and
 * download it as ZIP file, or copy it into the shop and install it there (meant for a test shop).
 *
 * Off unless enabled in config.php ('plugin_migration' => ['enabled' => true]); then only for administrators
 * signed in with a session, never with an access token. Checking and adapting a very large plugin goes on in the
 * background ({@see PluginMigrationRuns}). The uploaded code is only read, never executed or
 * included, until an administrator activates the adapted copy in the shop.
 */
final class PluginMigrationController
{
    /**
     * Checking thousands of files, and activating a plugin that builds the theme, can take longer than a usual request.
     */
    private const SECONDS = 300;

    /**
     * @param array{enabled?: bool}               $config
     * @param (Closure(): TestShopInstaller)|null $installer
     */
    public function __construct(
        private readonly MigrationJobs $jobs,
        private readonly PluginMigrationRuns $runs,
        private readonly array $config,
        private readonly ?Closure $installer = null,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, runs: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/plugin-migration/jobs', methods: ['GET'], name: 'plugin_migration.list', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $userId = $this->guard($context);

        return ['items' => array_map(self::summary(...), $this->jobs->list($userId)), 'runs' => $this->runs->open($context)];
    }

    #[AdminRoute(path: '/plugin-migration/jobs', methods: ['POST'], name: 'plugin_migration.create', acl: AdminRoute::ACL_AUTHENTICATED)]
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
            throw ProblemException::badRequest('Only ZIP files are accepted.');
        }

        try {
            self::allowTime();
            $result = $this->runs->check($file->getPathname(), $file->getClientOriginalName(), $context);
        } catch (MigrationJobException $exception) {
            throw self::problem($exception);
        }

        return $result instanceof MigrationJob
            ? ResponseFactory::json(self::present($result), 201)
            : ResponseFactory::json(['run' => $result], 202);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugin-migration/jobs/{id}', methods: ['GET'], name: 'plugin_migration.read', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function read(Request $request, AdminApiContext $context): array
    {
        return self::present($this->job($request, $context));
    }

    #[AdminRoute(path: '/plugin-migration/jobs/{id}', methods: ['DELETE'], name: 'plugin_migration.delete', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $job = $this->job($request, $context);
        $this->runs->exclusive($job->id, function () use ($job): void {
            $this->jobs->delete($job);
        });

        return ResponseFactory::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugin-migration/jobs/{id}/consent', methods: ['POST'], name: 'plugin_migration.consent', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function consent(Request $request, AdminApiContext $context): array
    {
        $job = $this->job($request, $context);
        $body = JsonBody::decode($request);
        if (($body['confirmed'] ?? null) !== true) {
            throw ProblemException::badRequest('Confirm the written consent of the vendor with "confirmed": true.');
        }

        return self::present($this->exclusive($job, fn (MigrationJob $job): MigrationJob => $this->jobs->giveConsent($job)));
    }

    /**
     * @return array{files: list<array{file: string, rules: list<string>, diff: string}>}
     */
    #[AdminRoute(path: '/plugin-migration/jobs/{id}/changes', methods: ['GET'], name: 'plugin_migration.changes', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function changes(Request $request, AdminApiContext $context): array
    {
        $job = $this->job($request, $context);
        try {
            self::allowTime();
            $patches = $this->jobs->changes($job);
        } catch (MigrationJobException $exception) {
            throw self::problem($exception);
        }
        $files = [];
        foreach ($patches as $patch) {
            $files[] = ['file' => $patch->file, 'rules' => $patch->rules, 'diff' => mb_scrub($patch->diff(), 'UTF-8')];
        }

        return ['files' => $files];
    }

    #[AdminRoute(path: '/plugin-migration/jobs/{id}/apply', methods: ['POST'], name: 'plugin_migration.apply', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function apply(Request $request, AdminApiContext $context): Response
    {
        $job = $this->job($request, $context);
        try {
            self::allowTime();

            $result = $this->runs->apply($job, $context);
        } catch (MigrationJobException $exception) {
            throw self::problem($exception);
        }

        return $result instanceof MigrationJob
            ? ResponseFactory::json(self::present($result))
            : ResponseFactory::json(['run' => $result], 202);
    }

    /**
     * Cancels a check or an adaptation, or removes a failed one from the list.
     */
    #[AdminRoute(path: '/plugin-migration/runs/{id}', methods: ['DELETE'], name: 'plugin_migration.runs.delete', acl: AdminRoute::ACL_AUTHENTICATED, requirements: ['id' => '\d+'])]
    public function cancel(Request $request, AdminApiContext $context): Response
    {
        $this->guard($context);
        $this->runs->cancel((int) $request->attributes->get('id'), $context);

        return ResponseFactory::noContent();
    }

    /**
     * Copies the adapted copy into the shop and registers it in the plugin manager; never overwrites a plugin. A legacy
     * plugin without its folder (Frontend/, Backend/, Core/) in the archive needs {"namespace": "Frontend"} etc.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugin-migration/jobs/{id}/install', methods: ['POST'], name: 'plugin_migration.install', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function install(Request $request, AdminApiContext $context): array
    {
        $job = $this->job($request, $context);
        $namespace = null;
        if ($request->getContent() !== '') {
            $value = JsonBody::decode($request)['namespace'] ?? null;
            if ($value !== null && !\in_array($value, TestShopInstaller::NAMESPACES, true)) {
                throw ProblemException::badRequest('"namespace" must be one of Frontend, Backend, Core.');
            }
            $namespace = $value;
        }
        try {
            self::allowTime();

            return self::present($this->exclusive($job, fn (MigrationJob $job): MigrationJob => $this->installer()->install($this->jobs, $job, $namespace)));
        } catch (MigrationJobException $exception) {
            throw self::problem($exception);
        }
    }

    /**
     * Installs and activates the copied plugin (a separate request: the shop only knows a new plugin from the next
     * request on). This runs the code of the plugin.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugin-migration/jobs/{id}/activate', methods: ['POST'], name: 'plugin_migration.activate', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function activate(Request $request, AdminApiContext $context): array
    {
        $job = $this->job($request, $context);
        try {
            self::allowTime();

            return self::present($this->exclusive($job, fn (MigrationJob $job): MigrationJob => $this->installer()->activate($this->jobs, $job)));
        } catch (MigrationJobException $exception) {
            throw self::problem($exception);
        }
    }

    #[AdminRoute(path: '/plugin-migration/jobs/{id}/download', methods: ['GET'], name: 'plugin_migration.download', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function download(Request $request, AdminApiContext $context): Response
    {
        $job = $this->job($request, $context);
        try {
            $file = $this->jobs->archive($job);
        } catch (MigrationJobException $exception) {
            throw self::problem($exception);
        }
        $response = new BinaryFileResponse($file, 200, ['Content-Type' => 'application/zip'], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, MigrationJobs::downloadName($job));

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(MigrationJob $job): array
    {
        $mayAdapt = $job->mayAdapt();

        return [
            'id' => $job->id,
            'createdAt' => $job->createdAt->format(\DATE_ATOM),
            'expiresAt' => $job->expiresAt()->format(\DATE_ATOM),
            'plugin' => $job->report['plugin'] ?? null,
            'consentRequired' => $job->consentRequired,
            'consentGivenAt' => $job->consentGivenAt?->format(\DATE_ATOM),
            // The template is only shown to copy; nothing is sent
            'consentRequest' => $mayAdapt ? null : $job->consentRequest,
            // Like the console commands: the findings of a plugin without consent are not shown
            'report' => $mayAdapt ? $job->report : null,
            'applied' => $job->appliedAt === null ? null : [
                'at' => $job->appliedAt->format(\DATE_ATOM),
                'changedFiles' => $job->changedFiles,
                'report' => $job->reportAfter,
            ],
            'installed' => $job->installedAt === null ? null : [
                'at' => $job->installedAt->format(\DATE_ATOM),
                'name' => $job->installedName,
                'directory' => $job->installedTo,
                'activatedAt' => $job->activatedAt?->format(\DATE_ATOM),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(MigrationJob $job): array
    {
        $plugin = \is_array($job->report['plugin'] ?? null) ? $job->report['plugin'] : [];

        return [
            'id' => $job->id,
            'createdAt' => $job->createdAt->format(\DATE_ATOM),
            'expiresAt' => $job->expiresAt()->format(\DATE_ATOM),
            'plugin' => ['name' => $plugin['name'] ?? null, 'label' => $plugin['label'] ?? null, 'version' => $plugin['version'] ?? null],
            'consentRequired' => $job->consentRequired,
            'consentGiven' => $job->consentGivenAt !== null,
            'outcome' => $job->mayAdapt() ? ($job->report['outcome'] ?? null) : null,
            'applied' => $job->appliedAt !== null,
            'installed' => $job->installedAt !== null,
            'activated' => $job->activatedAt !== null,
        ];
    }

    /**
     * The tool is off unless enabled; then only administrators with a session may use it.
     *
     * @return int ID of the backend user
     */
    private function guard(AdminApiContext $context): int
    {
        if (($this->config['enabled'] ?? false) !== true) {
            throw ProblemException::notFound('The plugin migration is not enabled (config.php: plugin_migration.enabled).');
        }
        if ($context->getIntegrationTokenId() !== null) {
            throw ProblemException::forbidden('The plugin migration can only be used by signed-in administrators, not with an access token.');
        }
        $role = $context->getRole();
        $identity = $context->getIdentity();
        if ($role === null || (int) $role->getAdmin() !== 1 || !isset($identity->id)) {
            throw ProblemException::forbidden('The plugin migration is only available to administrators.');
        }
        if (!class_exists(ParserFactory::class)) {
            // nikic/php-parser is a runtime dependency of the core; it can still be missing in custom installations
            throw new ProblemException(503, 'Service Unavailable', 'The plugin migration needs the package nikic/php-parser, which is not installed.');
        }

        return (int) $identity->id;
    }

    private function job(Request $request, AdminApiContext $context): MigrationJob
    {
        $userId = $this->guard($context);
        $id = $request->attributes->get('id');
        $job = \is_string($id) ? $this->jobs->find($id, $userId) : null;

        return $job ?? throw self::unknown();
    }

    /**
     * Changes an upload while no run works on it, with its state of that moment.
     *
     * @param Closure(MigrationJob): MigrationJob $change
     */
    private function exclusive(MigrationJob $job, Closure $change): MigrationJob
    {
        return $this->runs->exclusive($job->id, fn (): MigrationJob => $change($this->jobs->find($job->id, $job->userId) ?? throw self::unknown()));
    }

    private static function unknown(): ProblemException
    {
        return ProblemException::notFound('No upload with this id (uploads are removed after 24 hours).');
    }

    private static function tooLarge(): ProblemException
    {
        return new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).', extensions: ['code' => 'size']);
    }

    private static function allowTime(): void
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(self::SECONDS);
        }
    }

    private function installer(): TestShopInstaller
    {
        if ($this->installer === null) {
            throw new ProblemException(503, 'Service Unavailable', 'Installing in the shop is not available.');
        }

        return ($this->installer)();
    }

    private static function problem(MigrationJobException $exception): ProblemException
    {
        $previous = $exception->getPrevious();
        if ($previous instanceof ExtractionException) {
            return ArchiveProblem::from($previous);
        }

        return match ($exception->reason) {
            MigrationJobException::TOO_MANY_JOBS,
            MigrationJobException::CONSENT_MISSING,
            MigrationJobException::NOT_APPLIED,
            MigrationJobException::PLUGIN_EXISTS,
            MigrationJobException::ALREADY_INSTALLED,
            MigrationJobException::NOT_INSTALLED => new ProblemException(409, 'Conflict', $exception->getMessage(), extensions: ['code' => $exception->reason]),
            default => new ProblemException(422, 'Unprocessable Content', $exception->getMessage(), extensions: ['code' => $exception->reason, 'reason' => $exception->subject]),
        };
    }
}
