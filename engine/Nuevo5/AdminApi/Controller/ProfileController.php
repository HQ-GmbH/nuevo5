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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\BackendUserInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Password\Manager;
use Shopware\Models\Shop\Locale;
use Shopware\Models\User\User;
use Shopware_Components_Auth;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Own profile of every signed-in user (language, password) and the password confirmation for critical actions
 * ({@see PasswordConfirmation}). Not available with an access token.
 */
final class ProfileController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Manager $passwordEncoder,
        private readonly BackendUserInput $input,
        private readonly PasswordConfirmation $confirmation,
        private readonly BackendSessionManager $sessionManager,
        private readonly ContainerInterface $container,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/profile', methods: ['GET'], name: 'profile.get', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function get(Request $request, AdminApiContext $context): array
    {
        return $this->load(self::userId($context));
    }

    /**
     * Changes the language of both backends for this user, at once and for the next sign-in.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/profile', methods: ['PUT'], name: 'profile.update', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = self::userId($context);
        $localeId = JsonBody::decode($request)['localeId'] ?? null;
        $user = $this->user($id);
        $code = $this->input->localeError($localeId, (int) $user->getLocaleId());
        if ($code !== null || !\is_int($localeId)) {
            throw ProblemException::invalidFields([['field' => 'localeId', 'code' => $code ?? 'type']]);
        }
        $user->setLocaleId($localeId);
        $this->models->flush();

        $identity = $context->getIdentity();
        if ($identity !== null) {
            $identity->localeID = $localeId;
            $identity->locale = $this->models->find(Locale::class, $localeId);
            /** @var Shopware_Components_Auth $auth */
            $auth = $this->container->get('auth');
            $auth->getStorage()->write($identity);
        }

        return $this->load($id);
    }

    /**
     * Sets a new password. Only this session continues, with a new id; all others of the user end.
     */
    #[AdminRoute(path: '/profile/password', methods: ['POST'], name: 'profile.password', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function password(Request $request, AdminApiContext $context): Response
    {
        $id = self::userId($context);
        $body = JsonBody::decode($request);
        $current = JsonBody::string($body, 'currentPassword', 4096);
        $password = $body['newPassword'] ?? null;
        $code = BackendUserInput::passwordError($password);
        if ($code === null && $password === $current) {
            $code = 'unchanged';
        }
        if ($code !== null) {
            throw ProblemException::invalidFields([['field' => 'newPassword', 'code' => $code]]);
        }
        \assert(\is_string($password));
        if (!$this->confirmation->verify($context, $current)) {
            throw ProblemException::invalidFields([['field' => 'currentPassword', 'code' => 'wrong']]);
        }

        $user = $this->user($id);
        $encoder = $this->passwordEncoder->getDefaultPasswordEncoderName();
        $user->setPassword($this->passwordEncoder->encodePassword($password, $encoder));
        $user->setEncoder($encoder);
        $this->models->flush();

        return $this->withSession(ResponseFactory::noContent(), $request, $context);
    }

    /**
     * Confirms the own password; critical actions are possible for the next minutes.
     */
    #[AdminRoute(path: '/auth/confirm-password', methods: ['POST'], name: 'auth.confirm_password', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function confirm(Request $request, AdminApiContext $context): Response
    {
        $password = JsonBody::string(JsonBody::decode($request), 'password', 4096);
        if (!$this->confirmation->confirm($context, $password)) {
            throw ProblemException::invalidFields([['field' => 'password', 'code' => 'wrong']]);
        }

        return $this->withSession(ResponseFactory::json(['validSeconds' => PasswordConfirmation::SECONDS]), $request, $context);
    }

    /**
     * Checking the password renewed the session id: both backends need the new cookie.
     */
    private function withSession(Response $response, Request $request, AdminApiContext $context): Response
    {
        $session = $context->getSession();
        if ($session !== null) {
            $this->sessionManager->addApiCookie($request, $response, $session->getId());
            $this->sessionManager->addLegacyBackendCookie($request, $response, $session->getId());
        }

        return $response;
    }

    private static function userId(AdminApiContext $context): int
    {
        if ($context->getIntegrationTokenId() !== null) {
            throw new ProblemException(403, 'Forbidden', 'An access token has no profile.', extensions: ['code' => 'session_required']);
        }

        return (int) ($context->getIdentity()->id ?? 0);
    }

    private function user(int $id): User
    {
        $user = $this->models->find(User::class, $id);
        if (!$user instanceof User) {
            throw ProblemException::notFound('Unknown user.');
        }
        // As the check of the password writes to the same row
        $this->models->refresh($user);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT u.username, u.name, u.email, u.localeID, r.name AS role, r.description
             FROM s_core_auth u LEFT JOIN s_core_auth_roles r ON r.id = u.roleID WHERE u.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown user.');
        }

        return [
            'id' => $id,
            'username' => (string) $row['username'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'role' => $row['role'] !== null ? (string) $row['role'] : null,
            'roleDescription' => (string) ($row['description'] ?? ''),
            'localeId' => (int) $row['localeID'],
            'locales' => $this->input->locales(),
            'minPasswordLength' => BackendUserInput::MIN_PASSWORD_LENGTH,
        ];
    }
}
