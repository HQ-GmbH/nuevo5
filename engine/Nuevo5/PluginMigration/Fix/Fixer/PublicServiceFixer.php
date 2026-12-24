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

namespace Nuevo5\PluginMigration\Fix\Fixer;

use Nuevo5\PluginMigration\Fix\FixContext;

/**
 * Makes services in services.xml public (public="true"); the argument of a finding is the service ID.
 */
final class PublicServiceFixer implements TextFixer
{
    public function fixText(string $text, array $lines, FixContext $context): string
    {
        foreach (explode("\n", implode("\n", array_filter($lines, is_string(...)))) as $id) {
            if ($id === '') {
                continue;
            }
            $text = (string) preg_replace_callback(
                '/<!--.*?-->(*SKIP)(*FAIL)|<service\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*?\sid=(["\'])' . preg_quote($id, '/') . '\1(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s',
                static function (array $match): string {
                    if (preg_match('/\spublic=(["\'])[^"\']*\1/', $match[0])) {
                        return (string) preg_replace('/(\spublic=)(["\'])[^"\']*\2/', '$1$2true$2', $match[0]);
                    }

                    return (string) preg_replace('/(\sid=)(["\'])([^"\']*)\2/', '$1$2$3$2 public="true"', $match[0], 1);
                },
                $text
            );
        }

        return $text;
    }
}
