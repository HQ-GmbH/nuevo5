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

namespace Nuevo5\PluginMigration\Support;

use PhpParser\Node;
use PhpParser\Node\Param;

/**
 * Parameters with a default value in front of a required one: "function f($a = null, $b)". PHP treats them as required
 * since version 8.0 and reports a deprecation, so the default value never takes effect.
 */
final class OptionalParameters
{
    /**
     * @return list<Param>
     */
    public static function beforeRequired(Node\FunctionLike $function): array
    {
        $found = [];
        $isRequiredBehind = false;
        foreach (array_reverse($function->getParams()) as $param) {
            if ($param->default === null) {
                $isRequiredBehind = $isRequiredBehind || !$param->variadic;
            } elseif ($isRequiredBehind) {
                $found[] = $param;
            }
        }

        return array_reverse($found);
    }
}
