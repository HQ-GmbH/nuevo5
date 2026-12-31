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

namespace Nuevo5\PluginMigration\Scanner;

use Closure;
use Composer\Autoload\ClassLoader;
use FilesystemIterator;
use InvalidArgumentException;
use Nuevo5\Components\Filesystem\LegacyFlysystemClasses;
use Nuevo5\Components\Model\LegacyDoctrineClasses;
use Nuevo5\PluginMigration\Plugin\PluginInfoReader;
use Nuevo5\PluginMigration\Report\Finding;
use Nuevo5\PluginMigration\Report\ScanReport;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\PluginMigration\Scanner\Php\PhpFileAnalyzer;
use Nuevo5\PluginMigration\Support\UmstiegsCheckLibrary;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Shopware\Kernel;
use SplFileInfo;

/**
 * Scans an extracted plugin directory with the rules: PHP files, Smarty templates, XML files and metadata. Reads files
 * only; plugin code is never included or executed, symbolic links are never followed.
 */
final class PluginScanner
{
    public const DEFAULT_MAX_FILES = 20000;
    public const DEFAULT_MAX_FILE_BYTES = 2097152;

    /**
     * Directories of bundled third-party code: checked for encoded files only.
     */
    public const THIRD_PARTY_DIRECTORIES = ['vendor', 'node_modules'];

    private const PHP_EXTENSIONS = ['php', 'phtml', 'inc'];

    /**
     * Templates delivered with nuevo5, relative to the project directory.
     */
    private const TEMPLATE_DIRECTORIES = ['themes/Frontend/Bare', 'themes/Frontend/Responsive', 'themes/Frontend/Nuevo5', 'themes/Backend', 'engine/Shopware/Plugins/Default'];

    /**
     * @param array{services?: array<string, string>, servicePatterns?: array<string, string>, returns?: array<string, array<string, string>>, functions?: array<string, string>, parents?: array<string, list<string>>, signatures?: array{parents: array<string, list<string>>, methods: array<string, array<string, string>>}} $types               static type knowledge (Resources/types.php)
     * @param Closure(string): bool|null                                                                                                                                                                                                                                                                                          $classExists         tells whether a library class is installed; null: not checked
     * @param string|null                                                                                                                                                                                                                                                                                                         $shopwareVersion     version that the shop reports to plugins; null: unknown, then code for other versions is checked too
     * @param list<string>                                                                                                                                                                                                                                                                                                        $templateDirectories directories with the templates of the shop
     */
    public function __construct(
        private readonly RuleSet $rules,
        private readonly array $types,
        private readonly int $maxFiles = self::DEFAULT_MAX_FILES,
        private readonly int $maxFileBytes = self::DEFAULT_MAX_FILE_BYTES,
        private readonly ?Closure $classExists = null,
        private readonly ?string $shopwareVersion = null,
        private readonly array $templateDirectories = [],
    ) {
    }

    public static function createDefault(): self
    {
        return new self(
            RuleSet::createDefault(),
            require __DIR__ . '/../Resources/types.php',
            classExists: self::isInstalled(...),
            shopwareVersion: self::shopwareVersion(),
            templateDirectories: array_map(static fn (string $directory): string => __DIR__ . '/../../../../' . $directory, self::TEMPLATE_DIRECTORIES)
        );
    }

