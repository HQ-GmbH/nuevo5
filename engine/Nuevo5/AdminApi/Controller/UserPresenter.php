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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\CsrfToken;
use Nuevo5\AdminApi\Security\PrivilegeList;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Extension\ExtensionState;
use Nuevo5\PluginSdk\SdkVersion;
use Shopware\Models\Shop\Locale;
use stdClass;

/**
 * Data of the signed-in user, shared by the sign-in answer and GET /me. With an access token of an
 * integration (C1d), "user" describes the token: id 0, user name "integration:<name>", role of the token.
 */
final class UserPresenter
{
    public function __construct(
        private readonly AdminPaths $paths,
        private readonly PrivilegeList $privileges,
        private readonly Connection $connection,
        private readonly ExtensionRegistry $extensions,
        private readonly bool $extensionsEnabled,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AdminApiContext $context): array
    {
        $identity = $context->getIdentity();
        $session = $context->getSession();
        \assert($identity instanceof stdClass);

        $role = $context->getRole();
        $locale = $identity->locale ?? null;

        return [
            'user' => [
                'id' => (int) $identity->id,
                'username' => (string) $identity->username,
                'name' => (string) ($identity->name ?? ''),
                'email' => (string) ($identity->email ?? ''),
                'locale' => $locale instanceof Locale ? $locale->getLocale() : null,
                'role' => $role === null ? null : [
                    'id' => $role->getId(),
                    'name' => $role->getName(),
                    // Administrator role: all privileges; the new backend shows administrator-only entries
                    'admin' => (int) $role->getAdmin() === 1,
                ],
            ],
            // For display only; an object also when empty ({} instead of [])
            'privileges' => (object) $this->privileges->forContext($context),
            // No session with an access token of an integration (C1d), so no CSRF token
            'csrfToken' => $session !== null ? CsrfToken::get($session) : null,
            'paths' => [
                'admin' => $this->paths->getAdminPath(),
                'adminApi' => $this->paths->getApiPath(),
                'legacyBackend' => 'backend',
            ],
            'extensions' => $this->noExtensions(),
        ];
    }

    /**
     * The empty answer of GET /extensions, so that the start of a backend without such plugins needs no request for it.
     * Null: there may be some.
     *
     * @return array{enabled: bool, sdk: string, state: string, data: array{}}|null
     */
    private function noExtensions(): ?array
    {
        if ($this->extensionsEnabled && $this->extensions->plugins() !== []) {
            return null;
        }

        return ['enabled' => $this->extensionsEnabled, 'sdk' => SdkVersion::current(), 'state' => ExtensionState::read($this->connection), 'data' => []];
    }
}
