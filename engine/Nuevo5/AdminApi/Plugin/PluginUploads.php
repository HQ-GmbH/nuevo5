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

namespace Nuevo5\AdminApi\Plugin;

use Nuevo5\AdminApi\Http\ArchiveProblem;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Plugin\Extension\PluginPackageSource;
use Nuevo5\Components\Filesystem\DirectorySwap;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use Nuevo5\PluginMigration\Migration\Workspace;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Uploaded packages between the check and the decision of the user: every upload has its own work directory outside of
 * the plugin directories, belongs to the user who sent it and is removed after an hour.
 *
 * @phpstan-import-type Package from PluginPackageInspector
 */
final class PluginUploads
{
    public const ID = '[0-9]{8}-[0-9]{6}-[0-9a-f]{16}';

    private const SECONDS = 3600;

    /**
     * @param iterable<PluginPackageSource> $packageSources tag "nuevo5.plugin_package_source"
     */
    public function __construct(
        private readonly PluginPackageInspector $inspector,
        private readonly PluginDirectories $directories,
        private readonly PluginRecords $records,
        private readonly PluginActions $actions,
        private readonly iterable $packageSources,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
        private readonly ?PluginLoadCheck $loadCheck = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Unpacks and checks a ZIP file. Nothing of it reaches the plugin directories yet.
     *
     * @return array{id: string, package: Package}
     */
    public function create(string $zipFile, int $userId): array
    {
        $this->removeOld();
        $workspace = $this->workspace();
        $directory = $workspace->create();
        try {
            (new SafeZipExtractor())->extract($zipFile, $directory . '/files');
            DirectorySwap::makeReadable($directory . '/files');
            $package = $this->inspector->inspect($directory . '/files');
            file_put_contents($directory . '/upload.json', json_encode(['userId' => $userId], JSON_THROW_ON_ERROR));
        } catch (Throwable $exception) {
            $workspace->remove($directory);
            throw match (true) {
                $exception instanceof ExtractionException => ArchiveProblem::from($exception),
                $exception instanceof PluginPackageException => self::refused($exception->reason, $exception->getMessage()),
                default => $exception,
            };
        }

        return ['id' => basename($directory), 'package' => $package];
    }

    /**
     * @return array{id: string, package: Package}
     */
    public function createFromSource(string $sourceId, string $name, string $version, int $userId): array
    {
        foreach ($this->packageSources as $source) {
            if ($source->id() !== $sourceId) {
                continue;
            }
            $file = tempnam(sys_get_temp_dir(), 'nuevo5-plugin-');
            if ($file === false) {
                throw new RuntimeException('Cannot create a temporary file.');
            }
            try {
                try {
                    $source->fetch($name, $version, $file);
                } catch (Throwable $exception) {
                    $this->logger->error('A package source failed.', ['source' => $source::class, 'plugin' => $name, 'exception' => $exception]);
                    throw new ProblemException(502, 'Bad Gateway', 'The package source did not deliver the package.', extensions: ['code' => 'source_failed']);
                }
                $upload = $this->create($file, $userId);
            } finally {
                @unlink($file);
            }
            if ($upload['package']['name'] !== $name) {
                $this->delete($upload['id'], $userId);
                throw self::refused('other_plugin', 'The package source delivered another plugin.');
            }

            return $upload;
        }

        throw ProblemException::notFound();
    }

    /**
     * Checks the package again, because the shop may have changed since the upload.
     *
     * @return Package|null null: no such upload of this user
     */
    public function read(string $id, int $userId): ?array
    {
        $directory = $this->find($id, $userId);

        return $directory !== null ? $this->inspector->inspect($directory . '/files') : null;
    }

    public function delete(string $id, int $userId): bool
    {
        $directory = $this->find($id, $userId);
        if ($directory === null) {
            return false;
        }
        $this->workspace()->remove($directory);

        return true;
    }

    /**
     * Puts the files into the plugin directory. The plugin is neither installed nor updated by that.
     *
     * @return Package|null null: no such upload of this user
     */
    public function apply(string $id, int $userId, bool $force): ?array
    {
        $directory = $this->find($id, $userId);
        if ($directory === null) {
            return null;
        }

        $package = $this->actions->guard(null, function () use ($directory, $force): array {
            $package = $this->inspector->inspect($directory . '/files');
            $level = PluginPackageInspector::level($package);
            if ($level === 'error') {
                throw self::refused('checks_failed', 'The package did not pass the checks.', $package['checks']);
            }
            if ($level === 'warning' && !$force) {
                throw new ProblemException(409, 'Conflict', 'The checks found something to confirm. Repeat the request with "force": true.', extensions: ['code' => 'warnings', 'checks' => $package['checks']]);
            }
            if ($package['format'] === 'plugin') {
                try {
                    $this->loadCheck?->assertFilesLoad($package['name'], $directory . '/files/' . $package['directory'], $package['active']);
                } catch (PluginLoadException $exception) {
                    throw PluginActions::loadFailed($package['name'], $exception);
                }
            }
            $this->directories->replace($directory . '/files/' . $package['directory'], $package['namespace'], $package['source'], $package['name'], $this->records->find($package['name'])['version'] ?? null);
            $this->records->forgetUpdate($package['name']);

            return $package;
        });
        $this->workspace()->remove($directory);

        return $package;
    }

    /**
     * @param list<array{code: string, level: string, detail: string|null}> $checks
     */
    private static function refused(string $code, string $detail, array $checks = []): ProblemException
    {
        return new ProblemException(422, 'Unprocessable Content', $detail, extensions: ['code' => $code] + ($checks !== [] ? ['checks' => $checks] : []));
    }

    private function find(string $id, int $userId): ?string
    {
        if (preg_match('/^' . self::ID . '$/D', $id) !== 1) {
            return null;
        }
        $directory = $this->base() . '/' . $id;
        $file = $directory . '/upload.json';
        $data = is_file($file) && !is_link($directory) ? json_decode((string) file_get_contents($file), true) : null;

        return \is_array($data) && ($data['userId'] ?? null) === $userId && filemtime($file) > time() - self::SECONDS ? $directory : null;
    }

    private function removeOld(): void
    {
        foreach (glob($this->base() . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (preg_match('/^' . self::ID . '$/D', basename($directory)) === 1 && !is_link($directory) && filemtime($directory) < time() - self::SECONDS) {
                try {
                    $this->workspace()->remove($directory);
                } catch (Throwable $exception) {
                    $this->logger->warning('An old upload could not be removed.', ['exception' => $exception::class]);
                }
            }
        }
    }

    private function base(): string
    {
        return $this->directories->workDirectory() . '/uploads';
    }

    private function workspace(): Workspace
    {
        return new Workspace($this->base());
    }
}
