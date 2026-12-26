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

namespace Nuevo5\Components\Security;

/**
 * Page of phpinfo() for the classic system info. Modules such as "apache2handler" print the environment and the request
 * as well, whatever sections were asked for.
 */
final class PhpInfoPage
{
    private const SECTIONS = ['Apache Environment', 'HTTP Headers Information', 'Environment', 'PHP Variables'];

    public static function withoutServerData(string $html): string
    {
        foreach (self::SECTIONS as $section) {
            $html = preg_replace('~<h2>\s*(?:<a [^>]*>)?\s*' . preg_quote($section, '~') . '\s*(?:</a>)?\s*</h2>.*?</table>~is', '', $html) ?? '';
        }

        // Address of a session storage with a password, e.g. tcp://127.0.0.1:6379?auth=...
        return preg_replace('~\b((?:auth|password)(?:\[\w*\]|%5B\w*%5D)?=)[^&<\s"]+~i', '$1***', $html) ?? '';
    }
}
