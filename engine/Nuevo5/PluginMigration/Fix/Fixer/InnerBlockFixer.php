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
use Nuevo5\PluginMigration\Scanner\TemplateBlocks;

/**
 * Removes the tags of new inner {block}s that use {$smarty.block.parent} and keeps their content: the parent content
 * then belongs to the overridden outer block, as with Shopware 5.7.20. The argument of a finding is the block name.
 */
final class InnerBlockFixer implements TextFixer
{
    public function fixText(string $text, array $lines, FixContext $context): string
    {
        return TemplateBlocks::removeTags(
            $text,
            array_map(static fn (string $argument): array => explode("\n", $argument), array_filter($lines, is_string(...)))
        );
    }
}
