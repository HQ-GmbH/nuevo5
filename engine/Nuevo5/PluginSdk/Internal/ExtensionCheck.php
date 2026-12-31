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

namespace Nuevo5\PluginSdk\Internal;

use DOMDocument;
use DOMXPath;
use FilesystemIterator;
use InvalidArgumentException;
use Nuevo5\PluginMigration\Scanner\BackendControllers;
use Nuevo5\PluginSdk\Extension\ExtensionFiles;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Tags;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Checks the files of a plugin against the rules of the SDK (docs/admin-api/plugins.md) without running its code.
 *
 * @phpstan-import-type AclResources from AclFile
 *
 * @phpstan-type Finding array{level: 'error'|'warning', text: string}
 */
final class ExtensionCheck
{
    private const EXTENSIONS = ['js', 'css', 'json', 'svg', 'png', 'webp', 'jpg', 'woff2'];

    /**
     * The rules of the web server block or redirect them
     */
    private const DIRECTORIES = ['engine', 'files', 'templates', 'themes', 'web', 'media'];

    /**
     * Name with a hash of the contents, e.g. "part-k3x9q2ab.js": such a file never changes
     */
    private const HASHED = '#[-.][a-z0-9_]{8,}\.js$#D';

    /**
     * Where the theme compiler finds scripts of plugins for the shop
     */
    private const STOREFRONT_SCRIPTS = 'Resources/frontend/js';

    /**
     * Only clear signs of jQuery: "$" alone is also a short name in built files
     */
    private const JQUERY = '#\bjQuery\b|(?<![\w$.])\$(?:\.(?:fn|plugin|overridePlugin|subscribe|unsubscribe|publish|ajax|extend|each|modal|loadingIndicator)\b|\(\s*(?:document|window|this)\s*\))|\bStateManager\.\w+#';

    private const VIEWS = 'Resources/views';

    private const SETTINGS = 'Resources/config.xml';

    /**
     * Ways to make templates known to the shop: the switch of the plugin class, or by hand as older plugins do it
     */
    private const VIEWS_REGISTERED = '#\$autoloadViews\s*=\s*true\b|\bhasAutoloadViews\b|\baddTemplateDir\b|\bTheme_Inheritance_Template_Directories_Collected\b#i';

    /**
     * @var list<Finding>
     */
    private array $findings = [];

    private function __construct(private readonly string $directory)
    {
    }

    /**
     * @return list<Finding>
     */
    public static function run(string $pluginDirectory): array
    {
        $check = new self($pluginDirectory);
        $manifest = ExtensionManifest::read($pluginDirectory);
        $resources = $check->readRights();
        $check->checkServices($manifest);
        $check->checkControllers();
        if ($manifest !== null) {
            $check->checkManifest($manifest);
            $check->checkCredentialSettings($manifest);
            $files = ExtensionFiles::read($pluginDirectory, $manifest);
            if ($files->problem !== null) {
                $check->add('error', $files->problem->reason('en'));
            }
            $check->checkFiles($files);
            $check->checkReplacedSettings($manifest, $files);
            // Plugins without a manifest are older than these rules
            $check->checkStorefront();
            $check->checkViews();
        }
        if ($resources !== null && $manifest?->prefix !== null) {
            $start = ExtensionManifest::underscored($manifest->prefix);
            foreach (array_keys($resources) as $name) {
                if ($name !== $start && !str_starts_with($name, $start . '_')) {
                    $check->add('warning', \sprintf('%s: the resource "%s" should start with "%s", so that no other plugin uses the same name.', AclFile::PATH, $name, $start));
                }
            }
        }

        return $check->findings;
    }

    /**
     * @param 'error'|'warning' $level
     */
    private function add(string $level, string $text): void
    {
        $this->findings[] = ['level' => $level, 'text' => $text];
    }

