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

namespace Nuevo5\Components\Theme;

/**
 * Minified copies of the scripts of a theme, made when the release package is built
 * (admin-app/build/theme-javascript.ts, file javascript.min.json of the theme). A copy counts only if the checksum of
 * the source still fits; otherwise the theme compiler compresses the source itself.
 */
class MinifiedJavascript
{
    public const FILE = 'javascript.min.json';

    private const FORMAT = 1;

    private const PUBLIC_DIRECTORY = '/frontend/_public/';

    /**
     * @var array<string, array<mixed>> theme directory => copies by the path of the source below "frontend/_public"
     */
    private array $copies = [];

    /**
     * @param string $file   path of the script
     * @param string $source its present content
     */
    public function find(string $file, string $source): ?string
    {
        $file = str_replace('\\', '/', $file);
        $position = strpos($file, self::PUBLIC_DIRECTORY);
        if ($position === false) {
            return null;
        }
        $theme = substr($file, 0, $position);
        $this->copies[$theme] ??= self::parse(is_file($theme . '/' . self::FILE) ? (string) file_get_contents($theme . '/' . self::FILE) : '');

        return self::code($this->copies[$theme][substr($file, $position + \strlen(self::PUBLIC_DIRECTORY))] ?? null, $source);
    }

    /**
     * For the check of a release package: scripts without a copy that fits.
     *
     * @param string                $content content of javascript.min.json
     * @param array<string, string> $sources content of the scripts by their path below "frontend/_public"
     *
     * @return list<string>
     */
    public static function outdated(string $content, array $sources): array
    {
        $copies = self::parse($content);

        return array_values(array_filter(
            array_keys($sources),
            static fn (string $name): bool => self::code($copies[$name] ?? null, $sources[$name]) === null
        ));
    }

    /**
     * Scripts a theme compiles itself and that are not minified already, read from its class.
     *
     * @return list<string>
     */
    public static function scriptsOfTheme(string $themeClass): array
    {
        preg_match_all("~'((?:src|vendors)/js/[^']+\\.js)'~", $themeClass, $matches);

        return array_values(array_filter($matches[1], static fn (string $name): bool => !str_ends_with($name, '.min.js')));
    }

    /**
     * @return array<mixed>
     */
    private static function parse(string $content): array
    {
        $data = json_decode($content, true);

        return \is_array($data) && ($data['format'] ?? null) === self::FORMAT && \is_array($data['files'] ?? null) ? $data['files'] : [];
    }

    private static function code(mixed $copy, string $source): ?string
    {
        if (!\is_array($copy) || !\is_string($copy['code'] ?? null) || $copy['code'] === '') {
            return null;
        }

        // The second checksum finds a file that was damaged or changed by hand
        return ($copy['source'] ?? null) === hash('sha256', $source) && ($copy['minified'] ?? null) === hash('sha256', $copy['code'])
            ? $copy['code']
            : null;
    }
}
