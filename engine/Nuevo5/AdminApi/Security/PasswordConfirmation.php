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

use Nuevo5\AdminApi\Http\ProblemException;
use SensitiveParameter;
use Shopware_Components_Auth;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Critical actions need the own password again (docs/backend/users-roles.md): the client confirms it once with
 * POST /auth/confirm-password, after that critical actions of this session are possible for five minutes.
 *
 * Controllers call require() before anything else. An access token has no password, so it cannot do these actions.
 */
final class PasswordConfirmation
{
    public const SECONDS = 300;

    private const SESSION_KEY = 'nuevo5PasswordConfirmed';

    public function __construct(private readonly ContainerInterface $container)
    {
    }

    /**
     * @throws ProblemException 403, code "password_required" if the password must be confirmed
     */
    public function require(AdminApiContext $context): void
    {
        self::requireSession($context);
        $confirmed = $context->getSession()?->get(self::SESSION_KEY);
        if (!\is_array($confirmed)
            || ($confirmed['user'] ?? null) !== (int) ($context->getIdentity()->id ?? 0)
            || ($confirmed['until'] ?? 0) < time()
        ) {
            throw new ProblemException(403, 'Forbidden', 'Confirm your password first (POST /v1/auth/confirm-password).', extensions: ['code' => 'password_required']);
        }
    }

    /**
     * Checks the password of the signed-in user like a sign-in: failed attempts count and lock the account, and a
     * success renews the id of the session, so the caller must send the cookies again.
     */
    public function verify(AdminApiContext $context, #[SensitiveParameter] string $password): bool
    {
        self::requireSession($context);
        /** @var Shopware_Components_Auth $auth */
        $auth = $this->container->get('auth');

        return $auth->isPasswordValid((string) ($context->getIdentity()->username ?? ''), $password);
    }

    /**
     * @return bool false if the password is wrong
     */
    public function confirm(AdminApiContext $context, #[SensitiveParameter] string $password): bool
    {
        $valid = $this->verify($context, $password);
        $context->getSession()?->set(self::SESSION_KEY, $valid ? ['user' => (int) ($context->getIdentity()->id ?? 0), 'until' => time() + self::SECONDS] : null);

        return $valid;
    }

    private static function requireSession(AdminApiContext $context): void
    {
        if ($context->getIntegrationTokenId() !== null || $context->getSession() === null) {
            throw new ProblemException(403, 'Forbidden', 'This action needs a signed-in user, it is not possible with an access token.', extensions: ['code' => 'session_required']);
        }
    }
}
