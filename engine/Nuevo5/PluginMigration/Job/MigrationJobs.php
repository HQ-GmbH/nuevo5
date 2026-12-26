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

namespace Nuevo5\PluginMigration\Job;

use DateTimeImmutable;
use JsonException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use Nuevo5\PluginMigration\Fix\FilePatch;
use Nuevo5\PluginMigration\Fix\PluginFixer;
use Nuevo5\PluginMigration\Migration\ConsentRequest;
use Nuevo5\PluginMigration\Migration\FileWriter;
use Nuevo5\PluginMigration\Migration\PluginArchiver;
use Nuevo5\PluginMigration\Migration\PluginWriter;
use Nuevo5\PluginMigration\Migration\Workspace;
use Nuevo5\PluginMigration\Migration\WriteException;
use Nuevo5\PluginMigration\Plugin\PluginInfoReader;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use RuntimeException;
use Throwable;

/**
 * Uploads of the plugin migration in the backend (step M1c, docs/BACKEND-ARCHITEKTUR.md). Every upload gets its own
 * work directory below the base directory (in a shop: var/plugin-migration/jobs/) with
 *
 *  - meta.json:          owner, times, consent
 *  - report.json:        report of the uploaded plugin
 *  - source/:            the extracted archive (read only, never executed or included)
 *  - adapted/:           the adapted copy, after apply()
 *  - report-after.json:  report of the adapted copy
 *  - adapted.zip:        the adapted copy for the plugin manager
 *
 * TestShopInstaller copies the adapted copy into the shop and installs it.
 *
 * Uploads belong to one backend user and are removed after LIFETIME_SECONDS.
 */
final class MigrationJobs
{
    public const LIFETIME_SECONDS = 86400;
    public const MAX_JOBS_PER_USER = 10;

    private const ID_PATTERN = '/^\d{8}-\d{6}-[0-9a-f]{16}$/';

    private readonly Workspace $workspace;

    private ?PluginScanner $scanner = null;

    private ?PluginFixer $fixer = null;

    public function __construct(
        private readonly string $directory,
        private readonly ?SafeZipExtractor $extractor = null,
    ) {
        $this->workspace = new Workspace($directory);
    }

    /**
     * @param array{directory?: string} $config the "plugin_migration" section of config.php
     */
    public static function fromConfig(array $config, string $projectDirectory): self
    {
        $directory = $config['directory'] ?? '';

        return new self(\is_string($directory) && $directory !== '' ? rtrim($directory, '/') : rtrim($projectDirectory, '/') . '/var/plugin-migration/jobs');
    }

    /**
     * Extracts and checks an uploaded archive. The archive itself is not kept.
     *
     * @throws MigrationJobException if the user has too many uploads or the archive is not acceptable
     */
    public function create(string $zipFile, int $userId, ?DateTimeImmutable $now = null): MigrationJob
    {
        $now ??= new DateTimeImmutable();
        $this->removeExpired($now);
        if (\count($this->list($userId, $now)) >= self::MAX_JOBS_PER_USER) {
            throw new MigrationJobException(MigrationJobException::TOO_MANY_JOBS, sprintf('Höchstens %d offene Uploads je Benutzer; bitte ältere löschen.', self::MAX_JOBS_PER_USER));
        }

        try {
            $directory = $this->workspace->create();
        } catch (WriteException $exception) {
            throw self::notWritable($exception);
        }
        try {
            try {
                ($this->extractor ?? new SafeZipExtractor())->extract($zipFile, $directory . '/source');
                $root = PluginInfoReader::findRoot($directory . '/source');
            } catch (Throwable $exception) {
                throw new MigrationJobException(MigrationJobException::INVALID_ARCHIVE, $exception->getMessage(), $exception);
            }
            $report = $this->scanner()->scan($root);
            $job = new MigrationJob(
                basename($directory),
                $userId,
                $now,
                $report->toArray(),
                $report->plugin->requiresConsent(),
                ConsentRequest::template($report->plugin),
            );
            self::writeJson($directory . '/report.json', $job->report);
            $this->save($job);

            return $job;
        } catch (Throwable $exception) {
            $this->workspace->remove($directory);
            throw $exception instanceof WriteException ? self::notWritable($exception) : $exception;
        }
    }

