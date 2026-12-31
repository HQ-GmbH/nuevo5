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

use Closure;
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
use Nuevo5\PluginMigration\Report\ScanReport;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use RuntimeException;
use Throwable;

/**
 * Uploads of the plugin migration in the backend (step M1c, docs/BACKEND-ARCHITEKTUR.md). Every upload gets its own
 * work directory below the base directory (in a shop: var/plugin-migration/jobs/) with
 *
 *  - meta.json:          owner, times, consent
 *  - report.json:        report of the uploaded plugin
 *  - scan.json:          the same for the fixers
 *  - source/:            the extracted archive (read only, never executed or included)
 *  - adapted/:           the adapted copy, after apply()
 *  - report-after.json:  report of the adapted copy
 *  - adapted.zip:        the adapted copy for the plugin manager
 *  - prepared.json:      instead of meta.json until the plugin is checked
 *  - work/:              the next adapted copy while apply() runs
 *
 * TestShopInstaller copies the adapted copy into the shop and installs it.
 *
 * Uploads belong to one backend user and are removed after LIFETIME_SECONDS.
 */
final class MigrationJobs
{
    public const LIFETIME_SECONDS = 86400;
    public const MAX_JOBS_PER_USER = 10;

    /**
     * Owner of an upload that is extracted, but not checked yet
     */
    private const PREPARED = 'prepared.json';

    /**
     * Result of the check for the fixers (ScanReport::toState())
     */
    private const SCAN = 'scan.json';

