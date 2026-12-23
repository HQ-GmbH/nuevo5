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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Enlight_Event_EventArgs;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Nuevo5\Components\Acl\BackendAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\PrivilegeException;
use Shopware\Components\Api\Resource\User as UserResource;
use Shopware\Models\User\Role;
use Shopware\Models\User\User;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Backend users, own profile and password confirmation (docs/backend/users-roles.md).
 */
class BackendUserApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const MANAGE = ['usermanager' => ['read', 'create', 'update', 'delete']];

    private const SECRET = 'n5-Geheim-4711';

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('users-roles');
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>|null}>
     */
    public static function criticalActions(): iterable
    {
        yield 'create user' => ['POST', '/v1/users', []];
        yield 'change user' => ['PUT', '/v1/users/{user}', ['changed' => null]];
        yield 'delete user' => ['DELETE', '/v1/users/{user}', null];
        yield 'delete users' => ['POST', '/v1/users/delete', ['ids' => [999999]]];
        yield 'unlock user' => ['POST', '/v1/users/{user}/unlock', null];
        yield 'create API key' => ['POST', '/v1/users/{user}/api-key', null];
        yield 'delete API key' => ['DELETE', '/v1/users/{user}/api-key', null];
        yield 'create role' => ['POST', '/v1/roles', ['name' => 'x']];
        yield 'change role' => ['PUT', '/v1/roles/{role}', ['changed' => null]];
        yield 'delete role' => ['DELETE', '/v1/roles/{role}', null];
        yield 'change rights' => ['PUT', '/v1/roles/{role}/privileges', ['changed' => null, 'resources' => [], 'privileges' => []]];
        yield 'create access token' => ['POST', '/v1/integration-tokens', ['name' => 'x', 'roleId' => 1]];
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('criticalActions')]
    public function testCriticalActionsNeedThePassword(string $method, string $path, ?array $body): void
    {
        $roleId = $this->createBackendRole([]);
        $userId = $this->createBackendUser('n5_target', self::SECRET, $roleId);
        $path = strtr($path, ['{user}' => (string) $userId, '{role}' => (string) $roleId]);

        $this->signIn();
        static::assertSame('password_required', $this->requestJson(403, $method, $path, $body)['code'] ?? null);

        // A wrong password does not count, a confirmation ends after some minutes
        static::assertSame([['field' => 'password', 'code' => 'wrong']], $this->requestJson(422, 'POST', '/v1/auth/confirm-password', ['password' => 'wrong'])['errors']);
        static::assertSame('password_required', $this->requestJson(403, $method, $path, $body)['code'] ?? null);
        $this->confirmPassword();
        $session = $this->getContainer()->get('backendsession');
        $confirmed = $session->get('nuevo5PasswordConfirmed');
        static::assertIsArray($confirmed);
        $session->set('nuevo5PasswordConfirmed', ['until' => time() - 1] + $confirmed);
        static::assertSame('password_required', $this->requestJson(403, $method, $path, $body)['code'] ?? null);

        // An access token has no password
        $token = $this->getContainer()->get(IntegrationTokenRepository::class)->create('n5', 1, null, null)['token'];
        $this->requestJson(403, $method, $path, $body, signedIn: false, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    }

    public function testConfirmationBelongsToTheUser(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $confirmed = $this->getContainer()->get('backendsession')->get('nuevo5PasswordConfirmed');
        $this->signInWithPrivileges(self::MANAGE);
        $this->getContainer()->get('backendsession')->set('nuevo5PasswordConfirmed', $confirmed);
        static::assertSame('password_required', $this->requestJson(403, 'POST', '/v1/users', [])['code'] ?? null);
    }

    public function testWrongPasswordsLockTheAccount(): void
    {
        $id = $this->signInWithPrivileges([]);
        for ($i = 0; $i < 5; ++$i) {
            $this->requestJson(422, 'POST', '/v1/auth/confirm-password', ['password' => 'wrong']);
        }
        $row = $this->connection()->fetchAssociative('SELECT failedlogins, lockeduntil > NOW() AS locked FROM s_core_auth WHERE id = ?', [$id]);
        static::assertSame([5, 1], array_map(intval(...), array_values((array) $row)));
        $this->requestJson(401, 'GET', '/v1/profile');
    }

    public function testCreateChangeAndDelete(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $roleId = $this->createBackendRole(['customer' => ['read']]);
        $created = $this->requestJson(201, 'POST', '/v1/users', $this->input($roleId) + ['extendedEditor' => true]);
        $id = (int) $created['id'];
        static::assertSame(['n5_new_user', true, $roleId, true, false, true], [$created['username'], $created['active'], $created['roleId'], $created['extendedEditor'], $created['administrator'], $created['editable']]);
        static::assertSame($id, $this->requestJson(200, 'GET', '/v1/users/' . $id)['id']);
        $stored = $this->connection()->fetchAssociative('SELECT password, encoder FROM s_core_auth WHERE id = ?', [$id]);
        static::assertIsArray($stored);
        static::assertTrue($this->getContainer()->get('passwordencoder')->isPasswordValid(self::SECRET, $stored['password'], $stored['encoder']));
        $widget = (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM s_core_widgets WHERE name = 'swag-shopware-news-widget'");
        static::assertSame(min(1, $widget), (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_widget_views WHERE auth_id = ?', [$id]));

        // Conflict, then overwriting; only the fields sent change
        $this->connection()->update('s_core_auth', ['name' => 'Someone else'], ['id' => $id]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/users/' . $id, ['changed' => $created['changed'], 'email' => 'neu@example.org'])['code']);
        $saved = $this->requestJson(200, 'PUT', '/v1/users/' . $id, ['changed' => $created['changed'], 'force' => true, 'email' => 'neu@example.org', 'extendedEditor' => false]);
        static::assertSame(['neu@example.org', 'Someone else', false, false], [$saved['email'], $saved['name'], $saved['extendedEditor'], $saved['signedOut']]);

        $list = $this->requestJson(200, 'GET', '/v1/users?q=n5_new_user&filter[active]=true&filter[locked]=false&sort=-lastLogin');
        static::assertSame([$id], array_column($list['data'], 'id'));

        // Settings of the start page are removed with the user, blog articles stay without author
        $this->connection()->insert('s_core_auth_config', ['user_id' => $id, 'name' => 'n5', 'config' => '{}']);
        $this->connection()->insert('s_blog', ['title' => 'n5', 'author_id' => $id, 'active' => 0, 'short_description' => '', 'description' => '', 'display_date' => '2026-01-01 00:00:00', 'category_id' => 3, 'template' => '']);
        $blogId = (int) $this->connection()->lastInsertId();
        $used = $this->requestJson(409, 'DELETE', '/v1/users/' . $id);
        static::assertSame(['in_use', true, 'blog-article'], [$used['code'], $used['forceable'], $used['usages'][0]['type']]);
        $failed = $this->requestJson(200, 'POST', '/v1/users/delete', ['ids' => [$id]])['failed'];
        static::assertSame([$id, 'in_use', true, 'blog-article'], [$failed[0]['id'], $failed[0]['code'], $failed[0]['forceable'], $failed[0]['usages'][0]['type']]);
        // The cached pages of the blog category show the name of the author
        $cacheIds = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$cacheIds): void {
            $cacheIds[] = $args->get('cacheId');
        };
        $this->getContainer()->get('events')->addListener('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        $this->requestJson(204, 'DELETE', '/v1/users/' . $id . '?force=1');
        static::assertContains('c3', $cacheIds);
        static::assertNull($this->connection()->fetchOne('SELECT author_id FROM s_blog WHERE id = ?', [$blogId]));
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_widget_views WHERE auth_id = ?', [$id]));
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_auth_config WHERE user_id = ?', [$id]));
        $this->requestJson(404, 'GET', '/v1/users/' . $id);
        $this->requestJson(404, 'DELETE', '/v1/users/' . $id);
    }

    public function testInputIsChecked(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $roleId = $this->createBackendRole([]);
        static::assertSame(
            ['email', 'localeId', 'name', 'password', 'roleId', 'username'],
            $this->errorFields($this->requestJson(422, 'POST', '/v1/users', []))
        );
        foreach ([
            ['username', 'demo', 'taken'],
            ['username', '  ', 'required'],
            ['username', "a\nb", 'invalid'],
            ['username', str_repeat('a', 256), 'length'],
            ['email', 'no address', 'invalid'],
            ['password', 'short', 'length'],
            ['password', 12345678, 'type'],
            ['roleId', 999999, 'unknown'],
            ['roleId', '1', 'type'],
            ['localeId', 999999, 'unknown'],
            ['active', 1, 'type'],
        ] as [$field, $value, $code]) {
            $answer = $this->requestJson(422, 'POST', '/v1/users', [$field => $value] + $this->input($roleId));
            static::assertSame([['field' => $field, 'code' => $code]], $answer['errors']);
        }
        static::assertSame(0, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM s_core_auth WHERE username = 'n5_new_user'"));
    }

    public function testNobodyGivesOrManagesMoreRightsThanTheOwnOnes(): void
    {
        $bigger = $this->createBackendRole(['customer' => ['read', 'delete']]);
        $smaller = $this->createBackendRole(['customer' => ['read']]);
        $whole = $this->createBackendRole([]);
        $this->connection()->insert('s_core_acl_roles', ['roleID' => $whole, 'resourceID' => (int) $this->connection()->fetchOne("SELECT id FROM s_core_acl_resources WHERE name = 'customer'"), 'privilegeID' => null]);
        $child = $this->createBackendRole([]);
        $this->connection()->update('s_core_auth_roles', ['parentID' => 1], ['id' => $child]);
        $target = $this->createBackendUser('n5_bigger', self::SECRET, $bigger);
        $own = $this->createBackendUser('n5_smaller', self::SECRET, $smaller);
        $me = $this->signInWithPrivileges(self::MANAGE + ['customer' => ['read']]);
        $this->confirmPassword();

        foreach ([1, $bigger, $whole, $child] as $roleId) {
            static::assertSame('role_exceeds', $this->requestJson(403, 'POST', '/v1/users', $this->input($roleId))['code']);
            static::assertSame('role_exceeds', $this->requestJson(403, 'PUT', '/v1/users/' . $own, ['changed' => null, 'force' => true, 'roleId' => $roleId])['code']);
            static::assertSame('role_exceeds', $this->requestJson(403, 'PUT', '/v1/users/' . $me, ['changed' => null, 'force' => true, 'roleId' => $roleId])['code']);
            static::assertSame('role_exceeds', $this->requestJson(403, 'POST', '/v1/integration-tokens', ['name' => 'n5', 'roleId' => $roleId])['code']);
        }
        foreach ([
            ['PUT', '', ['changed' => null, 'force' => true, 'password' => 'n5-other-secret']],
            ['PUT', '', ['changed' => null, 'force' => true, 'roleId' => $smaller]],
            ['DELETE', '', null],
            ['POST', '/unlock', null],
            ['POST', '/api-key', null],
            ['DELETE', '/api-key', null],
        ] as [$method, $path, $body]) {
            static::assertSame('role_exceeds', $this->requestJson(403, $method, '/v1/users/' . $target . $path, $body)['code']);
        }
        static::assertSame([['id' => $target, 'code' => 'role_exceeds']], $this->requestJson(200, 'POST', '/v1/users/delete', ['ids' => [$target]])['failed']);
        static::assertSame($bigger, (int) $this->connection()->fetchOne('SELECT roleID FROM s_core_auth WHERE id = ?', [$target]));
        static::assertFalse($this->requestJson(200, 'GET', '/v1/users/' . $target)['editable']);
        $assignable = array_column($this->requestJson(200, 'GET', '/v1/users/form-options')['roles'], 'assignable', 'id');
        static::assertSame([false, false, false, false, true], [$assignable[1], $assignable[$bigger], $assignable[$whole], $assignable[$child], $assignable[$smaller]]);

        // With the rights of the role everything is possible
        $this->requestJson(201, 'POST', '/v1/users', $this->input($smaller));
        $this->requestJson(201, 'POST', '/v1/integration-tokens', ['name' => 'n5', 'roleId' => $smaller]);
        $this->requestJson(204, 'DELETE', '/v1/users/' . $own);
    }

    public function testRightsAreThoseOfTheDatabaseNotOfTheSession(): void
    {
        $me = $this->signInWithPrivileges(self::MANAGE + ['customer' => ['read']]);
        $this->confirmPassword();
        $role = $this->createBackendRole(['customer' => ['read']]);
        // Someone gives the signed-in user a smaller role in the meantime; the session keeps the previous one
        $this->connection()->update('s_core_auth', ['roleID' => $this->createBackendRole(self::MANAGE)], ['id' => $me]);
        static::assertSame('role_exceeds', $this->requestJson(403, 'POST', '/v1/users', $this->input($role))['code']);
    }

    public function testAnAdministratorAlwaysRemains(): void
    {
        $this->signIn();
        $me = (int) $this->connection()->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        $role = $this->createBackendRole([]);
        $second = $this->createBackendUser('n5_second_admin', self::SECRET, 1);
        $this->connection()->executeStatement('UPDATE s_core_auth SET active = 0 WHERE id NOT IN (?, ?)', [$me, $second]);
        $this->confirmPassword();

        // The own account cannot be deleted or deactivated at all
        static::assertSame('own_account', $this->requestJson(409, 'DELETE', '/v1/users/' . $me)['code']);
        static::assertSame('own_account', $this->requestJson(409, 'PUT', '/v1/users/' . $me, ['changed' => null, 'force' => true, 'active' => false])['code']);

        // The second administrator is the only one left once the first one is not active any more
        $this->connection()->update('s_core_auth_roles', ['parentID' => 1], ['id' => $role]);
        $this->connection()->update('s_core_auth', ['roleID' => $role], ['id' => $me]);
        $this->connection()->update('s_core_auth_roles', ['enabled' => 0], ['id' => $role]);
        foreach ([
            ['PUT', '/v1/users/' . $second, ['changed' => null, 'force' => true, 'active' => false]],
            ['PUT', '/v1/users/' . $second, ['changed' => null, 'force' => true, 'roleId' => $this->createBackendRole([])]],
            ['DELETE', '/v1/users/' . $second, null],
        ] as [$method, $path, $body]) {
            static::assertSame('last_admin', $this->requestJson(409, $method, $path, $body)['code'], $method);
        }
        static::assertSame([['id' => $second, 'code' => 'last_admin']], $this->requestJson(200, 'POST', '/v1/users/delete', ['ids' => [$second]])['failed']);
        static::assertSame([1, 1], array_map(intval(...), (array) $this->connection()->fetchNumeric('SELECT active, roleID FROM s_core_auth WHERE id = ?', [$second])));

        // A lock after failed sign-ins ends by itself, so a locked administrator counts
        $third = $this->createBackendUser('n5_third_admin', self::SECRET, 1);
        $this->connection()->executeStatement('UPDATE s_core_auth SET lockeduntil = NOW() + INTERVAL 1 HOUR WHERE id = ?', [$third]);
        $this->requestJson(204, 'DELETE', '/v1/users/' . $second);
    }

    /**
     * Two administrators who remove each other at the same time: the second change waits until the first one is done.
     */
    public function testChangesAtTheSameTimeWaitForEachOther(): void
    {
        // A connection of its own: the one of the shop wraps the shared PDO instance
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = DriverManager::getConnection(array_filter([
            'driver' => 'pdo_mysql',
            'host' => (string) $config['host'],
            'port' => (int) ($config['port'] ?? 0),
            'unix_socket' => (string) ($config['unix_socket'] ?? ''),
            'dbname' => (string) $config['dbname'],
            'user' => (string) $config['username'],
            'password' => (string) $config['password'],
        ]));
        $other->executeStatement('SET innodb_lock_wait_timeout = 1');
        $lock = 'SELECT id FROM s_core_auth_roles ORDER BY id FOR UPDATE';
        try {
            $other->executeQuery($lock)->fetchFirstColumn();
            $waited = $this->getContainer()->get(BackendAccess::class)->change(static function () use ($other, $lock): bool {
                try {
                    $other->executeQuery($lock)->fetchFirstColumn();
                } catch (LockWaitTimeoutException) {
                    return true;
                }

                return false;
            });
            static::assertTrue($waited);
        } finally {
            $other->close();
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function changes(): iterable
    {
        yield 'password' => [['password' => 'n5-another-secret'], true];
        yield 'state' => [['active' => false], true];
        yield 'user name' => [['username' => 'n5_renamed'], true];
        yield 'role' => [['roleId' => 0], true];
        yield 'name and same values' => [['name' => 'Other', 'active' => true, 'username' => 'n5_target'], false];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('changes')]
    public function testCriticalChangesEndTheSession(array $change, bool $ends): void
    {
        $id = $this->createBackendUser('n5_target', self::SECRET, $this->createBackendRole(['customer' => ['read']]));
        if (isset($change['roleId'])) {
            $change['roleId'] = $this->createBackendRole([]);
        }
        $this->signIn();
        $this->confirmPassword();
        $this->connection()->update('s_core_auth', ['sessionID' => 'n5-session'], ['id' => $id]);
        $answer = $this->requestJson(200, 'PUT', '/v1/users/' . $id, ['changed' => null, 'force' => true] + $change);
        static::assertSame($ends, $answer['signedOut']);
        static::assertSame($ends ? null : 'n5-session', $this->connection()->fetchOne('SELECT sessionID FROM s_core_auth WHERE id = ?', [$id]));
    }

    public function testAnEndedSessionIsNotAccepted(): void
    {
        $me = $this->signInWithPrivileges(self::MANAGE);
        $this->requestJson(200, 'GET', '/v1/profile');
        $this->confirmPassword();
        // Changing the own password in the user management ends the own session as well
        static::assertTrue($this->requestJson(200, 'PUT', '/v1/users/' . $me, ['changed' => null, 'force' => true, 'password' => self::SECRET])['signedOut']);
        $this->requestJson(401, 'GET', '/v1/profile');
    }

    public function testUnlock(): void
    {
        $id = $this->createBackendUser('n5_target', self::SECRET, $this->createBackendRole([]));
        $this->connection()->executeStatement('UPDATE s_core_auth SET failedlogins = 7, lockeduntil = NOW() + INTERVAL 1 HOUR WHERE id = ?', [$id]);
        $this->signIn();
        $this->confirmPassword();
        static::assertNotNull($this->requestJson(200, 'GET', '/v1/users/' . $id)['lockedUntil']);
        static::assertContains($id, array_column($this->requestJson(200, 'GET', '/v1/users?filter[locked]=true')['data'], 'id'));
        $this->requestJson(204, 'POST', '/v1/users/' . $id . '/unlock');
        $user = $this->requestJson(200, 'GET', '/v1/users/' . $id);
        static::assertSame([null, 0], [$user['lockedUntil'], $user['failedLogins']]);
        $this->requestJson(404, 'POST', '/v1/users/999999999/unlock');
    }

    public function testSecretsStayOnTheServer(): void
    {
        $handler = new TestHandler();
        $logger = $this->getContainer()->get('corelogger');
        static::assertInstanceOf(Logger::class, $logger);
        $logger->pushHandler($handler);
        try {
            $this->signIn();
            $this->confirmPassword();
            $answers = [$this->request('POST', '/v1/users', $this->input($this->createBackendRole([])))->getContent()];
            $id = (int) json_decode((string) $answers[0], true)['id'];
            $key = $this->requestJson(201, 'POST', '/v1/users/' . $id . '/api-key')['apiKey'];
            static::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $key);
            static::assertSame($key, $this->connection()->fetchOne('SELECT apiKey FROM s_core_auth WHERE id = ?', [$id]));
            $this->connection()->update('s_core_auth', ['sessionID' => 'n5-session-id'], ['id' => $id]);
            $hash = (string) $this->connection()->fetchOne('SELECT password FROM s_core_auth WHERE id = ?', [$id]);

            $answers[] = $this->request('GET', '/v1/users/' . $id)->getContent();
            $answers[] = $this->request('GET', '/v1/users?q=n5_new_user')->getContent();
            $answers[] = $this->request('PUT', '/v1/users/' . $id, ['changed' => null, 'password' => 'short-1'])->getContent();
            $answers[] = $this->request('PUT', '/v1/users/' . $id, ['changed' => null, 'force' => true, 'name' => 'Other'])->getContent();
            $answers[] = $this->request('POST', '/v1/auth/confirm-password', ['password' => self::SECRET])->getContent();
            $answers[] = $this->request('GET', '/v1/profile')->getContent();
            static::assertTrue($this->requestJson(200, 'GET', '/v1/users/' . $id)['apiAccess']);
            // The wrong password above took the confirmation back
            $this->confirmPassword();
            $this->requestJson(204, 'DELETE', '/v1/users/' . $id . '/api-key');
            static::assertFalse($this->requestJson(200, 'GET', '/v1/users/' . $id)['apiAccess']);

            $written = implode("\n", $answers) . json_encode(array_map(static fn ($record): string => print_r($record, true), $handler->getRecords()), \JSON_PARTIAL_OUTPUT_ON_ERROR);
            foreach ([self::SECRET, (string) $key, $hash, 'n5-session-id', 'short-1'] as $secret) {
                static::assertStringNotContainsString($secret, $written);
            }
        } finally {
            $logger->popHandler();
        }
    }

    public function testDeleteSeveral(): void
    {
        $role = $this->createBackendRole([]);
        $ids = [$this->createBackendUser('n5_a', self::SECRET, $role), $this->createBackendUser('n5_b', self::SECRET, $role)];
        $this->signIn();
        $me = (int) $this->connection()->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        $this->confirmPassword();
        $answer = $this->requestJson(200, 'POST', '/v1/users/delete', ['ids' => [...$ids, $me, 999999999]]);
        static::assertSame($ids, $answer['deleted']);
        static::assertSame([['id' => $me, 'code' => 'own_account'], ['id' => 999999999, 'code' => 'not_found']], $answer['failed']);
        $this->requestJson(400, 'POST', '/v1/users/delete', ['ids' => []]);
    }

    public function testProfile(): void
    {
        $id = $this->signInWithPrivileges([]);
        $profile = $this->requestJson(200, 'GET', '/v1/profile');
        static::assertSame([$id, 1], [$profile['id'], $profile['localeId']]);
        $locales = array_column($profile['locales'], 'locale', 'id');
        static::assertArrayHasKey(2, $locales);
        static::assertSame(2, $this->requestJson(200, 'PUT', '/v1/profile', ['localeId' => 2])['localeId']);
        static::assertSame($locales[2], $this->requestJson(200, 'GET', '/v1/me')['user']['locale']);
        $this->requestJson(422, 'PUT', '/v1/profile', ['localeId' => 999999]);
        $this->requestJson(422, 'PUT', '/v1/profile', ['localeId' => '2']);

        $token = $this->getContainer()->get(IntegrationTokenRepository::class)->create('n5', 1, null, null)['token'];
        $this->requestJson(403, 'GET', '/v1/profile', signedIn: false, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    }

    public function testOwnPassword(): void
    {
        $this->createBackendUser('n5_profile', self::SECRET, $this->createBackendRole([]));
        $this->signIn('n5_profile', self::SECRET);
        foreach ([
            [['currentPassword' => 'wrong', 'newPassword' => 'n5-another-secret'], 'currentPassword', 'wrong'],
            [['currentPassword' => self::SECRET, 'newPassword' => 'short'], 'newPassword', 'length'],
            [['currentPassword' => self::SECRET, 'newPassword' => self::SECRET], 'newPassword', 'unchanged'],
        ] as [$body, $field, $code]) {
            static::assertSame([['field' => $field, 'code' => $code]], $this->requestJson(422, 'POST', '/v1/profile/password', $body)['errors']);
        }
        $before = $this->getContainer()->get('backendsession')->getId();
        $response = $this->request('POST', '/v1/profile/password', ['currentPassword' => self::SECRET, 'newPassword' => 'n5-another-secret']);
        static::assertSame(204, $response->getStatusCode());

        // This session goes on with a new id, which both backends get; no other id is accepted any more
        $after = $this->getContainer()->get('backendsession')->getId();
        static::assertNotSame($before, $after);
        static::assertSame($after, $this->connection()->fetchOne("SELECT sessionID FROM s_core_auth WHERE username = 'n5_profile'"));
        static::assertCount(2, array_filter($response->headers->getCookies(), static fn ($cookie): bool => $cookie->getValue() === $after));
        $this->requestJson(200, 'GET', '/v1/profile');
        $this->signIn('n5_profile', 'n5-another-secret');
        $this->requestJson(401, 'POST', '/v1/auth/login', ['username' => 'n5_profile', 'password' => self::SECRET], signedIn: false);
    }

    /**
     * The REST API is a second way to the same users.
     */
    public function testRestApiFollowsTheSameRules(): void
    {
        $ownRole = $this->createBackendRole(self::MANAGE);
        $target = $this->createBackendUser('n5_target', self::SECRET, $this->createBackendRole([]));
        $admin = $this->createBackendUser('n5_admin', self::SECRET, 1);
        $this->connection()->update('s_core_auth', ['apiKey' => 'n5-admin-key'], ['id' => $admin]);
        $this->connection()->update('s_core_auth', ['sessionID' => 'n5-session'], ['id' => $target]);
        $this->getContainer()->reset('acl');
        $resource = $this->getContainer()->get(UserResource::class);
        $resource->setAcl($this->getContainer()->get('acl'));
        $role = $this->getContainer()->get('models')->find(Role::class, $ownRole);
        static::assertInstanceOf(Role::class, $role);
        $resource->setRole($role);

        foreach ([
            static fn () => $resource->create(['username' => 'n5_rest', 'password' => self::SECRET, 'name' => 'n5', 'email' => 'n5@example.org', 'roleId' => 1]),
            static fn () => $resource->update($target, ['roleId' => 1]),
            static fn () => $resource->update($admin, ['password' => 'n5-another-secret']),
            static fn () => $resource->delete($admin),
        ] as $index => $call) {
            try {
                $call();
                static::fail('Call ' . $index . ' was not refused');
            } catch (PrivilegeException) {
                static::addToAssertionCount(1);
            }
            $this->getContainer()->get('models')->clear();
        }
        $users = array_column($resource->getList(0, 1000)['data'], null, 'id');
        foreach ([$admin, $target] as $id) {
            foreach ([(array) $resource->getOne($id), $users[$id]] as $user) {
                static::assertSame([$id], [$user['id']]);
                static::assertSame([], array_intersect(['apiKey', 'sessionId', 'password', 'encoder'], array_keys($user)));
            }
        }
        static::assertSame(1, $resource->getList(0, 1000, ['id' => $target], [['property' => 'username', 'direction' => 'ASC']])['total']);
        foreach ([
            [['apiKey' => 'n5-admin-key'], []],
            [[['property' => 'user.password', 'value' => 'n5']], []],
            [[], [['property' => 'sessionId', 'direction' => 'ASC']]],
        ] as [$filter, $sort]) {
            try {
                $resource->getList(0, 1000, $filter, $sort);
                static::fail('The list was made');
            } catch (CustomValidationException) {
                static::addToAssertionCount(1);
            }
        }

        // Objects for PHP code: emptied without the right to see them, and never saved like that
        $resource->setResultMode(UserResource::HYDRATE_OBJECT);
        $object = $resource->getOne($admin);
        static::assertInstanceOf(User::class, $object);
        static::assertSame('', (string) $object->getApiKey());
        $this->getContainer()->get('models')->flush();
        static::assertSame('n5-admin-key', $this->connection()->fetchOne('SELECT apiKey FROM s_core_auth WHERE id = ?', [$admin]));
        $resource->setResultMode(UserResource::HYDRATE_ARRAY);

        // Only the fields sent change: password and language stay, and with them the session
        $login = 'SELECT password, encoder, localeID, sessionID FROM s_core_auth WHERE id = ?';
        $before = $this->connection()->fetchAssociative($login, [$target]);
        $resource->update($target, ['name' => 'n5 only the name', 'encoder' => 'md5']);
        static::assertSame($before, $this->connection()->fetchAssociative($login, [$target]));
        $resource->update($target, ['active' => false]);
        static::assertNull($this->connection()->fetchOne('SELECT sessionID FROM s_core_auth WHERE id = ?', [$target]));

        $this->connection()->executeStatement('UPDATE s_core_auth SET active = 0 WHERE id <> ?', [$admin]);
        $this->getContainer()->get('models')->clear();
        $adminRole = $this->getContainer()->get('models')->find(Role::class, 1);
        static::assertInstanceOf(Role::class, $adminRole);
        $resource->setRole($adminRole);
        $this->expectException(CustomValidationException::class);
        $resource->delete($admin);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(int $roleId): array
    {
        return ['username' => 'n5_new_user', 'name' => 'Erika Beispiel', 'email' => 'erika@example.org', 'roleId' => $roleId, 'localeId' => 1, 'password' => self::SECRET];
    }

    /**
     * @param array<string, mixed> $problem
     *
     * @return list<string>
     */
    private function errorFields(array $problem): array
    {
        $fields = array_column($problem['errors'], 'field');
        sort($fields);

        return $fields;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