    /**
     * @return AclResources|null
     */
    private function readRights(): ?array
    {
        try {
            return AclFile::ofPlugin($this->directory);
        } catch (InvalidArgumentException $exception) {
            $this->add('error', $exception->getMessage());

            return null;
        }
    }

    private function checkServices(?ExtensionManifest $manifest): void
    {
        $services = ServiceFiles::read($this->directory);
        foreach ($services->fatal as $place) {
            $this->add('error', $place . ' has a tag of the SDK. Register these services one by one, with the tag at the <service>: otherwise a new major version of the SDK can stop the whole shop.');
        }
        foreach ($services->risky as $place) {
            $this->add('warning', $place . ' also covers classes with a tag of the SDK. Exclude their directory: otherwise a new major version of the SDK can stop the whole shop.');
        }
        foreach ($services->untyped as $class) {
            $this->add('warning', \sprintf('The tag %s of %s has no attribute "record-type", e.g. "manufacturer". Without it, a mistake in the plugin can stop deleting records of every type.', Tags::USAGE_PROVIDER, $class));
        }
        if ($manifest === null && ($services->tagged !== [] || $services->fatal !== [])) {
            $this->add('warning', \sprintf('The plugin uses the SDK, but does not name its version. Add %s/%s.', ExtensionManifest::DIRECTORY, ExtensionManifest::FILE));
        }
        if ($manifest !== null && $manifest->storesSecrets !== $services->stores) {
            $this->add('warning', \sprintf(
                $services->stores
                    ? 'A service has the tag %1$s, but %2$s does not say "storesSecrets": true. The commands nuevo5:secrets:* do not notice then that the plugin is switched off.'
                    : 'No service has the tag %1$s, but %2$s says "storesSecrets": true. The commands nuevo5:secrets:* cannot convert the values and keep old keys.',
                Tags::SECRET_STORE,
                ExtensionManifest::FILE
            ));
        }
    }

    /**
     * Controllers of the classic backend that every backend user may call (docs/plugins/sicherheit.md).
     */
    private function checkControllers(): void
    {
        $contents = ['php' => [], 'xml' => []];
        foreach (array_keys($contents) as $extension) {
            foreach ($this->filesOf('', $extension) as $path) {
                $contents[$extension][$path] = (string) file_get_contents($this->directory . '/' . $path);
            }
        }
        foreach (BackendControllers::withoutRights($contents['php'], $contents['xml']) as ['file' => $file, 'line' => $line, 'name' => $name]) {
            $this->add('warning', \sprintf(
                '%s:%d: every backend user may call the controller "%s". The shop checks rights only if there is a resource "%s". Name it with its privileges in %s and assign a privilege to each action in initAcl() with addAclPermission(). For a resource with another name, also one for several controllers, call setAclResourceName() there; it has to exist as well. getWhitelistedCSRFActions() does not replace a right.',
                $file,
                $line,
                $name,
                BackendControllers::resourceName($name),
                AclFile::PATH
            ));
        }
    }

    private function checkManifest(ExtensionManifest $manifest): void
    {
        if ($manifest->problem !== null) {
            $this->add('error', $manifest->problem->reason('en'));
        }
        foreach ($manifest->unknown as $field) {
            $this->add('error', \sprintf('%s has the unknown field "%s".', ExtensionManifest::FILE, $field));
        }
    }

    /**
     * A name with a mistake would leave the setting open to everybody who may change settings.
     */
    private function checkCredentialSettings(ExtensionManifest $manifest): void
    {
        if ($manifest->credentialSettings === []) {
            return;
        }
        foreach (array_diff($manifest->credentialSettings, $this->settingNames()) as $name) {
            $this->add('warning', \sprintf('%s: "credentialSettings" names "%s", but %s has no such setting. Upper and lower case count.', ExtensionManifest::FILE, $name, self::SETTINGS));
        }
    }

