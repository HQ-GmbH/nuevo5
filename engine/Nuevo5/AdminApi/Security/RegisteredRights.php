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

namespace Nuevo5\AdminApi\Security;

use LogicException;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Rights of registered types (entity types, translation types, usages, runs): a list of pairs of resource and
 * privilege of which one is enough. The rights belong to the type in the path, so the route itself only requires a
 * signed-in user and the controller calls assert() before it reads anything.
 *
 * @phpstan-type Rights list<array{0: string, 1: string}>
 */
final class RegisteredRights
{
    /**
     * An empty list is a mistake of the type, never "no restriction": types that are open to every signed-in user
     * say so with null.
     *
     * @param array<mixed>|null $rights
     */
    public static function validate(string $owner, ?array $rights, bool $openAllowed): void
    {
        if ($rights === null) {
            if (!$openAllowed) {
                throw new LogicException(sprintf('%s must name its rights.', $owner));
            }

            return;
        }
        if ($rights === []) {
            throw new LogicException(sprintf('%s has an empty list of rights.', $owner));
        }
        foreach ($rights as $right) {
            if (!\is_array($right) || \count($right) !== 2
                || !\is_string($right[0] ?? null) || $right[0] === ''
                || !\is_string($right[1] ?? null) || $right[1] === ''
            ) {
                throw new LogicException(sprintf('The rights of %s must be pairs of resource and privilege.', $owner));
            }
        }
    }

    /**
     * @param Rights|null $rights null means every signed-in user
     */
    public static function isAllowed(AdminApiContext $context, ?array $rights): bool
    {
        if ($rights === null) {
            return $context->isAuthenticated();
        }
        foreach ($rights as [$resource, $privilege]) {
            if ($context->isAllowed($resource, $privilege)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Rights|null $rights
     */
    public static function assert(AdminApiContext $context, ?array $rights): void
    {
        if (!self::isAllowed($context, $rights)) {
            throw ProblemException::forbidden();
        }
    }
}
