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

use Composer\Autoload\ClassLoader;
use Doctrine\DBAL\Connection;
use Exception;
use FilesystemIterator;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use Nuevo5\PluginSdk\Internal\PackageCheck;
use ParseError;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Shopware\Components\Plugin\RequirementValidator;
use Shopware\Components\Plugin\XmlReader\XmlPluginReader;
use Shopware\Components\ShopwareReleaseStruct;
use SplFileInfo;
use Throwable;

/**
 * Checks an extracted plugin before its files go into the plugin directory. Only reads the files: the code of the
 * plugin is parsed, never executed.
 *
 * Every check gives a code the client explains. "error" refuses the package, "warning" needs a confirmation.
 *
 * @phpstan-type Check array{code: string, level: 'error'|'ok'|'warning', detail: string|null}
 * @phpstan-type Package array{name: string, format: 'legacy'|'plugin', namespace: string, source: string, directory: string, label: array{de: string|null, en: string|null}, version: string|null, author: string|null, installedVersion: string|null, exists: bool, installed: bool, active: bool, files: int, checks: list<Check>}
 */
final class PluginPackageInspector
{
    /**
     * Namespaces of the shop besides those Composer knows. A plugin with such a name would replace classes of the shop.
     */
    private const RESERVED = ['shopware', 'enlight', 'zend', 'smarty', 'nuevo5', 'composer', 'default', 'custom'];

    /**
     * Files the plugin does not load itself: a mistake in them is only a warning.
     */
    private const FOREIGN_CODE = '#(^|/)(vendor|tests?|node_modules)/#i';

    private const IONCUBE = 'ionCube Loader';

    private const IONCUBE_FILE = '#extension_loaded\\(\'ionCube Loader\'\\)\\)\\s*\\{\\s*\\$__oc#';

    public function __construct(
        private readonly Connection $connection,
        private readonly PluginDirectories $directories,
        private readonly RequirementValidator $requirements,
        private readonly ShopwareReleaseStruct $release,
        private readonly ?PackageCheck $extensions = null,
    ) {
    }

    /**
     * @throws PluginPackageException if the archive holds no plugin
     *
     * @return Package
     */
    public function inspect(string $extracted): array
    {
        [$root, $namespace] = self::locate($extracted);
        $name = basename($root);
        $newStyle = $namespace === null;
        $row = $this->row($name);

        if ($newStyle) {
            // A project plugin stays where it is
            $namespace = $row !== null && $row['namespace'] === 'ProjectPlugins' ? 'ProjectPlugins' : 'ShopwarePlugins';
            $source = '';
        } else {
            $source = $row !== null && $row['source'] === 'Local' ? 'Local' : 'Community';
        }

        $checks = [];
        $checks[] = $this->checkName($name, $namespace, $source, $row);
        $checks[] = $this->checkTarget($name, $namespace, $source);
        $encrypted = self::isEncrypted($root . '/' . PluginDirectories::mainFile($namespace, $name));
        if ($encrypted) {
            $checks[] = self::check('encrypted', \extension_loaded(self::IONCUBE) ? 'warning' : 'error');
        } else {
            $checks[] = $newStyle ? self::checkClass($root, $name) : self::checkBootstrap($root, $namespace, $name);
        }

        $meta = $newStyle ? $this->readManifest($root, $name, $checks) : self::readPluginJson($root, $name);
        if ($newStyle && $this->extensions !== null) {
            array_push($checks, ...$this->extensions->checks($root, $name));
        }
        [$files, $syntax] = self::checkSyntax($root);
        array_push($checks, ...$syntax);

        $exists = is_dir((string) $this->directories->path($namespace, $source, $name));
        $installedVersion = $row !== null ? $row['version'] : null;
        if ($row !== null && $row['installed'] && $installedVersion !== null && $meta['version'] !== null) {
            $order = version_compare($meta['version'], $installedVersion);
            $checks[] = $order < 0
                ? self::check('older_version', 'warning', $installedVersion)
                : self::check($order === 0 ? 'same_version' : 'newer_version', $order === 0 ? 'warning' : 'ok', $installedVersion);
        }

        return [
            'name' => $name,
            'format' => $newStyle ? 'plugin' : 'legacy',
            'namespace' => $namespace,
            'source' => $source,
            'directory' => substr($root, \strlen($extracted) + 1),
            'label' => $meta['label'],
            'version' => $meta['version'],
            'author' => $meta['author'],
            'installedVersion' => $installedVersion,
            'exists' => $exists,
            'installed' => $row !== null && $row['installed'],
            'active' => $row !== null && $row['active'],
            'files' => $files,
            'checks' => $checks,
        ];
    }

    /**
     * @param Package $package
     */
    public static function level(array $package): string
    {
        $levels = array_column($package['checks'], 'level');

        return \in_array('error', $levels, true) ? 'error' : (\in_array('warning', $levels, true) ? 'warning' : 'ok');
    }

