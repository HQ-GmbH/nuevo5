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

namespace Nuevo5\Tools\AdminApi;

use RuntimeException;

/**
 * Table of the guide pages in docs/admin-api/README.md, section "Endpunkte": one row per module with a page
 * docs/admin-api/<module>.md, in the order of the imports in admin-api.xml, with the title of the page.
 */
final class EndpointList
{
    public const BEGIN = '<!-- Beginn der Liste, erzeugt mit "php tools/admin-api/openapi.php": nicht von Hand ändern -->';
    public const END = '<!-- Ende der Liste -->';

    private const TITLE = '# Admin-API: ';

    public function __construct(private readonly string $importFile, private readonly string $directory)
    {
    }

    /**
     * Returns the text of the README with a current table. Everything between the two markers is replaced, also the
     * marks of a merge conflict.
     *
     * @throws RuntimeException if the markers are missing or a page has no title
     */
    public function update(string $readme): string
    {
        $begin = strpos($readme, self::BEGIN);
        $end = strpos($readme, self::END);
        if ($begin === false || $end === false || $end < $begin) {
            throw new RuntimeException(sprintf('docs/admin-api/README.md needs the lines "%s" and "%s"', self::BEGIN, self::END));
        }

        return substr($readme, 0, $begin) . self::BEGIN . "\n\n" . $this->table() . "\n" . substr($readme, $end);
    }

    private function table(): string
    {
        $table = "| Modul | Seite |\n|---|---|\n";
        foreach ($this->modules() as $module) {
            $file = $this->directory . '/' . $module . '.md';
            if (!is_file($file)) {
                continue;
            }
            $title = rtrim(explode("\n", (string) file_get_contents($file), 2)[0]);
            if (!str_starts_with($title, self::TITLE)) {
                throw new RuntimeException(sprintf('docs/admin-api/%s.md: the first line must be "%s<title>"', $module, self::TITLE));
            }
            $title = str_replace('|', '\|', substr($title, \strlen(self::TITLE)));
            $table .= sprintf("| %s | [`%s.md`](./%s.md) |\n", $title, $module, $module);
        }

        return $table;
    }

    /**
     * @return list<string>
     */
    private function modules(): array
    {
        $xml = is_file($this->importFile) ? file_get_contents($this->importFile) : false;
        if ($xml === false || preg_match_all('~<import resource="admin-api/([a-z0-9-]+)\.xml"/>~', $xml, $matches) < 1) {
            throw new RuntimeException(sprintf('No imports of modules in %s', $this->importFile));
        }

        return $matches[1];
    }
}
