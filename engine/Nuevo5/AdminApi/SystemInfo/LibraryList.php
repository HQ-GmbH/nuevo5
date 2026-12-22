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

namespace Nuevo5\AdminApi\SystemInfo;

use Composer\InstalledVersions;
use OutOfBoundsException;

/**
 * Libraries of other projects in this shop, from files of the release only:
 *
 * - PHP: sbom/composer.cdx.json, compared with what Composer has installed
 * - new backend: web/admin/THIRD-PARTY-LICENSES.txt, written by its build
 * - embedded: tables of THIRD-PARTY-NOTICES.md
 *
 * @phpstan-type Library array{group: string, name: string, version: string|null, license: string|null, installed: string|null, state: string}
 */
class LibraryList
{
    public const GROUP_PHP = 'php';
    public const GROUP_BACKEND = 'backend';
    public const GROUP_EMBEDDED = 'embedded';

    private const FILES = [
        self::GROUP_PHP => 'sbom/composer.cdx.json',
        self::GROUP_BACKEND => 'web/admin/THIRD-PARTY-LICENSES.txt',
        self::GROUP_EMBEDDED => 'THIRD-PARTY-NOTICES.md',
    ];

    public function __construct(private readonly string $rootDir)
    {
    }

    /**
     * @return array{data: list<Library>, missing: list<string>} missing: groups whose file is not there
     */
    public function read(): array
    {
        $data = [];
        $missing = [];
        foreach (self::FILES as $group => $name) {
            $file = $this->rootDir . '/' . $name;
            $content = is_file($file) && is_readable($file) ? (string) file_get_contents($file) : '';
            $libraries = match ($group) {
                self::GROUP_PHP => self::php($content, self::installed()),
                self::GROUP_BACKEND => self::backend($content),
                default => self::embedded($content),
            };
            if ($libraries === [] || $content === '') {
                $missing[] = $group;
            }
            array_push($data, ...$libraries);
        }

        return ['data' => $data, 'missing' => $missing];
    }

    /**
     * @param array<string, string> $installed name => version
     *
     * @return list<Library> state: ok, different or missing (compared with the list of the release), additional
     */
    public static function php(string $json, array $installed): array
    {
        $list = json_decode($json, true);
        $result = [];
        foreach (\is_array($list) && \is_array($list['components'] ?? null) ? $list['components'] : [] as $component) {
            if (!\is_array($component) || !\is_string($component['name'] ?? null)) {
                continue;
            }
            $licenses = [];
            foreach (\is_array($component['licenses'] ?? null) ? $component['licenses'] : [] as $entry) {
                $licenses[] = $entry['expression'] ?? $entry['license']['id'] ?? $entry['license']['name'] ?? null;
            }
            $name = $component['name'];
            $version = (string) ($component['version'] ?? '');
            $found = $installed[$name] ?? null;
            unset($installed[$name]);
            $result[] = self::library(
                self::GROUP_PHP,
                $name,
                $version,
                implode(' OR ', array_filter($licenses, \is_string(...))),
                $found,
                match (true) {
                    $found === null => 'missing',
                    self::plain($found) !== self::plain($version) => 'different',
                    default => 'ok',
                }
            );
        }
        if ($result !== []) {
            // Added by the operator
            foreach ($installed as $name => $version) {
                $result[] = self::library(self::GROUP_PHP, $name, $version, null, $version, 'additional');
            }
        }

        return $result;
    }

    /**
     * @return list<Library>
     */
    public static function backend(string $text): array
    {
        preg_match_all('/^={20,}\R(\S+) (\S+) \((.+)\)\R={20,}$/m', $text, $matches, \PREG_SET_ORDER);

        return array_map(static fn (array $match): array => self::library(self::GROUP_BACKEND, $match[1], $match[2], $match[3]), $matches);
    }

    /**
     * Every table of the notices with the columns "Komponente" and "Lizenz". Section 1e has the packages of the new
     * backend, which come from its build.
     *
     * @return list<Library>
     */
    public static function embedded(string $markdown): array
    {
        $result = [];
        $columns = null;
        $skip = false;
        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            if (str_starts_with($line, '## ')) {
                $skip = str_starts_with($line, '## 1e');
            }
            if ($skip || !str_starts_with($line, '|')) {
                $columns = null;
                continue;
            }
            $cells = array_map(self::text(...), preg_split('/(?<!\\\\)\|/', trim($line, "| \t")) ?: []);
            if ($columns === null) {
                $columns = array_flip($cells);
                continue;
            }
            if (!isset($columns['Komponente'], $columns['Lizenz']) || str_starts_with($cells[0], '---')) {
                continue;
            }
            $name = $cells[$columns['Komponente']] ?? '';
            $version = isset($columns['Version']) ? $cells[$columns['Version']] ?? '' : '';
            // Tables without a column for it have the version behind the name
            if (!isset($columns['Version']) && preg_match('/^(.*\S)\s+v?(\d+(?:\.\d+)+\S*)$/', $name, $match) === 1) {
                [, $name, $version] = $match;
            }
            if ($name !== '') {
                $result[] = self::library(self::GROUP_EMBEDDED, $name, $version === '–' ? '' : $version, $cells[$columns['Lizenz']] ?? '');
            }
        }

        return $result;
    }

    /**
     * Without packages of the development and without names that only stand for another package.
     *
     * @return array<string, string>
     */
    private static function installed(): array
    {
        $versions = [];
        foreach (InstalledVersions::getInstalledPackages() as $name) {
            try {
                $version = InstalledVersions::getPrettyVersion($name);
                if ($version !== null && InstalledVersions::isInstalled($name, false) && $name !== InstalledVersions::getRootPackage()['name']) {
                    $versions[$name] = $version;
                }
            } catch (OutOfBoundsException) {
                continue;
            }
        }
        ksort($versions);

        return $versions;
    }

    /**
     * @return Library
     */
    private static function library(string $group, string $name, string $version, ?string $license, ?string $installed = null, string $state = 'ok'): array
    {
        return [
            'group' => $group,
            'name' => $name,
            'version' => $version !== '' ? $version : null,
            'license' => $license !== null && $license !== '' ? $license : null,
            'installed' => $installed,
            'state' => $state,
        ];
    }

    private static function plain(string $version): string
    {
        return ltrim($version, 'v');
    }

    /**
     * Text of a cell without marks of Markdown.
     */
    private static function text(string $cell): string
    {
        $cell = (string) preg_replace(['/\[([^\]]*)\]\([^)]*\)/', '/<(https?:[^>]*)>/', '/[*`]/'], ['$1', '$1', ''], $cell);

        return trim(str_replace('\\|', '|', $cell));
    }
}