    /**
     * Scans a plugin. The directory may also contain the plugin root one or more levels down (e.g. the top folder of
     * an extracted ZIP file).
     *
     * @param (Closure(float): void)|null $progress called for every file with the finished part (0 to 1); an exception
     *                                              it throws ends the scan
     */
    public function scan(string $directory, ?Closure $progress = null): ScanReport
    {
        if (!is_dir($directory) || is_link($directory)) {
            throw new InvalidArgumentException('Not a directory: ' . $directory);
        }
        $root = PluginInfoReader::findRoot($directory);
        $plugin = (new PluginInfoReader())->read($root);

        [$files, $skipped, $complete] = $this->collectFiles($root);

        $findings = [];
        foreach (self::bundledSmarty(array_map('strval', array_keys($files))) as $marker => $prefixes) {
            $findings = array_merge($findings, $this->findings('bundled_smarty', $marker, 1, null, ''));
            foreach ($files as $relative => $thirdParty) {
                $files[$relative] = $thirdParty || array_filter($prefixes, static fn (string $prefix): bool => str_starts_with($relative, $prefix)) !== [];
            }
        }
        // A plugin with its own autoloader brings its libraries along
        $hasLibraries = array_filter(array_keys($files), static fn ($relative): bool => preg_match('#(^|/)vendor/autoload\.php$#', (string) $relative) === 1) !== [];
        $privateServices = [];
        $valueServices = [];
        $php = [];
        $tpl = [];
        $xmlFiles = [];
        $phpMatchers = $this->entries(RuleSet::PHP_MATCHER_TYPES);
        $analyzer = new PhpFileAnalyzer($phpMatchers, $this->types, $hasLibraries ? null : $this->classExists, $this->shopwareVersion, $this->classExists);
        $templates = new TemplateAnalyzer($this->entries(['template']));
        $scripts = new TemplateAnalyzer($this->entries(['script']));

        $read = 0;
        foreach ($files as $relative => $thirdParty) {
            // The files are read once and the PHP files checked afterwards, which takes about as long
            $progress?->__invoke($read++ / \count($files) / 2);
            $path = $root . '/' . $relative;
            $extension = strtolower(pathinfo($relative, \PATHINFO_EXTENSION));
            if (\in_array($extension, self::PHP_EXTENSIONS, true)) {
                $encoder = UmstiegsCheckLibrary::detectEncoder((string) file_get_contents($path, false, null, 0, UmstiegsCheckLibrary::headBytes()));
                if ($encoder !== null) {
                    $findings = array_merge($findings, $this->findings('encoded_file', $relative, 1, $encoder, ''));
                    continue;
                }
                if (!$thirdParty) {
                    $code = (string) file_get_contents($path);
                    $php[$relative] = $code;
                    $analyzer->collect($code);
                }
                continue;
            }
            if ($thirdParty) {
                continue;
            }
            $content = (string) file_get_contents($path);
            if ($extension === 'tpl') {
                $tpl[$relative] = $content;
                $findings = array_merge($findings, $this->hitsToFindings($templates->analyze($content), $relative, $content));
            } elseif ($extension === 'js') {
                $findings = array_merge($findings, $this->hitsToFindings($scripts->analyze($content), $relative, $content));
            } elseif ($extension === 'xml') {
                $xmlFiles[$relative] = $content;
                $services = ServiceDefinitions::fromXml($content);
                $valueServices = array_merge($valueServices, $services->values);
                foreach ($services->private as $id => $line) {
                    $privateServices[] = ['id' => (string) $id, 'file' => $relative, 'line' => $line, 'code' => self::line($content, $line)];
                }
            }
            if ($relative === 'plugin.xml' || $relative === 'plugin.json') {
                $result = MetaAnalyzer::compatibility($relative, $content);
                if ($result !== null) {
                    $findings = array_merge($findings, $this->findings('plugin_compatibility', $relative, $result['line'], $result['subject'], self::line($content, $result['line'])));
                }
            } elseif ($relative === 'composer.json') {
                $result = MetaAnalyzer::composerPhp($content);
                if ($result !== null) {
                    $findings = array_merge($findings, $this->findings('composer_php', $relative, $result['line'], $result['subject'], self::line($content, $result['line'])));
                }
            }
        }

        // After all PHP files: a class of a library may be part of the plugin itself
        $classExists = $hasLibraries ? null : $this->classExists;
        $xml = new XmlAnalyzer($this->entries(['xml']), $classExists === null ? null : static fn (string $class): bool => $analyzer->isDeclared($class) || $classExists($class));
        foreach ($xmlFiles as $relative => $content) {
            $findings = array_merge($findings, $this->hitsToFindings($xml->analyze($content), $relative, $content));
        }

        foreach ($this->innerBlocks($tpl) as $relative => $blocks) {
            foreach ($blocks as $block) {
                $findings = array_merge($findings, $this->findings('inner_block', (string) $relative, $block['line'], $block['name'], self::line($tpl[$relative], $block['line']), $block['name']));
            }
        }

        $checked = 0;
        foreach ($php as $relative => $code) {
            $progress?->__invoke(0.5 + $checked++ / \count($php) / 2);
            $hits = $analyzer->analyze($code, $relative, $valueServices);
            if (\is_int($hits)) {
                $findings = array_merge($findings, $this->findings('parse_error', $relative, $hits, null, self::line($code, $hits)));
                continue;
            }
            $findings = array_merge($findings, $this->hitsToFindings($hits, $relative, $code));
        }

        foreach (BackendControllers::withoutRights($php, $xmlFiles) as $controller) {
            $findings = array_merge($findings, $this->findings('backend_controller', $controller['file'], $controller['line'], $controller['name'], self::line($php[$controller['file']], $controller['line'])));
        }

        foreach (BackendControllers::apiWithoutRights($php, $xmlFiles) as $controller) {
            $findings = array_merge($findings, $this->findings('api_controller', $controller['file'], $controller['line'], $controller['name'], self::line($php[$controller['file']], $controller['line'])));
        }

        $config = $xmlFiles['Resources/config.xml'] ?? null;
        if ($config !== null) {
            $manifest = $root . '/Resources/admin/extension.json';
            $secrets = ConfigSecrets::find($config, isset($files['Resources/admin/extension.json']) ? (string) file_get_contents($manifest) : null);
            foreach (['plain' => 'config_plain_secret', 'unencrypted' => 'config_unencrypted'] as $kind => $type) {
                foreach ($secrets[$kind] as $element) {
                    $findings = array_merge($findings, $this->findings($type, 'Resources/config.xml', $element['line'], $element['name'], self::line($config, $element['line'])));
                }
            }
        }

        foreach ($privateServices as $service) {
            if (isset($analyzer->requestedServices()[$service['id']])) {
                $findings = array_merge($findings, $this->findings('private_service', $service['file'], $service['line'], $service['id'], $service['code'], $service['id']));
            }
        }

        usort($findings, static fn (Finding $a, Finding $b): int => [$a->file, $a->line, $a->rule->id, (string) $a->subject] <=> [$b->file, $b->line, $b->rule->id, (string) $b->subject]);

        return new ScanReport($plugin, $findings, \count($files), $skipped, $complete, $analyzer->declaredMethods());
    }