    /**
     * The one directory of the plugin, "<Name>/" or "Frontend/<Name>/" (also Backend, Core).
     *
     * @return array{0: string, 1: string|null} directory and namespace of a plugin with Bootstrap.php
     */
    private static function locate(string $extracted): array
    {
        $top = self::children($extracted);
        if (\count($top) !== 1 || !is_dir($extracted . '/' . $top[0])) {
            throw new PluginPackageException('not_one_folder', 'The archive must contain exactly one folder, the folder of the plugin.');
        }
        $root = $extracted . '/' . $top[0];
        $namespace = null;
        if (\in_array($top[0], PluginDirectories::LEGACY, true) && !is_file($root . '/' . $top[0] . '.php')) {
            $namespace = $top[0];
            $children = self::children($root);
            if (\count($children) !== 1 || !is_dir($root . '/' . $children[0])) {
                throw new PluginPackageException('not_one_folder', 'The archive must contain exactly one plugin.');
            }
            $root .= '/' . $children[0];
        }
        $name = basename($root);
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]{0,99}$/D', $name) !== 1) {
            throw new PluginPackageException('invalid_name', 'The folder of the plugin must be named like the plugin: letters, digits and underscores.');
        }
        $main = $root . '/' . ($namespace === null ? $name . '.php' : 'Bootstrap.php');
        if (!is_file($main)) {
            throw new PluginPackageException('no_plugin', 'The archive does not contain a plugin for this shop.');
        }

        return [$root, $namespace];
    }

    /**
     * @return list<string>
     */
    private static function children(string $directory): array
    {
        return array_values(array_filter(array_diff(scandir($directory) ?: [], ['.', '..']), static fn (string $name): bool => !SafeZipExtractor::isClutter($name)));
    }

    /**
     * @return array{name: string, namespace: string, source: string, version: string|null, installed: bool, active: bool}|null
     */
    private function row(string $name): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT name, namespace, source, version, active, installation_date FROM s_core_plugins WHERE name = ? ORDER BY installation_date IS NULL, id LIMIT 1',
            [$name]
        );

        return $row === false ? null : [
            'name' => (string) $row['name'],
            'namespace' => (string) $row['namespace'],
            'source' => (string) $row['source'],
            'version' => $row['version'] !== null ? (string) $row['version'] : null,
            'installed' => $row['installation_date'] !== null,
            'active' => (int) $row['active'] === 1,
        ];
    }

    /**
     * @param array{name: string, namespace: string, source: string, version: string|null, installed: bool, active: bool}|null $row
     *
     * @return Check
     */
    private function checkName(string $name, string $namespace, string $source, ?array $row): array
    {
        if (\in_array(strtolower($name), self::reservedNames(), true)) {
            return self::check('name_reserved', 'error');
        }
        if ($row !== null && $row['source'] === 'Default') {
            return self::check('name_core', 'error');
        }
        if ($row !== null && ($row['name'] !== $name || $row['namespace'] !== $namespace)) {
            return self::check('name_taken', 'error', $row['name']);
        }
        foreach ($this->directories->find($name) as $other) {
            if ($other['source'] === 'Default') {
                return self::check('name_core', 'error');
            }
            if ($other !== ['namespace' => $namespace, 'source' => $source, 'name' => $name]) {
                return self::check('name_taken', 'error', $other['name']);
            }
        }

        return self::check('name', 'ok');
    }

    /**
     * First part of every namespace the shop loads itself.
     *
     * @return list<string>
     */
    private static function reservedNames(): array
    {
        $names = self::RESERVED;
        $vendor = \dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName());
        foreach (['autoload_psr4.php', 'autoload_namespaces.php'] as $file) {
            $map = is_file($vendor . '/' . $file) ? require $vendor . '/' . $file : [];
            foreach (array_keys(\is_array($map) ? $map : []) as $prefix) {
                $names[] = strtolower((string) strtok(strtr((string) $prefix, '_', '\\'), '\\'));
            }
        }

        return array_values(array_unique(array_filter($names)));
    }

    /**
     * @return Check
     */
    private function checkTarget(string $name, string $namespace, string $source): array
    {
        $path = (string) $this->directories->path($namespace, $source, $name);
        if (is_link($path)) {
            return self::check('linked', 'error');
        }

        return self::check('writable', $this->directories->isWritable($namespace, $source, $name) ? 'ok' : 'error');
    }

    /**
     * The shop creates the object of every plugin directory in every request, even if the plugin is switched off.
     *
     * @return Check
     */
    private static function checkClass(string $root, string $name): array
    {
        $class = self::findClass($root . '/' . $name . '.php', $name, $name);

        return self::check('class', $class !== null && $class->extends !== null && !$class->isAbstract() ? 'ok' : 'error', $name . '\\' . $name);
    }

    /**
     * @return Check
     */
    private static function checkBootstrap(string $root, string $namespace, string $name): array
    {
        $expected = 'Shopware_Plugins_' . $namespace . '_' . $name . '_Bootstrap';
        $class = self::findClass($root . '/Bootstrap.php', null, $expected);

        return self::check('class', $class !== null && $class->extends !== null && !$class->isAbstract() ? 'ok' : 'error', $expected);
    }

    private static function findClass(string $file, ?string $namespace, string $name): ?Class_
    {
        try {
            $statements = (new ParserFactory())->createForHostVersion()->parse((string) file_get_contents($file)) ?? [];
        } catch (Throwable) {
            return null;
        }
        $finder = new NodeFinder();
        if ($namespace !== null) {
            $statements = array_filter(
                $finder->findInstanceOf($statements, Namespace_::class),
                static fn (Namespace_ $node): bool => $node->name !== null && strcasecmp($node->name->toString(), $namespace) === 0
            );
        }
        foreach ($finder->findInstanceOf($statements, Class_::class) as $class) {
            if ($class->name !== null && strcasecmp($class->name->toString(), $name) === 0) {
                return $class;
            }
        }

        return null;
    }

    /**
     * @param list<Check> $checks
     *
     * @return array{label: array{de: string|null, en: string|null}, version: string|null, author: string|null}
     */
    private function readManifest(string $root, string $name, array &$checks): array
    {
        $file = $root . '/plugin.xml';
        $meta = ['label' => ['de' => null, 'en' => $name], 'version' => '0.0.1', 'author' => null];
        if (!is_file($file)) {
            $checks[] = self::check('manifest_missing', 'warning');

            return $meta;
        }
        try {
            $info = (new XmlPluginReader())->read($file);
        } catch (Throwable) {
            $checks[] = self::check('manifest', 'error');

            return ['version' => null] + $meta;
        }
        $checks[] = self::check('manifest', 'ok');

        try {
            $this->requirements->validate($file, $this->release->getVersion());
            $checks[] = self::check('requirements', 'ok');
        } catch (Exception $exception) {
            $checks[] = self::check('requirements', 'error', PluginText::plain($exception->getMessage(), 300));
        }

        return [
            'label' => ['de' => PluginText::plain($info['label']['de'] ?? null, 255), 'en' => PluginText::plain($info['label']['en'] ?? $name, 255)],
            'version' => \is_string($info['version'] ?? null) ? $info['version'] : '0.0.1',
            'author' => PluginText::plain($info['author'] ?? null, 255),
        ];
    }

    /**
     * Older plugins name their version in Bootstrap.php, which is not executed here; plugin.json is optional.
     *
     * @return array{label: array{de: string|null, en: string|null}, version: string|null, author: string|null}
     */
    private static function readPluginJson(string $root, string $name): array
    {
        $file = $root . '/plugin.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $data = \is_array($data) ? $data : [];
        $version = $data['currentVersion'] ?? $data['version'] ?? null;

        return [
            'label' => ['de' => PluginText::plain($data['label']['de'] ?? null, 255), 'en' => PluginText::plain($data['label']['en'] ?? $name, 255)],
            'version' => \is_string($version) ? $version : null,
            'author' => PluginText::plain($data['author'] ?? null, 255),
        ];
    }

    /**
     * Syntax of every PHP file for the PHP version of this server.
     *
     * @return array{0: int, 1: list<Check>} number of files and checks
     */
    private static function checkSyntax(string $root): array
    {
        $files = 0;
        $own = null;
        $foreign = null;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            ++$files;
            if (strtolower($file->getExtension()) !== 'php' || self::isEncrypted($file->getPathname())) {
                continue;
            }
            $relative = substr($file->getPathname(), \strlen($root) + 1);
            try {
                PhpToken::tokenize((string) file_get_contents($file->getPathname()), TOKEN_PARSE);
            } catch (ParseError $error) {
                $place = mb_substr($relative, 0, 200) . ':' . $error->getLine();
                if (preg_match(self::FOREIGN_CODE, $relative) === 1) {
                    $foreign ??= $place;
                } else {
                    $own ??= $place;
                }
            }
        }
        $checks = [self::check('syntax', $own === null ? 'ok' : 'error', $own)];
        if ($foreign !== null) {
            $checks[] = self::check('syntax_foreign', 'warning', $foreign);
        }

        return [$files, $checks];
    }

    private static function isEncrypted(string $file): bool
    {
        $start = is_file($file) ? (string) file_get_contents($file, false, null, 0, 4096) : '';

        return preg_match(self::IONCUBE_FILE, $start) === 1;
    }

    /**
     * @param 'error'|'ok'|'warning' $level
     *
     * @return Check
     */
    private static function check(string $code, string $level, ?string $detail = null): array
    {
        return ['code' => $code, 'level' => $level, 'detail' => $detail];
    }
}