    /**
     * With a mistake in a name the backend would go on sending users to the classic one, without a message.
     */
    private function checkReplacedSettings(ExtensionManifest $manifest, ExtensionFiles $files): void
    {
        if ($manifest->replacedSettings === []) {
            return;
        }
        $settings = array_map('\strval', array_keys($manifest->replacedSettings));
        foreach (array_diff($settings, $this->settingNames()) as $name) {
            $this->add('warning', \sprintf('%s: "replacedSettings" names "%s", but %s has no such setting. Upper and lower case count.', ExtensionManifest::FILE, $name, self::SETTINGS));
        }
        $code = '';
        foreach (array_keys($files->files) as $path) {
            if (str_ends_with((string) $path, '.js')) {
                $code .= self::withoutComments((string) file_get_contents($files->directory . '/' . $path)) . "\n";
            }
        }
        foreach (array_unique($manifest->replacedSettings) as $page) {
            // Pages are only known to the browser; their names stay in the code, also after a build
            if (preg_match('/(["\'`])' . preg_quote($page, '/') . '\1/', $code) !== 1) {
                $this->add('warning', \sprintf('%s: "replacedSettings" names the page "%s", but no script has this name. It is the "name" in sdk.pages.add().', ExtensionManifest::FILE, $page));
            }
        }
    }

    /**
     * @return list<string> names of the elements in config.xml
     */
    private function settingNames(): array
    {
        $names = [];
        $file = $this->directory . '/' . self::SETTINGS;
        $content = is_file($file) ? (string) file_get_contents($file) : '';
        $xml = new DOMDocument();
        if ($content !== '' && @$xml->loadXML($content, \LIBXML_NONET)) {
            foreach ((new DOMXPath($xml))->query('/config/elements/element/name') ?: [] as $name) {
                $names[] = (string) $name->nodeValue;
            }
        }

        return $names;
    }

    private function checkFiles(ExtensionFiles $files): void
    {
        foreach (array_keys($files->files) as $path) {
            $path = (string) $path;
            $extension = pathinfo($path, \PATHINFO_EXTENSION);
            if (preg_match(ExtensionFiles::PATH, $path) !== 1) {
                $this->add('error', \sprintf('"%s": names consist of lower case letters, digits, ".", "_" and "-".', $path));
            } elseif ($extension === 'map') {
                $this->add('error', \sprintf('"%s": source maps do not belong into the package.', $path));
            } elseif (!\in_array($extension, self::EXTENSIONS, true)) {
                $this->add('error', \sprintf('"%s": only %s files are delivered.', $path, implode(', ', self::EXTENSIONS)));
            }
            foreach (array_intersect(\array_slice(explode('/', $path), 0, -1), self::DIRECTORIES) as $directory) {
                $this->add('error', \sprintf('"%s": a directory must not be called "%s", the web server blocks it.', $path, $directory));
            }
            if ($extension === 'js') {
                $this->checkScript($path, (string) file_get_contents($files->directory . '/' . $path));
            } elseif ($extension === 'css') {
                $this->checkStyles($path, (string) file_get_contents($files->directory . '/' . $path));
            }
        }
    }

    /**
     * Files without a hash stay in the browser for weeks. If one of them imported another one, old and new code would
     * run together after an update; sdk.load() adds the version instead.
     */
    private function checkScript(string $path, string $code): void
    {
        $code = self::withoutComments($code);
        preg_match_all('/(?:^|[;}\n])\s*(?:import|export)\b(?:[\w\s{},*$]*?\bfrom)?\s*(["\'])([^"\'\n]+)\1/', $code, $static);
        preg_match_all('/\bimport\s*\(\s*(["\'])([^"\'\n]+)\1/', $code, $dynamic);
        foreach (array_unique([...$static[2], ...$dynamic[2]]) as $target) {
            if (!str_starts_with($target, './') && !str_starts_with($target, '../')) {
                $this->add('error', \sprintf('"%s" imports "%s". The browser only finds files of the plugin itself; vue, vue-router and vue-i18n come from the SDK.', $path, $target));
            } elseif (preg_match(self::HASHED, $target) !== 1) {
                $this->add('error', \sprintf('"%s" imports "%s", which has no hash in its name. After an update the browser would mix old and new files; use sdk.load().', $path, $target));
            }
        }
    }