    /**
     * New blocks with {$smarty.block.parent} by template of the plugin. The templates of the shop are only read if the
     * plugin has such a block.
     *
     * @param array<string, string> $templates
     *
     * @return array<string, list<array{line: int, name: string}>>
     */
    private function innerBlocks(array $templates): array
    {
        $parsed = [];
        $files = [];
        foreach ($templates as $relative => $content) {
            $parsed[$relative] = TemplateBlocks::parse($content);
            foreach ($parsed[$relative]->names() as $name => $_) {
                $files[$name][$relative] = true;
            }
        }
        $shop = null;
        $result = [];
        foreach ($parsed as $relative => $blocks) {
            if (!$blocks->usesParent()) {
                continue;
            }
            $shop ??= $this->shopBlocks();
            $elsewhere = array_filter($files, static fn (array $names): bool => array_diff_key($names, [$relative => true]) !== []);
            $result[$relative] = $blocks->withoutParent($shop + array_fill_keys(array_keys($elsewhere), true));
        }

        return array_filter($result);
    }

    /**
     * @return array<string, true> names of the blocks in the templates of the shop
     */
    private function shopBlocks(): array
    {
        $names = [];
        foreach ($this->templateDirectories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'tpl') {
                    $names += TemplateBlocks::parse((string) file_get_contents($file->getPathname()))->names();
                }
            }
        }

        return $names;
    }

    /**
     * The version of the release information in the kernel, null for a checkout with the placeholder.
     */
    private static function shopwareVersion(): ?string
    {
        $release = (new ReflectionClass(Kernel::class))->getDefaultProperties()['release'] ?? null;
        $version = \is_array($release) ? ($release['version'] ?? null) : null;

        return \is_string($version) && preg_match('/^\d+(\.\d+)+$/', $version) ? $version : null;
    }

    /**
     * True if Composer knows a file for the class (or it is loaded already, e.g. an alias of nuevo5). Loads nothing.
     */
    private static function isInstalled(string $class): bool
    {
        if (class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false)) {
            return true;
        }
        // Old names that nuevo5 creates as alias, partly on first use only
        $aliases = array_merge(LegacyDoctrineClasses::ALIASES, LegacyDoctrineClasses::LAZY_ALIASES, LegacyFlysystemClasses::ALIASES);
        if (isset(array_change_key_case($aliases)[strtolower($class)])) {
            return true;
        }
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            if ($loader->findFile($class) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Files below the root, sorted, without following symbolic links.
     *
     * @return array{0: array<string, bool>, 1: array<string, string>, 2: bool} files (relative path => third-party
     *                                                                          code), skipped files with reason, complete
     */
    private function collectFiles(string $root): array
    {
        $files = [];
        $skipped = [];
        $complete = true;
        $prefixLength = \strlen($root) + 1;
        $filter = static function (SplFileInfo $file) use (&$skipped, $prefixLength): bool {
            if ($file->isDir() && !$file->isLink() && str_starts_with($file->getFilename(), '.')) {
                // .git, .idea …: not part of the plugin.
                $skipped[str_replace('\\', '/', substr($file->getPathname(), $prefixLength)) . '/'] = 'verstecktes Verzeichnis (nicht geprüft)';

                return false;
            }

            return true;
        };
        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
                $filter
            )
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), $prefixLength));
            if ($file->isLink()) {
                $skipped[$relative] = 'symbolische Verknüpfung (nicht verfolgt)';
                continue;
            }
            if (!$file->isFile()) {
                $skipped[$relative] = 'keine reguläre Datei (nicht geprüft)';
                continue;
            }
            if (\count($files) >= $this->maxFiles) {
                $complete = false;
                break;
            }
            if ($file->getSize() > $this->maxFileBytes) {
                $skipped[$relative] = sprintf('größer als %d KB (nicht geprüft)', intdiv($this->maxFileBytes, 1024));
                continue;
            }
            $files[$relative] = self::isThirdParty($relative);
        }
        ksort($files, \SORT_STRING);
        ksort($skipped, \SORT_STRING);

        return [$files, $skipped, $complete];
    }

    /**
     * Copies of Smarty inside the plugin: a file that identifies the copy => paths that belong to it.
     *
     * @param list<string> $files
     *
     * @return array<string, list<string>>
     */
    private static function bundledSmarty(array $files): array
    {
        $copies = [];
        foreach ($files as $file) {
            if (!self::isThirdParty($file) && preg_match('#^(|.*/)(Smarty\.class|sysplugins/smarty_internal_template)\.php$#', $file, $match)) {
                $copies[$match[1]] ??= $file;
            }
        }
        $result = [];
        foreach ($copies as $directory => $file) {
            $result[$file] = [$directory . 'sysplugins/', $directory . 'plugins/', $directory . 'Smarty.class.php', $directory . 'SmartyBC.class.php'];
        }

        return $result;
    }

    private static function isThirdParty(string $relative): bool
    {
        $parts = explode('/', $relative);
        array_pop($parts);

        return array_intersect($parts, self::THIRD_PARTY_DIRECTORIES) !== [];
    }

    /**
     * @param list<string> $types
     *
     * @return list<array{rule: string, matcher: array<string, mixed>}>
     */
    private function entries(array $types): array
    {
        return array_map(
            static fn (array $entry): array => ['rule' => $entry['rule']->id, 'matcher' => $entry['matcher']],
            $this->rules->matchersOfType($types)
        );
    }

    /**
     * Findings of all rules with a matcher of the given (file-level) type.
     *
     * @return list<Finding>
     */
    private function findings(string $type, string $file, int $line, ?string $subject, string $code, ?string $fixArgument = null): array
    {
        $findings = [];
        foreach ($this->rules->matchersOfType([$type]) as $entry) {
            $findings[$entry['rule']->id] = new Finding($entry['rule'], $file, $line, $subject, $code, $fixArgument);
        }

        return array_values($findings);
    }

    /**
     * @param list<array{rule: string, line: int, subject: ?string, argument?: ?string}> $hits
     *
     * @return list<Finding>
     */
    private function hitsToFindings(array $hits, string $file, string $content): array
    {
        $findings = [];
        foreach ($hits as $hit) {
            $findings[] = new Finding($this->rules->get($hit['rule']), $file, $hit['line'], $hit['subject'], self::line($content, $hit['line']), $hit['argument'] ?? null);
        }

        return $findings;
    }

    private static function line(string $content, int $line): string
    {
        $lines = explode("\n", $content, $line + 1);
        // Not every plugin is written in UTF-8
        $text = trim(mb_scrub($lines[$line - 1] ?? '', 'UTF-8'));

        return mb_strlen($text) > 160 ? mb_substr($text, 0, 157) . '...' : $text;
    }
}