    /**
     * The upload of this user, or null (unknown, expired or of another user).
     */
    public function find(string $id, int $userId, ?DateTimeImmutable $now = null): ?MigrationJob
    {
        $job = $this->load($id);
        if ($job === null || $job->userId !== $userId || $job->expiresAt() <= ($now ?? new DateTimeImmutable())) {
            return null;
        }

        return $job;
    }

    /**
     * @return list<MigrationJob> uploads of the user, newest first
     */
    public function list(int $userId, ?DateTimeImmutable $now = null): array
    {
        $jobs = [];
        foreach ($this->ids() as $id) {
            $job = $this->find($id, $userId, $now);
            if ($job !== null) {
                $jobs[] = $job;
            }
        }
        usort($jobs, static fn (MigrationJob $a, MigrationJob $b): int => [$b->createdAt, $b->id] <=> [$a->createdAt, $a->id]);

        return $jobs;
    }

    /**
     * Records that the user confirmed the written consent of the vendor.
     */
    public function giveConsent(MigrationJob $job, ?DateTimeImmutable $now = null): MigrationJob
    {
        if ($job->consentGivenAt !== null) {
            return $job;
        }
        $job = new MigrationJob($job->id, $job->userId, $job->createdAt, $job->report, $job->consentRequired, $job->consentRequest, $now ?? new DateTimeImmutable(), $job->appliedAt, $job->reportAfter, $job->changedFiles, $job->installedAt, $job->installedName, $job->installedTo, $job->activatedAt);
        $this->save($job);

        return $job;
    }

    /**
     * The automatic changes, without writing anything.
     *
     * @return list<FilePatch>
     */
    public function changes(MigrationJob $job): array
    {
        self::assertMayAdapt($job);
        $root = $this->pluginRoot($job);

        return $this->fixer()->fix($this->scanner()->scan($root), $root);
    }

    /**
     * Writes the adapted copy, checks it again and packs it as ZIP file. A copy written before is replaced.
     */
    public function apply(MigrationJob $job, ?DateTimeImmutable $now = null): MigrationJob
    {
        self::assertMayAdapt($job);
        if ($job->installedAt !== null) {
            throw new MigrationJobException(MigrationJobException::ALREADY_INSTALLED, 'Die angepasste Kopie wurde bereits in den Shop kopiert; für eine neue Kopie das Plugin bitte neu hochladen.');
        }
        $root = $this->pluginRoot($job);
        $patches = $this->changes($job);

        try {
            if ($job->appliedAt !== null) {
                // If writing fails below, the job must not offer half a copy as the adapted one
                $this->save(new MigrationJob($job->id, $job->userId, $job->createdAt, $job->report, $job->consentRequired, $job->consentRequest, $job->consentGivenAt));
            }

            return $this->writeAdaptedCopy($job, $root, $patches, $now ?? new DateTimeImmutable());
        } catch (WriteException $exception) {
            throw self::notWritable($exception);
        }
    }

    /**
     * @param list<FilePatch> $patches
     */
    private function writeAdaptedCopy(MigrationJob $job, string $root, array $patches, DateTimeImmutable $now): MigrationJob
    {
        $directory = $this->path($job->id);
        foreach (['adapted.zip', 'report-after.json'] as $file) {
            if (is_file($directory . '/' . $file)) {
                unlink($directory . '/' . $file);
            }
        }
        if (is_dir($directory . '/adapted')) {
            Workspace::removeTree($directory . '/adapted');
        }
        $written = (new PluginWriter())->write($root, $directory . '/adapted', $patches);
        $after = $this->scanner()->scan($written);
        self::writeJson($directory . '/report-after.json', $after->toArray());

        (new PluginArchiver())->pack($written, $this->namespaceFolder($job), $directory . '/adapted.zip');

        $job = new MigrationJob($job->id, $job->userId, $job->createdAt, $job->report, $job->consentRequired, $job->consentRequest, $job->consentGivenAt, $now, $after->toArray(), \count($patches));
        $this->save($job);

        return $job;
    }