    /**
     * jQuery still works in the shop, but new plugins should do without it (docs/handbuch/storefront-ereignisse.md).
     */
    private function checkStorefront(): void
    {
        foreach ($this->filesOf(self::STOREFRONT_SCRIPTS, 'js') as $path) {
            if (preg_match(self::JQUERY, self::withoutComments((string) file_get_contents($this->directory . '/' . $path)), $match) === 1) {
                $this->add('warning', \sprintf('"%s" uses jQuery (%s). It keeps working, but new plugins should use plain JavaScript or Vue with the events "nuevo5:…" of the theme.', $path, $match[0]));
            }
        }
    }

    /**
     * Without the switch the shop does not know the templates and says nothing (docs/plugins/storefront.md).
     */
    private function checkViews(): void
    {
        // The shop finds this directory through the service of the elements
        $templates = array_filter($this->filesOf(self::VIEWS), static fn (string $path): bool => !str_starts_with($path, self::VIEWS . '/emotion_components/'));
        if ($templates === []) {
            return;
        }
        foreach ($this->filesOf('', 'php') as $path) {
            if (preg_match(self::VIEWS_REGISTERED, self::withoutComments((string) file_get_contents($this->directory . '/' . $path))) === 1) {
                return;
            }
        }
        $this->add('warning', \sprintf('The shop does not know the templates in %s/. Add "protected $autoloadViews = true;" to the plugin class.', self::VIEWS));
    }

    /**
     * Files below $directory in a fixed order, without packages of others.
     *
     * @param string|null $extension null for all files
     *
     * @return list<string> paths below the directory of the plugin
     */
    private function filesOf(string $directory, ?string $extension = null): array
    {
        $root = rtrim($this->directory . '/' . $directory, '/');
        if (!is_dir($root)) {
            return [];
        }
        $own = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $file): bool => !$file->isDir() || !\in_array($file->getFilename(), ['vendor', 'node_modules'], true)
        );
        $files = [];
        foreach (new RecursiveIteratorIterator($own) as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && ($extension === null || $file->getExtension() === $extension)) {
                $files[] = substr($file->getPathname(), \strlen($this->directory) + 1);
            }
        }
        sort($files);

        return $files;
    }

    private static function withoutComments(string $code): string
    {
        return (string) preg_replace('#/\*.*?\*/|^\h*//[^\n]*#ms', '', $code);
    }

    private function checkStyles(string $path, string $code): void
    {
        $code = (string) preg_replace(['#/\*.*?\*/#s', '/"[^"]*"|\'[^\']*\'/', '/@(?:-webkit-)?keyframes[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/'], ['', '""', ''], $code);
        preg_match_all('/([^{};]+)\{/', $code, $blocks);
        foreach ($blocks[1] as $selectors) {
            $selectors = trim($selectors);
            if ($selectors === '' || $selectors[0] === '@') {
                continue;
            }
            foreach (explode(',', (string) preg_replace('/\([^()]*\)/', '', $selectors)) as $selector) {
                if (!str_contains($selector, '.') && !str_contains($selector, '[data-v-')) {
                    $this->add('warning', \sprintf('"%s": the selector "%s" has no class, it changes other pages of the backend as well.', $path, mb_strimwidth(trim($selector), 0, 80, '…')));
                }
            }
        }
        if (preg_match('/:[^;{}]*(#[0-9a-f]{3,8}\b|\b(?:rgb|hsl)a?\(\s*[\d.])/i', $code, $color) === 1) {
            $this->add('warning', \sprintf('"%s" has a fixed colour (%s). Use rgb(var(--v-theme-<name>)), so that it also fits the dark design.', $path, $color[1]));
        }
    }
}
