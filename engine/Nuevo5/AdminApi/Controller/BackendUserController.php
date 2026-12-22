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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\BackendUserInput;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AccessActor;
use Nuevo5\AdminApi\Security\AccessGuard;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Acl\BackendAccess;
use SensitiveParameter;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Password\Manager;
use Shopware\Models\Blog\Blog;
use Shopware\Models\User\Role;
use Shopware\Models\User\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users of the backend (docs/backend/users-roles.md): list, details, changing, unlocking, access to the REST API.
 *
 * Every change needs a session and the confirmed password and goes through {@see AccessGuard}: a user can only be
 * managed by someone who has all rights of the user's role, and one administrator always remains. Password hash, API
 * key and session id never leave the server; a new API key is shown once.
 */
final class BackendUserController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_DELETE = 100;

    private const LOCKED = '(u.lockeduntil IS NOT NULL AND u.lockeduntil > NOW())';

    private const API_ACCESS = "(u.apiKey IS NOT NULL AND u.apiKey <> '')";

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Manager $passwordEncoder,
        private readonly AccessGuard $guard,
        private readonly BackendAccess $access,
        private readonly BackendUserInput $input,
        private readonly AttributeForm $attributeForm,
        private readonly UsageCheck $usages,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/users/schema', methods: ['GET'], name: 'users.schema', acl: 'usermanager:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    #[AdminRoute(path: '/users', methods: ['GET'], name: 'users.list', acl: 'usermanager:read', query: ['limit', 'page', 'after', 'sort', 'filter', 'q'])]
    #[ListExport('benutzer', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'u.id',
                'u.username',
                'u.name',
                'u.email',
                'u.active',
                'u.roleID AS role_id',
                'r.name AS role',
                'l.locale',
                'u.lastlogin',
                self::LOCKED . ' AS locked',
                self::API_ACCESS . ' AS api_access'
            )
            ->from('s_core_auth', 'u')
            ->leftJoin('u', 's_core_auth_roles', 'r', 'r.id = u.roleID')
            ->leftJoin('u', 's_core_locales', 'l', 'l.id = u.localeID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $actor = $this->guard->actor($context);
        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                'id' => (int) $row['id'],
                'username' => (string) $row['username'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'active' => (int) $row['active'] === 1,
                'roleId' => (int) $row['role_id'],
                'role' => $row['role'] !== null ? (string) $row['role'] : null,
                'locale' => $row['locale'] !== null ? (string) $row['locale'] : null,
                'lastLogin' => self::date($row['lastlogin']),
                'locked' => (int) $row['locked'] === 1,
                'apiAccess' => (int) $row['api_access'] === 1,
                'administrator' => $actor->rights->isAdministrator((int) $row['role_id']),
                'editable' => $actor->covers((int) $row['role_id']),
                'self' => (int) $row['id'] === $actor->userId,
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Roles, languages and free text fields for the form.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/users/form-options', methods: ['GET'], name: 'users.form_options', acl: 'usermanager:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $actor = $this->guard->actor($context);

        return [
            'roles' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'enabled' => (int) $row['enabled'] === 1,
                'administrator' => $actor->rights->isAdministrator((int) $row['id']),
                // Roles with rights the user does not have cannot be assigned
                'assignable' => $actor->covers((int) $row['id']),
            ], $this->connection->fetchAllAssociative('SELECT id, name, description, enabled FROM s_core_auth_roles ORDER BY name, id')),
            'locales' => $this->input->locales(),
            'minPasswordLength' => BackendUserInput::MIN_PASSWORD_LENGTH,
            'attributes' => $this->attributeForm->describe(BackendUserInput::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/users/{id}', methods: ['GET'], name: 'users.detail', acl: 'usermanager:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $this->guard->actor($context), $context);
    }

    #[AdminRoute(path: '/users', methods: ['POST'], name: 'users.create', acl: 'usermanager:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $id = $this->guard->change($context, function (AccessActor $actor) use ($body, $context): int {
            $checked = $this->input->check($body, null, [], $context);
            if (isset($checked['user']['roleId'])) {
                $actor->assertCovers($checked['user']['roleId']);
            }
            if ($checked['errors'] !== []) {
                throw ProblemException::invalidFields($checked['errors']);
            }
            $user = new User();
            $this->save($user, $checked['user'] + ['active' => true]);
            $id = (int) $user->getId();
            $this->attributeForm->persist(BackendUserInput::ATTRIBUTE_TABLE, $id, $checked['attributes']);
            // The news widget on the start page, as the Ext JS backend creates it
            $this->connection->executeStatement(
                'INSERT INTO s_core_widget_views (widget_id, auth_id) SELECT id, ? FROM s_core_widgets WHERE name = ? LIMIT 1',
                [$id, 'swag-shopware-news-widget']
            );

            return $id;
        });

        return ResponseFactory::json($this->load($id, $this->guard->actor($context), $context), 201);
    }

    /**
     * Changes the fields sent. A new password, role, state or user name ends the sessions of the user, also the own one.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/users/{id}', methods: ['PUT'], name: 'users.update', acl: 'usermanager:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);

        return $this->guard->change($context, function (AccessActor $actor) use ($id, $body, $context): array {
            $user = $this->manageable($id, $actor);
            $current = $this->load($id, $actor, $context);
            $body = ChangeGuard::check((string) $current['changed'], $body, 'The user was changed in the meantime.');
            $checked = $this->input->check($body, $id, $current, $context);
            $input = $checked['user'];
            if (isset($input['roleId']) && $input['roleId'] !== $current['roleId']) {
                $actor->assertCovers($input['roleId']);
            }
            if ($id === $actor->userId) {
                if (($input['active'] ?? true) === false) {
                    throw self::conflict('own_account', 'You cannot deactivate your own account.');
                }
                if (isset($input['roleId']) && $this->connection->fetchOne('SELECT id FROM s_core_auth_roles WHERE id = ? AND enabled = 1', [$input['roleId']]) === false) {
                    $checked['errors'][] = ['field' => 'roleId', 'code' => 'disabled'];
                }
            }
            if ($checked['errors'] !== []) {
                throw ProblemException::invalidFields($checked['errors']);
            }
            $this->save($user, $input);
            $this->attributeForm->persist(BackendUserInput::ATTRIBUTE_TABLE, $id, $checked['attributes']);

            $changes = array_filter(
                array_intersect_key($input, ['roleId' => 1, 'active' => 1, 'username' => 1, 'password' => 1]),
                static fn (mixed $value, string $field): bool => $field === 'password' || $value !== $current[$field],
                \ARRAY_FILTER_USE_BOTH
            );
            if ($changes !== []) {
                $this->access->endSessions([$id]);
            }

            return ['signedOut' => $changes !== []] + $this->load($id, $actor, $context);
        });
    }

    /**
     * Ends the lock after failed sign-ins.
     */
    #[AdminRoute(path: '/users/{id}/unlock', methods: ['POST'], name: 'users.unlock', acl: 'usermanager:update', requirements: self::ID)]
    public function unlock(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->guard->change($context, function (AccessActor $actor) use ($id): void {
            $this->manageable($id, $actor);
            $this->connection->executeStatement('UPDATE s_core_auth SET lockeduntil = NOW(), failedlogins = 0 WHERE id = ?', [$id]);
        });

        return ResponseFactory::noContent();
    }

    /**
     * Creates a new key for the REST API, which replaces the previous one. The answer contains it once.
     */
    #[AdminRoute(path: '/users/{id}/api-key', methods: ['POST'], name: 'users.api_key_create', acl: 'usermanager:update', requirements: self::ID)]
    public function createApiKey(Request $request, AdminApiContext $context): Response
    {
        $key = bin2hex(random_bytes(20));
        $this->setApiKey((int) $request->attributes->get('id'), $key, $context);

        return ResponseFactory::json(['apiKey' => $key], 201);
    }

    #[AdminRoute(path: '/users/{id}/api-key', methods: ['DELETE'], name: 'users.api_key_delete', acl: 'usermanager:update', requirements: self::ID)]
    public function deleteApiKey(Request $request, AdminApiContext $context): Response
    {
        $this->setApiKey((int) $request->attributes->get('id'), null, $context);

        return ResponseFactory::noContent();
    }

    /**
     * Deletes a user. Blog articles of the user stay, but lose their author (409 "in_use" without force=1).
     */
    #[AdminRoute(path: '/users/{id}', methods: ['DELETE'], name: 'users.delete', acl: 'usermanager:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') ?? false;
        $this->refreshBlog($this->guard->change($context, fn (AccessActor $actor): array => $this->remove($id, $force, $actor, $context)));

        return ResponseFactory::noContent();
    }

    /**
     * Deletes several users one by one. Those that cannot be deleted stay and are reported with the reason, with code
     * "in_use" also with the usages.
     *
     * @return array{deleted: list<int>, failed: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/users/delete', methods: ['POST'], name: 'users.delete_many', acl: 'usermanager:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $ids = $body['ids'] ?? null;
        $force = $body['force'] ?? false;
        if (!\is_array($ids) || !array_is_list($ids) || $ids === [] || \count($ids) > self::MAX_DELETE
            || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            throw ProblemException::badRequest(sprintf('"ids" must be a list of 1 to %d user ids.', self::MAX_DELETE));
        }
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $result = ['deleted' => [], 'failed' => []];
        $blogCategories = [];
        foreach (array_values(array_unique($ids)) as $id) {
            try {
                array_push($blogCategories, ...$this->guard->change($context, fn (AccessActor $actor): array => $this->remove($id, $force, $actor, $context)));
                $result['deleted'][] = $id;
            } catch (ProblemException $problem) {
                $details = $problem->toArray();
                $code = $details['code'] ?? ($problem->getStatus() === 404 ? 'not_found' : null);
                // Without confirmed password nothing is deleted at all
                if (!\is_string($code) || $code === 'password_required' || $code === 'session_required') {
                    throw $problem;
                }
                $result['failed'][] = ['id' => $id, 'code' => $code] + array_intersect_key($details, ['forceable' => true, 'suggestion' => true, 'usages' => true]);
            }
        }
        $this->refreshBlog($blogCategories);

        return $result;
    }

    /**
     * @return list<int> categories of the blog articles that lost their author
     */
    private function remove(int $id, bool $force, AccessActor $actor, AdminApiContext $context): array
    {
        $user = $this->manageable($id, $actor);
        if ($id === $actor->userId) {
            throw self::conflict('own_account', 'You cannot delete your own account.');
        }
        $this->usages->assertDeletable('user', $id, $force, $context);
        $categories = [];
        foreach ($this->models->getRepository(Blog::class)->findBy(['authorId' => $id]) as $article) {
            $article->setAuthor(null);
            $categories[] = (int) $article->getCategoryId();
        }
        $this->connection->executeStatement('DELETE FROM s_core_widget_views WHERE auth_id = ?', [$id]);
        $this->connection->executeStatement('DELETE FROM s_core_auth_config WHERE user_id = ?', [$id]);
        $this->models->remove($user);
        $this->models->flush();

        return $categories;
    }

    /**
     * The cached pages of the blog show the name of the author.
     *
     * @param list<int> $categories
     */
    private function refreshBlog(array $categories): void
    {
        foreach (array_unique($categories) as $categoryId) {
            $this->refresh->category($categoryId);
        }
    }

    private function setApiKey(int $id, #[SensitiveParameter] ?string $key, AdminApiContext $context): void
    {
        $this->guard->change($context, function (AccessActor $actor) use ($id, $key): void {
            $user = $this->manageable($id, $actor);
            $user->setApiKey($key);
            $this->models->flush();
        });
    }

    /**
     * The user as stored now, if the actor has all rights of the user's role.
     */
    private function manageable(int $id, AccessActor $actor): User
    {
        $user = $this->models->find(User::class, $id);
        if (!$user instanceof User || $this->connection->fetchOne('SELECT id FROM s_core_auth WHERE id = ?', [$id]) === false) {
            throw ProblemException::notFound('Unknown user.');
        }
        $this->models->refresh($user);
        $actor->assertCovers((int) $user->getRoleId());

        return $user;
    }

    /**
     * @param array<string, mixed> $input checked values
     */
    private function save(User $user, array $input): void
    {
        if (isset($input['password'])) {
            $encoder = $this->passwordEncoder->getDefaultPasswordEncoderName();
            $input['password'] = $this->passwordEncoder->encodePassword((string) $input['password'], $encoder);
            $input['encoder'] = $encoder;
        }
        if (isset($input['active'])) {
            $input['active'] = (int) $input['active'];
        }
        if (isset($input['roleId'])) {
            $role = $this->models->find(Role::class, $input['roleId']);
            if (!$role instanceof Role) {
                throw ProblemException::invalidFields([['field' => 'roleId', 'code' => 'unknown']]);
            }
            $user->setRole($role);
        }
        $user->fromArray($input);
        $this->models->persist($user);
        try {
            $this->models->flush();
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::invalidFields([['field' => 'username', 'code' => 'taken']]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AccessActor $actor, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT u.id, u.username, u.name, u.email, u.active, u.roleID, r.name AS role, u.localeID, u.lastlogin, u.failedlogins,
                    IF(' . self::LOCKED . ', u.lockeduntil, NULL) AS locked_until, ' . self::API_ACCESS . ' AS api_access,
                    u.extended_editor, u.disabled_cache,
                    (SELECT COUNT(*) FROM s_nuevo5_admin_api_token t WHERE t.created_by = u.id AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > NOW())) AS tokens
             FROM s_core_auth u
             LEFT JOIN s_core_auth_roles r ON r.id = u.roleID
             WHERE u.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown user.');
        }
        $fields = $this->attributeForm->describe(BackendUserInput::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
        $editable = [
            'username' => (string) $row['username'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'active' => (int) $row['active'] === 1,
            'roleId' => (int) $row['roleID'],
            'localeId' => (int) $row['localeID'],
            'extendedEditor' => (int) $row['extended_editor'] === 1,
            'disabledCache' => (int) $row['disabled_cache'] === 1,
            'attributes' => $this->attributeForm->values(BackendUserInput::ATTRIBUTE_TABLE, $id, $fields),
        ];

        return ['id' => $id, 'changed' => ChangeGuard::fingerprint($editable), 'attributes' => (object) $editable['attributes']] + $editable + [
            'role' => $row['role'] !== null ? (string) $row['role'] : null,
            'administrator' => $actor->rights->isAdministrator((int) $row['roleID']),
            'editable' => $actor->covers((int) $row['roleID']),
            'self' => $id === $actor->userId,
            'lastLogin' => self::date($row['lastlogin']),
            'lockedUntil' => self::date($row['locked_until']),
            'failedLogins' => (int) $row['failedlogins'],
            'apiAccess' => (int) $row['api_access'] === 1,
            'activeTokens' => (int) $row['tokens'],
        ];
    }

    private static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'u.id', ListColumn::TYPE_INTEGER),
            new ListColumn('username', 'u.username', searchable: true),
            new ListColumn('name', 'u.name', searchable: true),
            new ListColumn('email', 'u.email', searchable: true),
            new ListColumn('active', 'u.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('roleId', 'u.roleID', ListColumn::TYPE_INTEGER),
            new ListColumn('role', 'r.name'),
            new ListColumn('locale', 'l.locale'),
            new ListColumn('lastLogin', 'u.lastlogin', ListColumn::TYPE_DATETIME),
            new ListColumn('locked', self::LOCKED, ListColumn::TYPE_BOOLEAN),
            new ListColumn('apiAccess', self::API_ACCESS, ListColumn::TYPE_BOOLEAN),
        ], 'username', 'u.id');
    }

    private static function conflict(string $code, string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') && !str_starts_with($value, '1970-01-01') ? (new DateTimeImmutable($value))->format(\DATE_ATOM) : null;
    }
}
