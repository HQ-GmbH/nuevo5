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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use ParseError;
use PhpToken;
use Throwable;
use ZipArchive;

/**
 * Checks an uploaded ZIP file completely before anything is written: the entries ({@see SafeZipExtractor}) and that it
 * contains one theme. Nothing in it is run. The code of the refusal tells the user what to change.
 */
class ThemeArchive
{
    public const MAX_ENTRIES = 10000;
    public const MAX_FILE_BYTES = 33554432;
    public const MAX_TOTAL_BYTES = 134217728;

    public const KEY = '/^[A-Za-z][A-Za-z0-9_]{0,99}$/D';

    private const MAX_THEME_PHP = 2097152;

    /**
     * A theme that extends no other one needs at least the frame of the pages
     */
    private const FRAME = 'frontend/index/index.tpl';

    private readonly SafeZipExtractor $extractor;

    public function __construct(?SafeZipExtractor $extractor = null)
    {
        $this->extractor = $extractor ?? new SafeZipExtractor(self::MAX_ENTRIES, self::MAX_FILE_BYTES, self::MAX_TOTAL_BYTES);
    }

    /**
     * @throws ProblemException 422 with the reason as code
     */
    public function inspect(string $zipFile): ThemePackage
    {
        try {
            $names = $this->extractor->fileNames($zipFile);
        } catch (ExtractionException $exception) {
            throw self::unsafe($exception);
        }
        $directories = [];
        $loose = [];
        foreach ($names as $name) {
            // Notes of macOS and Windows about a folder
            if (\in_array(basename($name), ['.DS_Store', 'Thumbs.db', 'desktop.ini'], true)) {
                continue;
            }
            $parts = explode('/', $name, 2);
            if (isset($parts[1])) {
                $directories[$parts[0]] = true;
            } else {
                $loose[] = $name;
            }
        }
        if (\in_array('Theme.php', $loose, true)) {
            throw ThemeProblem::unprocessable('theme_no_folder', 'The files of the theme must be in a folder with the name of the theme.');
        }
        if (\count($directories) !== 1) {
            throw ThemeProblem::unprocessable($directories === [] ? 'theme_empty' : 'theme_several', 'The ZIP file must contain exactly one folder with a theme.');
        }
        $key = (string) array_key_first($directories);
        if (preg_match(self::KEY, $key) !== 1) {
            throw ThemeProblem::unprocessable('theme_name', 'The name of the folder may only contain letters, digits and underscores.', ['theme' => mb_substr($key, 0, 100)]);
        }
        if (!\in_array($key . '/Theme.php', $names, true)) {
            throw ThemeProblem::unprocessable('theme_no_class', 'The folder contains no Theme.php.', ['theme' => $key]);
        }

        $extends = self::parse($key, self::read($zipFile, $key . '/Theme.php'));
        if ($extends === null && !\in_array($key . '/' . self::FRAME, $names, true)) {
            throw ThemeProblem::unprocessable('theme_no_parent', 'The theme extends no other theme and has no templates of its own.', ['theme' => $key]);
        }

        return new ThemePackage($key, $extends);
    }

    /**
     * @param string $target directory that does not exist yet
     */
    public function extract(string $zipFile, string $target): void
    {
        try {
            $this->extractor->extract($zipFile, $target);
        } catch (ExtractionException $exception) {
            throw self::unsafe($exception);
        }
    }

    /**
     * Name of the theme it extends.
     */
    public static function parse(string $key, string $code): ?string
    {
        try {
            $tokens = array_values(array_filter(PhpToken::tokenize($code, \TOKEN_PARSE), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        } catch (ParseError $exception) {
            throw ThemeProblem::unprocessable('theme_syntax', 'Theme.php contains a mistake.', ['theme' => $key, 'reason' => \sprintf('Theme.php, line %d: %s', $exception->getLine(), $exception->getMessage())], $exception);
        }
        $namespace = null;
        $found = false;
        $extends = null;
        foreach ($tokens as $index => $token) {
            $next = $tokens[$index + 1] ?? null;
            if ($token->is(\T_NAMESPACE) && $next !== null && $next->is([\T_NAME_QUALIFIED, \T_STRING])) {
                $namespace = $next->text;
            } elseif ($token->is(\T_CLASS) && $next !== null && $next->is(\T_STRING) && $next->text === 'Theme' && ($tokens[$index + 2] ?? null)?->is(\T_EXTENDS) === true) {
                $found = true;
            } elseif ($token->is(\T_VARIABLE) && $token->text === '$extend' && ($tokens[$index - 1] ?? null)?->is([\T_PROTECTED, \T_PUBLIC, \T_STRING]) === true && $next?->text === '=') {
                $extends = self::literal($key, $tokens[$index + 2] ?? null);
            }
        }
        if (!$found || $namespace !== 'Shopware\\Themes\\' . $key) {
            throw ThemeProblem::unprocessable('theme_class', \sprintf('Theme.php must contain the class Shopware\Themes\%s\Theme.', $key), ['theme' => $key]);
        }

        return $extends;
    }

    private static function literal(string $key, ?PhpToken $token): ?string
    {
        if ($token !== null && $token->is(\T_CONSTANT_ENCAPSED_STRING)) {
            $value = substr($token->text, 1, -1);
            // The generator writes 'null' for a theme without parent
            if ($value === 'null' || $value === '') {
                return null;
            }
            if (preg_match(self::KEY, $value) === 1 && $value !== $key) {
                return $value;
            }
        } elseif ($token !== null && strtolower($token->text) === 'null') {
            return null;
        }
        throw ThemeProblem::unprocessable('theme_parent', 'The property $extend must name another theme.', ['theme' => $key]);
    }

    private static function read(string $zipFile, string $name): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
            throw ThemeProblem::unprocessable('zip_invalid', 'The ZIP file cannot be read.');
        }
        try {
            $content = $zip->getFromName($name, self::MAX_THEME_PHP + 1);
        } catch (Throwable) {
            $content = false;
        } finally {
            $zip->close();
        }
        if ($content === false || \strlen($content) > self::MAX_THEME_PHP) {
            throw ThemeProblem::unprocessable('zip_invalid', 'Theme.php cannot be read or is too large.');
        }

        return $content;
    }

    private static function unsafe(ExtractionException $exception): ProblemException
    {
        return ThemeProblem::unprocessable('zip_invalid', 'The ZIP file was refused, nothing was written.', ['reason' => $exception->getMessage()], $exception);
    }
}
