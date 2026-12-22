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
use PhpParser\NodeVisitor;

/**
 * Rewrites the code of one rule. A fixer only changes nodes on lines where the rule reported a finding, so the type
 * checks of the rule (receiver types, arguments) also limit the rewrite. Fixers must be safe: the rewritten code
 * behaves like the original under nuevo5.
 */
interface Fixer
{
    /**
     * @param array<int, string|true> $lines lines with findings of the rule in the file; the value is the argument of the finding, if any
     */
    public function createVisitor(array $lines, FixContext $context): NodeVisitor;
}
