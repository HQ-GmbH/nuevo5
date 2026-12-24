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

namespace Nuevo5\Tools\PluginApi;

use DateTimeImmutable;
use FilesystemIterator;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\SdkVersion;
use Nuevo5\PluginSdk\Tags;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClassConstant;
use RuntimeException;
use SplFileInfo;

/**
 * Reads, compares and writes the files in plugin-sdk/api/ for php.php.
 */
final class PluginApiCheck
{
    private const FOLDER = '/plugin-sdk/api/';

    private const SNAPSHOTS = ['php.json', 'admin.json', 'webhooks.json', 'storefront.json'];

    private const STOREFRONT = '/themes/Frontend/Responsive/frontend/_public/src/js';

    private const SCHEMAS = [
        'engine/Shopware/Bundle/ContentTypeBundle/Resources/contenttypes.xsd',
        'engine/Shopware/Components/Plugin/schema/acl.xsd',
        'engine/Shopware/Components/Plugin/schema/config.xsd',
        'engine/Shopware/Components/Plugin/schema/cronjob.xsd',
        'engine/Shopware/Components/Plugin/schema/menu.xsd',
        'engine/Shopware/Components/Plugin/schema/plugin.xsd',
    ];

    public function __construct(private readonly string $root)
    {
    }

    /**
     * @return list<string> problems with what to do about them
     */
    public function check(): array
    {
        [$snapshots, $problems] = $this->snapshots();
        $lines = [];
        foreach ($snapshots as $file => $snapshot) {
            $stored = $this->read($file);
            $changes = $file === 'php.json' ? ApiChanges::php($stored, $snapshot) : ApiChanges::tree($stored, $snapshot);
            if ($changes !== []) {
                $lines[] = $file . ":\n" . implode("\n", array_map(ApiChanges::line(...), $changes));
            } elseif ($stored !== $snapshot) {
                $lines[] = $file . ":\n  the order or the form of the file";
            }
        }
        if ($lines !== []) {
            $problems[] = "The public interface for plugins (classes with #[PluginApi], webhooks, events of the storefront, service tags, XML schemas) has changed:\n\n"
                . implode("\n\n", $lines) . "\n\n"
                . "Not on purpose: undo the change, plugins rely on it.\n"
                . "On purpose:\n"
                . "  1. php tools/plugin-api/php.php --write\n"
                . "  2. Commit the changed files in plugin-sdk/api/.\n"
                . "  3. Describe in a note \"Plugin-SDK\" in changelog.d/<name>.md what the makers of plugins have to do.\n"
                . 'More about it: plugin-sdk/api/README.md';
        }

        return [...$problems, ...$this->sinceRelease()];
    }

