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

namespace Nuevo5\AdminApi\Theme;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use FilesystemIterator;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Generator;
use Shopware\Components\Theme\Installer;
use Shopware\Components\Theme\PathResolver;
use Shopware\Models\Shop\Template;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * Themes as files: read them in again, create, upload, delete.
 *
 * A theme contains PHP code. New files are first put into a directory of their own next to the themes and then moved.
 * If anything fails afterwards, even with a fatal error in the new theme, the files used before are put back.
 */
class ThemeFileManager
{
    private const LOCK = 'nuevo5_theme_files';
    private const LOCK_SECONDS = 10;

    /**
     * Work directories in themes/Frontend; without a Theme.php of their own they are no theme for the installer
     */
    private const WORK_PREFIX = '.nuevo5-work-';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Installer $installer,
        private readonly Generator $generator,
        private readonly PathResolver $paths,
        private readonly Filesystem $filesystem,
        private readonly ThemeCatalog $catalog,
        private readonly ThemeArchive $archive,
        private readonly ThemeChange $change,
        private readonly LoggerInterface $logger,
        private readonly string $rootDirectory,
        private readonly bool $codeUpload,
    ) {
    }

    /**
     * Whether themes can be created and uploaded; "disabled" by config.php, "not_writable" for the web server.
     */
    public function blocked(): ?string
    {
        return match (true) {
            !$this->codeUpload => 'disabled',
            !is_writable($this->paths->getFrontendThemeDirectory()) => 'not_writable',
            default => null,
        };
    }

    /**
     * Reads the theme directories in: new themes, changed settings and texts, removed themes.
     */
    public function refresh(): void
    {
        $this->locked(function (): void {
            $this->change->run(function (): array {
                $this->synchronize();

                return [];
            }, false);
        });
    }

    /**
     * Empty theme that extends another one.
     *
     * @param array<string, mixed> $body
     *
     * @return int id of the theme
     */
    public function create(array $body): int
    {
        $this->assertPossible();
        $fields = new BodyFields($body, ['key', 'name', 'description', 'author', 'license', 'parentId']);
        $data = [
            'template' => ucfirst($fields->text('key', 100)),
            'name' => $fields->text('name', 255),
            'description' => $fields->optionalText('description', 255),
            'author' => $fields->optionalText('author', 255),
            'license' => $fields->optionalText('license', 255),
        ];
        if ($data['template'] !== '' && preg_match(ThemeArchive::KEY, $data['template']) !== 1) {
            $fields->error('key', 'theme_key');
        }
        foreach (['name', 'description', 'author', 'license'] as $name) {
            if (preg_match('/[\x00-\x1F\x7F]/', $data[$name]) === 1) {
                $fields->error($name, 'format');
            }
        }
        $parentId = $fields->id('parentId', true);
        $fields->assertValid();
        \assert($parentId !== null);
        $parent = $this->catalog->usable($parentId);

        return $this->locked(function () use ($data, $parent): int {
            $key = $data['template'];
            if ($this->existing($key) !== null) {
                throw ProblemException::invalidFields([['field' => 'key', 'code' => 'theme_taken']]);
            }
            $target = $this->target($key);
            $this->guarded(
                function () use ($data, $parent): void {
                    $this->change->run(function () use ($data, $parent): array {
                        $this->generator->generateTheme($data, $parent);
                        $this->synchronize();

                        return [];
                    }, false);
                },
                fn () => $this->filesystem->remove($target)
            );

            return $this->id($key);
        });
    }

    /**
     * Installs the theme of a ZIP file or replaces the files of an own theme; its settings are kept.
     *
     * @return array{id: int, replaced: bool, compiledShopIds: list<int>, cachesCleared: bool}
     */
    public function upload(string $zipFile, bool $replace): array
    {
        $this->assertPossible();

        return $this->locked(function () use ($zipFile, $replace): array {
            $package = $this->archive->inspect($zipFile);
            $key = $package->key;
            $this->assertParent($package);
            $existing = $this->existing($key);
            if ($existing !== null && (!$replace || !$existing['replaceable'])) {
                throw ThemeProblem::conflict('theme_exists', 'A theme with this name exists already.', ['theme' => $existing['key'], 'replaceable' => $existing['replaceable']]);
            }

            $target = $this->target($key);
            $work = $this->paths->getFrontendThemeDirectory() . '/' . self::WORK_PREFIX . bin2hex(random_bytes(8));
            $old = $work . '/old';
            try {
                $this->filesystem->mkdir($work);
                $this->archive->extract($zipFile, $work . '/new');
                self::makeReadable($work . '/new/' . $key);
                $result = $this->guarded(
                    fn (): array => $this->change->run(function () use ($key, $work, $old, $target, $existing): array {
                        if ($existing !== null) {
                            $this->filesystem->rename($target, $old);
                        }
                        $this->filesystem->rename($work . '/new/' . $key, $target);
                        self::forgetCompiled($target);
                        $this->synchronize();

                        return $this->catalog->shopsShowing($this->id($key));
                    }, $existing !== null),
                    function () use ($target, $old, $work, $key, $existing): void {
                        // Before the first step the theme used until now is still in place
                        if ($existing === null || is_dir($old)) {
                            if (!is_dir($work . '/new/' . $key)) {
                                $this->filesystem->remove($target);
                            }
                            if ($existing !== null) {
                                $this->filesystem->rename($old, $target);
                                self::forgetCompiled($target);
                            }
                        }
                        $this->filesystem->remove($work);
                        if ($existing !== null) {
                            // Visitors may have opened pages with the new templates in the meantime
                            $this->change->clearCaches();
                        }
                    }
                );
            } finally {
                $this->removeWork($work);
            }

            return ['id' => $this->id($key), 'replaced' => $existing !== null] + $result;
        });
    }

    /**
     * Deletes an own theme that nothing uses: files, settings of all shops, entry.
     */
    public function delete(int $id): void
    {
        $this->locked(function () use ($id): void {
            // Everything that belongs to the theme goes with it, so it must be read from the database
            $this->models->clear();
            $template = $this->catalog->template($id);
            $key = (string) $template->getTemplate();
            if (ThemeCatalog::isBundled($key)) {
                throw ThemeProblem::conflict('bundled_theme', 'This theme is part of nuevo5 and cannot be deleted.');
            }
            if ($template->getPlugin() !== null) {
                throw ThemeProblem::conflict('plugin_theme', 'This theme belongs to a plugin. It disappears when the plugin is uninstalled.');
            }
            $target = $this->target($key);
            $present = preg_match(ThemeArchive::KEY, $key) === 1 && (is_dir($target) || is_link($target));
            if ($present && !is_writable($this->paths->getFrontendThemeDirectory())) {
                throw ThemeProblem::conflict('not_writable', 'The web server may not write to the directory of the themes.');
            }
            $work = $this->paths->getFrontendThemeDirectory() . '/' . self::WORK_PREFIX . bin2hex(random_bytes(8));
            $old = $work . '/old';
            try {
                $this->guarded(
                    fn (): array => $this->change->run(function () use ($id, $template, $present, $work, $old, $target): array {
                        $this->connection->fetchOne('SELECT id FROM s_core_templates WHERE id = ? FOR UPDATE', [$id]);
                        $this->assertUnused($id);
                        if ($present) {
                            $this->filesystem->mkdir($work);
                            $this->filesystem->rename($target, $old);
                        }
                        $this->remove($id, $template);

                        return [];
                    }, false),
                    function () use ($old, $target): void {
                        if (is_dir($old) || is_link($old)) {
                            $this->filesystem->rename($old, $target);
                        }
                    }
                );
            } finally {
                $this->removeWork($work);
            }
        });
    }

    private function assertPossible(): void
    {
        $reason = $this->blocked();
        if ($reason !== null) {
            throw ThemeProblem::conflict($reason === 'disabled' ? 'upload_disabled' : $reason, $reason === 'disabled'
                ? 'Creating and uploading themes is switched off in config.php (nuevo5_code_upload).'
                : 'The web server may not write to the directory of the themes.');
        }
    }

    private function assertParent(ThemePackage $package): void
    {
        if ($package->extends === null) {
            return;
        }
        $parent = $this->models->getRepository(Template::class)->findOneBy(['template' => $package->extends]);
        if (!$parent instanceof Template || (string) $parent->getTemplate() !== $package->extends || !$this->catalog->isAvailable($parent)) {
            throw ThemeProblem::unprocessable('theme_parent_missing', 'The theme extends a theme that is not installed.', ['theme' => $package->key, 'parent' => $package->extends]);
        }
        // A replaced theme must not extend one of its own children
        for ($ancestor = $parent; $ancestor instanceof Template; $ancestor = $ancestor->getParent()) {
            if ($ancestor->getTemplate() === $package->key) {
                throw ThemeProblem::unprocessable('theme_parent', 'The theme would extend itself.', ['theme' => $package->key]);
            }
        }
    }

    private function assertUnused(int $id): void
    {
        $uses = $this->catalog->uses()[$id] ?? [];
        $children = array_map('strval', $this->connection->fetchFirstColumn('SELECT template FROM s_core_templates WHERE parent_id = ? ORDER BY template', [$id]));
        if ($uses !== [] || $children !== []) {
            throw ThemeProblem::conflict('in_use', 'The theme is used by a shop or another theme.', ['usedBy' => $uses, 'childNames' => $children]);
        }
    }

    /**
     * A theme or directory with this name, also written differently: some file systems do not tell them apart.
     *
     * @return array{key: string, replaceable: bool}|null
     */
    private function existing(string $key): ?array
    {
        foreach (scandir($this->paths->getFrontendThemeDirectory()) ?: [] as $name) {
            if (strcasecmp($name, $key) === 0) {
                return [
                    'key' => $name,
                    'replaceable' => $name === $key && !ThemeCatalog::isBundled($key) && !is_link($this->target($key)) && $this->pluginThemes($key) === [],
                ];
            }
        }
        $names = $this->pluginThemes($key);

        return $names !== [] ? ['key' => $names[0], 'replaceable' => false] : null;
    }

    /**
     * @return list<string>
     */
    private function pluginThemes(string $key): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn('SELECT template FROM s_core_templates WHERE LOWER(template) = ? AND plugin_id IS NOT NULL', [strtolower($key)]));
    }

    private function remove(int $id, Template $template): void
    {
        // An entry of a language shop has no effect, so it is no use that would keep the theme
        foreach (['template_id', 'document_template_id'] as $column) {
            $this->connection->executeStatement(\sprintf('UPDATE s_core_shops SET %1$s = NULL WHERE main_id IS NOT NULL AND %1$s = ?', $column), [$id]);
        }
        $elements = $this->connection->fetchFirstColumn('SELECT id FROM s_core_templates_config_elements WHERE template_id = ?', [$id]);
        $this->models->remove($template);
        $this->models->flush();
        $this->connection->executeStatement('DELETE FROM s_core_templates_config_values WHERE element_id IN (?)', [$elements], [ArrayParameterType::INTEGER]);
    }

    private function synchronize(): void
    {
        // The configurator compares with the loaded settings, so they must be those of the database
        $this->models->clear();
        $missing = $this->catalog->missingInUse();
        if ($missing !== []) {
            throw ThemeProblem::conflict('theme_missing', 'The files of a theme in use are missing. Reading the themes in would delete its settings.', ['themes' => $missing]);
        }
        try {
            $this->installer->synchronize();
        } catch (Throwable $exception) {
            $this->logger->error('The themes could not be read in.', ['exception' => $exception]);
            throw ThemeProblem::unprocessable('theme_error', 'A theme contains a mistake, so the themes could not be read in. Nothing was changed.', ['reason' => ThemeProblem::reason($exception, $this->rootDirectory)], $exception);
        }
    }

    private function id(string $key): int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_core_templates WHERE template = ? AND plugin_id IS NULL', [$key]);
        if ($id === false) {
            throw ThemeProblem::unprocessable('theme_error', 'The shop does not accept the theme.', ['reason' => \sprintf('%s/Theme.php', $key)]);
        }

        return (int) $id;
    }

    private function target(string $key): string
    {
        return $this->paths->getFrontendThemeDirectory() . '/' . $key;
    }

    /**
     * Runs $undo if $action fails, also if the new code ends PHP with a fatal error.
     *
     * @template T
     *
     * @param Closure(): T    $action
     * @param Closure(): void $undo
     *
     * @return T
     */
    private function guarded(Closure $action, Closure $undo): mixed
    {
        $open = true;
        register_shutdown_function(static function () use (&$open, $undo): void {
            // @phpstan-ignore if.alwaysTrue (changed below, unless PHP has ended before)
            if ($open) {
                $undo();
            }
        });
        try {
            $result = $action();
            $open = false;

            return $result;
        } catch (Throwable $exception) {
            $open = false;
            $undo();
            throw $exception;
        }
    }

    /**
     * @template T
     *
     * @param Closure(): T $action
     *
     * @return T
     */
    private function locked(Closure $action): mixed
    {
        if (!ShopLock::acquire($this->connection, self::LOCK, self::LOCK_SECONDS)) {
            throw ThemeProblem::conflict('busy', 'Another request changes the themes. Try again in a minute.');
        }
        try {
            return $action();
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    private function removeWork(string $work): void
    {
        try {
            $this->filesystem->remove($work);
        } catch (Throwable $exception) {
            // The theme is in place, only a rest of the old files stays
            $this->logger->warning('A work directory of the theme manager could not be deleted.', ['directory' => basename($work), 'exception' => $exception]);
        }
    }

    /**
     * The extractor writes files only the owner can read; the web server may run as another user.
     */
    private static function makeReadable(string $directory): void
    {
        $umask = umask();
        chmod($directory, 0777 & ~$umask);
        foreach (self::files($directory) as $file) {
            chmod($file->getPathname(), ($file->isDir() ? 0777 : 0666) & ~$umask);
        }
    }

    /**
     * PHP must not run the former files from its cache.
     */
    private static function forgetCompiled(string $directory): void
    {
        clearstatcache(true);
        if (!\function_exists('opcache_invalidate')) {
            return;
        }
        foreach (self::files($directory) as $file) {
            if ($file->getExtension() === 'php') {
                @opcache_invalidate($file->getPathname(), true);
            }
        }
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private static function files(string $directory): iterable
    {
        /** @var iterable<SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

        return $files;
    }
}
