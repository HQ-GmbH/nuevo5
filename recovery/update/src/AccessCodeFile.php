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

namespace Shopware\Recovery\Update;

/**
 * Access code of the updater in a file on the server: whoever can read the files of the shop may run the update in the
 * browser. The file is a PHP script that ends at once, so that no web server shows its content.
 */
final class AccessCodeFile
{
    public const NAME = 'access-code.php';

    public const MIN_LENGTH = 12;

    /**
     * Without characters that look alike
     */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly string $directory)
    {
    }

    public function path(): string
    {
        return $this->directory . '/' . self::NAME;
    }

    /**
     * The code of the file, which is created if it does not exist yet; null if it cannot be created or has no code.
     */
    public function code(): ?string
    {
        $code = $this->read();
        if ($code !== null || file_exists($this->path())) {
            return $code;
        }

        $blocks = [];
        for ($block = 0; $block < 4; ++$block) {
            $blocks[$block] = '';
            for ($i = 0; $i < 4; ++$i) {
                $blocks[$block] .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
        }
        $code = implode('-', $blocks);
        // Written completely before it gets its name: another request never reads half a file
        $temporary = @tempnam($this->directory, 'code');
        if ($temporary === false || realpath(\dirname($temporary)) !== realpath($this->directory)) {
            if ($temporary !== false) {
                @unlink($temporary);
            }

            return null;
        }
        $isWritten = @file_put_contents($temporary, self::content($code)) !== false;
        // The FTP user is often another one than that of PHP
        @chmod($temporary, 0644);
        // link() does not replace a file that another request has created meanwhile
        if ($isWritten && !@link($temporary, $this->path()) && !file_exists($this->path())) {
            @rename($temporary, $this->path());
        }
        @unlink($temporary);

        return $this->read();
    }

    public function delete(): void
    {
        if (is_file($this->path())) {
            @unlink($this->path());
        }
    }

    public static function content(string $code): string
    {
        return "<?php exit; ?>\nCode: " . $code . "\n";
    }

    private function read(): ?string
    {
        $content = is_file($this->path()) ? @file_get_contents($this->path()) : false;
        if ($content === false || preg_match('/^\s*Code:[ \t]*(\S+)\s*$/mi', $content, $match) !== 1) {
            return null;
        }

        return \strlen($match[1]) >= self::MIN_LENGTH ? $match[1] : null;
    }
}