    /**
     * Path of the adapted plugin as ZIP file.
     *
     * @throws MigrationJobException if apply() did not run yet
     */
    public function archive(MigrationJob $job): string
    {
        $file = $this->path($job->id) . '/adapted.zip';
        if ($job->appliedAt === null || !is_file($file)) {
            throw new MigrationJobException(MigrationJobException::NOT_APPLIED, 'Das angepasste Plugin wurde noch nicht erstellt.');
        }

        return $file;
    }

    /**
     * The adapted plugin directory, its name and the namespace folder of a legacy plugin ("Frontend", "Backend",
     * "Core" or "").
     *
     * @throws MigrationJobException if apply() did not run yet
     *
     * @return array{directory: string, name: string, namespace: string, format: string}
     */
    public function adaptedPlugin(MigrationJob $job): array
    {
        $directories = $job->appliedAt === null ? false : glob($this->path($job->id) . '/adapted/*', \GLOB_ONLYDIR);
        if ($directories === false || \count($directories) !== 1 || is_link($directories[0])) {
            throw new MigrationJobException(MigrationJobException::NOT_APPLIED, 'Das angepasste Plugin wurde noch nicht erstellt.');
        }
        $format = $job->reportAfter['plugin']['format'] ?? $job->report['plugin']['format'] ?? '';

        return [
            'directory' => $directories[0],
            'name' => basename($directories[0]),
            'namespace' => $this->namespaceFolder($job),
            'format' => \is_string($format) ? $format : '',
        ];
    }

    /**
     * Records that the adapted copy was copied into the shop.
     */
    public function markInstalled(MigrationJob $job, string $name, string $installedTo, ?DateTimeImmutable $now = null): MigrationJob
    {
        $job = new MigrationJob($job->id, $job->userId, $job->createdAt, $job->report, $job->consentRequired, $job->consentRequest, $job->consentGivenAt, $job->appliedAt, $job->reportAfter, $job->changedFiles, $now ?? new DateTimeImmutable(), $name, $installedTo);
        $this->save($job);

        return $job;
    }

    /**
     * Records that the copied plugin was installed and activated.
     */
    public function markActivated(MigrationJob $job, ?DateTimeImmutable $now = null): MigrationJob
    {
        $job = new MigrationJob($job->id, $job->userId, $job->createdAt, $job->report, $job->consentRequired, $job->consentRequest, $job->consentGivenAt, $job->appliedAt, $job->reportAfter, $job->changedFiles, $job->installedAt, $job->installedName, $job->installedTo, $now ?? new DateTimeImmutable());
        $this->save($job);

        return $job;
    }

    public function delete(MigrationJob $job): void
    {
        $this->workspace->remove($this->path($job->id));
    }

    /**
     * Removes uploads older than LIFETIME_SECONDS and work directories without readable meta data.
     */
    public function removeExpired(?DateTimeImmutable $now = null): void
    {
        $now ??= new DateTimeImmutable();
        foreach ($this->ids() as $id) {
            $job = $this->load($id);
            $directory = $this->path($id);
            $stale = $job === null && filemtime($directory) < $now->getTimestamp() - 3600;
            if ($stale || ($job !== null && $job->expiresAt() <= $now)) {
                $this->workspace->remove($directory);
            }
        }
    }

    /**
     * File name for the download: plugin name with only safe characters.
     */
    public static function downloadName(MigrationJob $job): string
    {
        $name = $job->report['plugin']['name'] ?? '';
        $name = \is_string($name) ? preg_replace('/[^A-Za-z0-9_-]/', '', $name) : '';

        return ($name !== '' && $name !== null ? $name : 'plugin') . '-nuevo5.zip';
    }