    /**
     * Where apply() builds the copy until it is complete
     */
    private const WORK = 'work';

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
        $id = $this->prepare($zipFile, $userId, $now);
        try {
            return $this->check($id);
        } catch (Throwable $exception) {
            $this->discard($id);
            throw $exception;
        }
    }

    /**
     * Extracts an uploaded archive; check() makes an upload of it. Until then it counts for the limit of the user, but is
     * neither listed nor found.
     *
     * @throws MigrationJobException if the user has too many uploads or the archive is not acceptable
     *
     * @return string id of the later upload
     */
    public function prepare(string $zipFile, int $userId, ?DateTimeImmutable $now = null): string
    {
        $now ??= new DateTimeImmutable();
        $this->removeExpired($now);
        $prepared = array_filter($this->ids(), fn (string $id): bool => ($this->prepared($id)['userId'] ?? null) === $userId);
        if (\count($this->list($userId, $now)) + \count($prepared) >= self::MAX_JOBS_PER_USER) {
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
                PluginInfoReader::findRoot($directory . '/source');
            } catch (Throwable $exception) {
                throw new MigrationJobException(MigrationJobException::INVALID_ARCHIVE, $exception->getMessage(), $exception);
            }
            self::writeJson($directory . '/' . self::PREPARED, ['userId' => $userId, 'createdAt' => $now->format(\DATE_ATOM)]);

            return basename($directory);
        } catch (Throwable $exception) {
            $this->workspace->remove($directory);
            throw $exception instanceof WriteException ? self::notWritable($exception) : $exception;
        }
    }

    /**
     * Checks a prepared upload. Without an effect if it ends early: it can be repeated until it is done.
     *
     * @param (Closure(float): void)|null $progress called again and again with the finished part (0 to 1); an exception
     *                                              it throws ends the check
     *
     * @throws MigrationJobException if the files are gone or the report cannot be written
     */
    public function check(string $id, ?Closure $progress = null): MigrationJob
    {
        $prepared = $this->prepared($id);
        if ($prepared === null) {
            throw self::expired();
        }
        $directory = $this->path($id);
        $report = $this->scanner()->scan($directory . '/source', $progress);
        $job = new MigrationJob(
            $id,
            $prepared['userId'],
            $prepared['createdAt'],
            $report->toArray(),
            $report->plugin->requiresConsent(),
            ConsentRequest::template($report->plugin),
        );
        try {
            self::writeJson($directory . '/' . self::SCAN, $report->toState());
            self::writeJson($directory . '/report.json', $job->report);
            $this->save($job);
        } catch (WriteException $exception) {
            throw self::notWritable($exception);
        }
        unlink($directory . '/' . self::PREPARED);

        return $job;
    }

    /**
     * Removes an upload whose check ended early.
     */
    public function discard(string $id): void
    {
        if (is_dir($this->path($id))) {
            $this->workspace->remove($this->path($id));
        }
    }

    /**
     * Removes what an apply() left whose process ended; the copy created before stays.
     */
    public function discardWork(string $id): void
    {
        if (is_dir($this->path($id) . '/' . self::WORK)) {
            Workspace::removeTree($this->path($id) . '/' . self::WORK);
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

        return $this->patches($job);
    }

    /**
     * @throws MigrationJobException if the upload cannot be adapted (consent, already in the shop)
     */
    public function assertMayApply(MigrationJob $job): void
    {
        self::assertMayAdapt($job);
        if ($job->installedAt !== null) {
            throw new MigrationJobException(MigrationJobException::ALREADY_INSTALLED, 'Die angepasste Kopie wurde bereits in den Shop kopiert; für eine neue Kopie das Plugin bitte neu hochladen.');
        }
    }

    /**
     * Writes the adapted copy, checks it again and packs it as ZIP file. A copy written before is replaced once the new
     * one is complete; if this ends early, it stays.
     *
     * @param (Closure(float): void)|null $progress as in check()
     */
    public function apply(MigrationJob $job, ?DateTimeImmutable $now = null, ?Closure $progress = null): MigrationJob
    {
        $this->assertMayApply($job);
        $work = $this->path($job->id) . '/' . self::WORK;
        try {
            $this->discardWork($job->id);
            FileWriter::directory($work, 0750);
            $patches = $this->patches($job, self::part($progress, 0, 0.3));
            $written = (new PluginWriter())->write($this->pluginRoot($job), $work . '/adapted', $patches, self::part($progress, 0.3, 0.3));
            $after = $this->scanner()->scan($written, self::part($progress, 0.3, 0.95));
            self::writeJson($work . '/report-after.json', $after->toArray());
            (new PluginArchiver())->pack($written, $this->namespaceFolder($job), $work . '/adapted.zip');

            return $this->publish(new MigrationJob($job->id, $job->userId, $job->createdAt, $job->report, $job->consentRequired, $job->consentRequest, $job->consentGivenAt, $now ?? new DateTimeImmutable(), $after->toArray(), \count($patches)));
        } catch (WriteException $exception) {
            throw self::notWritable($exception);
        } finally {
            $this->discardWork($job->id);
        }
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
            $prepared = $job === null ? $this->prepared($id) : null;
            $stale = $job === null && ($prepared !== null
                ? $prepared['createdAt']->modify('+' . self::LIFETIME_SECONDS . ' seconds') <= $now
                : filemtime($directory) < $now->getTimestamp() - 3600);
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

    /**
     * @param (Closure(float): void)|null $progress
     *
     * @return list<FilePatch>
     */
    private function patches(MigrationJob $job, ?Closure $progress = null): array
    {
        $root = $this->pluginRoot($job);
        // The check has read the whole plugin already
        $state = self::readJson($this->path($job->id) . '/' . self::SCAN);
        $report = $state !== null ? ScanReport::fromState($state, (new PluginInfoReader())->read($root), RuleSet::createDefault()) : null;

        return $this->fixer()->fix($report ?? $this->scanner()->scan($root), $root, $progress);
    }

    /**
     * Puts the complete new copy in the place of the one before. If the process ends in between, the upload has no
     * adapted copy, never a mixed one.
     */
    private function publish(MigrationJob $job): MigrationJob
    {
        $directory = $this->path($job->id);
        $work = $directory . '/' . self::WORK;
        $this->save(new MigrationJob($job->id, $job->userId, $job->createdAt, $job->report, $job->consentRequired, $job->consentRequest, $job->consentGivenAt));
        FileWriter::directory($work . '/before');
        foreach (['adapted', 'adapted.zip', 'report-after.json'] as $name) {
            if (file_exists($directory . '/' . $name) && !@rename($directory . '/' . $name, $work . '/before/' . $name)) {
                throw new WriteException($directory . '/' . $name);
            }
            if (!@rename($work . '/' . $name, $directory . '/' . $name)) {
                throw new WriteException($directory . '/' . $name);
            }
        }
        $this->save($job);

        return $job;
    }

    /**
     * Progress of one part of the work within the whole.
     *
     * @param (Closure(float): void)|null $progress
     *
     * @return (Closure(float): void)|null
     */
    private static function part(?Closure $progress, float $from, float $to): ?Closure
    {
        return $progress === null ? null : static function (float $share) use ($progress, $from, $to): void {
            $progress($from + $share * ($to - $from));
        };
    }

    /**
     * @return array{userId: int, createdAt: DateTimeImmutable}|null null if the upload is not waiting for its check
     */
    private function prepared(string $id): ?array
    {
        $prepared = self::readJson($this->path($id) . '/' . self::PREPARED);
        $createdAt = self::date($prepared['createdAt'] ?? null);

        return $createdAt !== null && \is_int($prepared['userId'] ?? null) ? ['userId' => $prepared['userId'], 'createdAt' => $createdAt] : null;
    }

    private static function expired(): MigrationJobException
    {
        return new MigrationJobException(MigrationJobException::EXPIRED, 'Der Upload ist nicht mehr da; er wird nach 24 Stunden gelöscht.');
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
        FileWriter::put($temporary, json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR));
        if (!@rename($temporary, $file)) {
            throw new WriteException($file);
        }
    }
}
