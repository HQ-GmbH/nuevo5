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

namespace Nuevo5\Components\Acl;

use Shopware\Components\DispatchFormatHelper;

/**
 * Finds the ACL rule of a backend action. Names are compared in the form the dispatcher calls them, so a rule applies
 * no matter how the action is spelled in the request or in the rule.
 */
class ActionRules
{
    /**
     * Name of a controller or action as the dispatcher resolves it, in lower case (method names in PHP are not case
     * sensitive).
     */
    public static function normalizeName(?string $name): string
    {
        return strtolower(str_replace('_', '', (new DispatchFormatHelper())->formatNameForDispatch((string) $name)));
    }

    /**
     * The rule for the action, null without a rule. If several rules name the same action, the last one applies.
     *
     * @param array<array-key, mixed> $rules action name => rule, see Shopware_Controllers_Backend_ExtJs::getAclRules()
     *
     * @return array<string, mixed>|null
     */
    public static function find(array $rules, ?string $actionName): ?array
    {
        $actionName = self::normalizeName(empty($actionName) ? 'index' : $actionName);
        $match = null;
        foreach ($rules as $name => $rule) {
            if (\is_array($rule) && self::normalizeName((string) $name) === $actionName) {
                $match = $rule;
            }
        }

        return $match;
    }

    /**
     * Checks a rule. With "anyOf" one of the listed rights is enough, with "signedIn" every backend user may call the
     * action.
     *
     * @param array<string, mixed>                 $rule
     * @param callable(array<string, mixed>): bool $isAllowed
     */
    public static function isGranted(array $rule, callable $isAllowed): bool
    {
        if (!empty($rule['signedIn'])) {
            return true;
        }
        if (isset($rule['anyOf']) && \is_array($rule['anyOf'])) {
            foreach ($rule['anyOf'] as [$resource, $privilege]) {
                if ($isAllowed(['resource' => $resource, 'privilege' => $privilege])) {
                    return true;
                }
            }

            return false;
        }

        return $isAllowed($rule);
    }
}