    private static function notWritable(WriteException $exception): MigrationJobException
    {
        return new MigrationJobException(MigrationJobException::NOT_WRITABLE, $exception->getMessage(), $exception);
    }

    private static function assertMayAdapt(MigrationJob $job): void
    {
        if (!$job->mayAdapt()) {
            throw new MigrationJobException(MigrationJobException::CONSENT_MISSING, 'Das Plugin hat keine erkannte Open-Source-Lizenz; erst die schriftliche Zustimmung des Herstellers bestätigen.');
        }
    }

    /**
     * The namespace folder of a legacy plugin above the plugin directory (Frontend/, Backend/, Core/), else "".
     */
    private function namespaceFolder(MigrationJob $job): string
    {
        $source = realpath($this->path($job->id) . '/source');
        $parent = realpath(\dirname($this->pluginRoot($job)));
        $folder = $source !== false && $parent !== false && $parent !== $source ? str_replace(\DIRECTORY_SEPARATOR, '/', substr($parent, \strlen($source) + 1)) : '';

        return \in_array($folder, ['Frontend', 'Backend', 'Core'], true) ? $folder : '';
    }

    private function pluginRoot(MigrationJob $job): string
    {
        return PluginInfoReader::findRoot($this->path($job->id) . '/source');
    }

    /**
     * @return list<string>
     */
    private function ids(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }
        $ids = [];
        foreach (scandir($this->directory) ?: [] as $entry) {
            if (preg_match(self::ID_PATTERN, $entry) === 1 && is_dir($this->directory . '/' . $entry) && !is_link($this->directory . '/' . $entry)) {
                $ids[] = $entry;
            }
        }

        return $ids;
    }

    private function path(string $id): string
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new RuntimeException('Invalid job id.');
        }

        return $this->directory . '/' . $id;
    }

    private function load(string $id): ?MigrationJob
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }
        $directory = $this->path($id);
        $meta = self::readJson($directory . '/meta.json');
        $report = self::readJson($directory . '/report.json');
        if ($meta === null || $report === null || ($meta['id'] ?? null) !== $id || !\is_int($meta['userId'] ?? null)) {
            return null;
        }
        $createdAt = self::date($meta['createdAt'] ?? null);
        if ($createdAt === null) {
            return null;
        }

        return new MigrationJob(
            $id,
            $meta['userId'],
            $createdAt,
            $report,
            ($meta['consentRequired'] ?? true) !== false,
            \is_string($meta['consentRequest'] ?? null) ? $meta['consentRequest'] : '',
            self::date($meta['consentGivenAt'] ?? null),
            self::date($meta['appliedAt'] ?? null),
            self::readJson($directory . '/report-after.json'),
            \is_int($meta['changedFiles'] ?? null) ? $meta['changedFiles'] : 0,
            self::date($meta['installedAt'] ?? null),
            \is_string($meta['installedName'] ?? null) ? $meta['installedName'] : null,
            \is_string($meta['installedTo'] ?? null) ? $meta['installedTo'] : null,
            self::date($meta['activatedAt'] ?? null),
        );
    }

    private function save(MigrationJob $job): void
    {
        self::writeJson($this->path($job->id) . '/meta.json', $job->toMeta());
    }

    private function scanner(): PluginScanner
    {
        return $this->scanner ??= PluginScanner::createDefault();
    }

    private function fixer(): PluginFixer
    {
        return $this->fixer ??= PluginFixer::createDefault();
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!\is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat(DATE_ATOM, $value);

        return $date !== false ? $date : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function readJson(string $file): ?array
    {
        if (!is_file($file) || is_link($file)) {
            return null;
        }
        try {
            $data = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return \is_array($data) ? $data : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function writeJson(string $file, array $data): void
    {
        $temporary = $file . '.tmp';
        FileWriter::put($temporary, json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR));
        if (!@rename($temporary, $file)) {
            throw new WriteException($file);
        }
    }
}
