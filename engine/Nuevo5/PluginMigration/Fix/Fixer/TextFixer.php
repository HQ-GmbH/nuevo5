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
 * Rewrites the text of a file: services.xml, templates and annotations in PHP comments. The number of lines must stay the
 * same, so that the lines of other findings in the file stay valid.
 */
interface TextFixer
{
    /**
     * @param array<int, string|true> $lines lines with findings of the rule; the value is the argument of the finding
     *
     * @return string the changed text, or the text as it is
     */
    public function fixText(string $text, array $lines, FixContext $context): string;
}