    /**
     * @return list<string>
     */
    public function write(): array
    {
        [$snapshots, $problems] = $this->snapshots();
        if ($problems === []) {
            foreach ($snapshots as $file => $snapshot) {
                $this->put($file, $snapshot);
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    public function release(DateTimeImmutable $today): array
    {
        $problems = $this->check();
        $versions = $this->versions();
        if (isset($versions[SdkVersion::current()])) {
            $problems[] = sprintf('SDK %s is already released.', SdkVersion::current());
        }
        if ($problems !== []) {
            return $problems;
        }
        $folder = 'released/' . SdkVersion::current();
        if (!is_dir($this->root . self::FOLDER . $folder) && !mkdir($this->root . self::FOLDER . $folder, 0o777, true)) {
            throw new RuntimeException('Cannot create ' . self::FOLDER . $folder);
        }
        foreach (self::SNAPSHOTS as $file) {
            $this->put($folder . '/' . $file, $this->read($file));
        }
        $this->put('released/versions.json', $versions + [SdkVersion::current() => $today->format('Y-m-d')]);

        return [];
    }

    /**
     * @return list<string>
     */
    public function notes(DateTimeImmutable $today): array
    {
        return ReleaseRules::notes(SdkVersion::current(), $this->versions(), ReleaseRules::entries($this->read('changes.json'))[0], $today);
    }

    /**
     * @return array{array{'php.json': array<string, mixed>, 'webhooks.json': array<string, mixed>, 'storefront.json': array<string, mixed>}, list<string>}
     */
    private function snapshots(): array
    {
        $php = new PhpSnapshot(function (string $class): ?string {
            $file = $this->root . '/engine/' . str_replace('\\', '/', $class) . '.php';

            return str_starts_with($class, 'Nuevo5\\') && is_file($file) ? (string) file_get_contents($file) : null;
        });
        $classes = $php->describe($this->candidates());
        // The numbers change with every version, that is what they are for
        $classes[SdkVersion::class]['constants'] = ['MAJOR' => 'int', 'MINOR' => 'int'];
        $internal = $php->internalTypes();
        $problems = [];
        if ($internal !== []) {
            $lines = [];
            foreach ($internal as $type => $place) {
                $lines[] = sprintf('  %s   (used by %s)', $type, $place);
            }
            $problems[] = "These types stand in the public interface for plugins, but are not public themselves:\n" . implode("\n", $lines) . "\n\n"
                . "Either add #[PluginApi] to them (then their members are part of the interface as well), use a public type, or, if\n"
                . 'plugins do not need the member that uses the type, mark this member with "@internal".';
        }

        $tags = Tags::ALL;
        sort($tags);
        $schemas = [];
        foreach (self::SCHEMAS as $schema) {
            $schemas[$schema] = PhpSnapshot::schema((string) file_get_contents($this->root . '/' . $schema));
        }

        return [
            [
                'php.json' => [
                    'classes' => $classes,
                    'tags' => $tags,
                    'extension.json' => (new ReflectionClassConstant(ExtensionManifest::class, 'FIELDS'))->getValue(),
                    'schemas' => $schemas,
                ],
                'webhooks.json' => WebhookSnapshot::describe(),
                'storefront.json' => StorefrontSnapshot::describe($this->scripts()),
            ],
            $problems,
        ];
    }

    /**
     * @return array<string, string> name => source
     */
    private function scripts(): array
    {
        $scripts = [];
        foreach (glob($this->root . self::STOREFRONT . '/*.js') ?: [] as $file) {
            $scripts[basename($file)] = (string) file_get_contents($file);
        }

        return $scripts;
    }

    /**
     * Classes whose file names the attribute.
     *
     * @return list<string>
     */
    private function candidates(): array
    {
        $classes = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root . '/engine/Nuevo5', FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), 'PluginApi')) {
                $classes[] = str_replace('/', '\\', substr($file->getPathname(), \strlen($this->root . '/engine/'), -4));
            }
        }

        return $classes;
    }

    /**
     * @return list<string>
     */
    private function sinceRelease(): array
    {
        [$entries, $problems] = ReleaseRules::entries($this->read('changes.json'));
        $versions = array_keys($this->versions());
        if ($versions === []) {
            return $problems;
        }
        usort($versions, static fn (string $a, string $b): int => version_compare($a, $b));
        $released = end($versions);
        $changes = [];
        foreach (self::SNAPSHOTS as $file) {
            // Without the old state every change would look like an addition
            if (!is_file($this->root . self::FOLDER . 'released/' . $released . '/' . $file)) {
                $problems[] = sprintf('plugin-sdk/api/released/%s/%s is missing. Snapshots of released versions stay as they are: restore the file.', $released, $file);
                continue;
            }
            $before = $this->read('released/' . $released . '/' . $file);
            array_push($changes, ...($file === 'php.json' ? ApiChanges::php($before, $this->read($file)) : ApiChanges::tree($before, $this->read($file))));
        }

        return [...$problems, ...ReleaseRules::check($changes, $released, SdkVersion::current(), $entries)];
    }

    /**
     * @return array<string, string> version => day of its release
     */
    private function versions(): array
    {
        $versions = [];
        foreach ($this->read('released/versions.json') as $version => $day) {
            $versions[(string) $version] = \is_string($day) ? $day : '';
        }

        return $versions;
    }

    /**
     * @return array<array-key, mixed> empty if the file does not exist yet
     */
    private function read(string $file): array
    {
        $path = $this->root . self::FOLDER . $file;
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true, 64) : [];
        if (!\is_array($data)) {
            throw new RuntimeException('Not valid JSON: ' . $path);
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function put(string $file, array $data): void
    {
        $json = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . "\n";
        if (file_put_contents($this->root . self::FOLDER . $file, $json) !== \strlen($json)) {
            throw new RuntimeException('Cannot write ' . $this->root . self::FOLDER . $file);
        }
    }
}
