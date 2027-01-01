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

use Enlight_Components_Session_Namespace;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\Components\Auth\BackendIdentity;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Shopware\Components\Session\PdoSessionHandler;
use Shopware\Models\Shop\Locale;
use Shopware\Models\User\Role;
use Shopware_Components_Auth;
use Shopware_Components_Auth_Adapter_Default;
use stdClass;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * What the stored session of a signed-in backend user contains.
 */
class BackendSessionContentTest extends TestCase
{
    use AdminApiRequestTrait;

    private const API_KEY = 'n5sessionkeyn5sessionkeyn5sessionkey0001';

    private const SESSION_ID = 'nuevo5adminapitestsession0002';

    protected function tearDown(): void
    {
        $this->connection->delete('s_core_sessions_backend', ['id' => self::SESSION_ID]);
        parent::tearDown();
    }

    public function testStoredSessionHasNoLoginData(): void
    {
        $user = $this->signIn();
        $this->assertNoLoginData($user);

        $identity = $this->auth()->getIdentity();
        static::assertInstanceOf(stdClass::class, $identity);
        static::assertSame((int) $user['id'], (int) $identity->id);
        static::assertSame($user['username'], $identity->username);
        static::assertSame($user['email'], $identity->email);
        static::assertInstanceOf(Role::class, $identity->role);
        static::assertInstanceOf(Locale::class, $identity->locale);
        static::assertSame([], array_intersect(['password', 'encoder', 'apiKey'], array_keys(get_object_vars($identity))));
        static::assertStringNotContainsString(self::API_KEY, json_encode($identity, JSON_THROW_ON_ERROR));

        // The row itself lost nothing else
        $missing = array_diff(array_keys($user), array_keys(get_object_vars($identity)));
        sort($missing);
        static::assertSame(['apiKey', 'encoder', 'password'], $missing);
    }

    public function testPluginsStillReadTheFields(): void
    {
        $user = $this->signIn();
        $identity = $this->auth()->getIdentity();
        static::assertInstanceOf(BackendIdentity::class, $identity);

        static::assertTrue(isset($identity->password, $identity->apiKey));
        static::assertSame($user['password'], $identity->password);
        static::assertSame('bcrypt', $identity->encoder);
        static::assertSame(self::API_KEY, $identity->apiKey);

        $this->connection->update('s_core_auth', ['apiKey' => null], ['id' => (int) $user['id']]);
        static::assertNull($identity->apiKey, 'always the current value');
        static::assertFalse(isset($identity->apiKey));
        static::assertFalse(isset($identity->unknown));

        $identity->apiKey = self::API_KEY;
        $identity->ownField = 'plugin';
        static::assertSame('plugin', $identity->ownField);
        $this->assertNoLoginData($user);
        static::assertStringContainsString('ownField', $this->rawSession());
    }

    /**
     * The next request of a session from before the update.
     */
    public function testExistingSessionContinuesAndLosesTheFields(): void
    {
        $user = $this->signIn();
        $this->makeOldSession($user);

        static::assertSame(200, $this->send('GET', '/v1/me')->getStatusCode());
        $this->assertNoLoginData($user);
        $identity = $this->auth()->getIdentity();
        static::assertInstanceOf(BackendIdentity::class, $identity);
        static::assertInstanceOf(Role::class, $identity->role);
        static::assertSame('second', $identity->ssoToken, 'nobody could read this one again');
        static::assertSame($user['password'], $identity->password);
    }

    public function testClassicBackendContinuesAnExistingSession(): void
    {
        $user = $this->signIn();
        $this->makeOldSession($user);

        $auth = $this->auth();
        static::assertTrue($auth->refresh()->isValid());
        static::assertInstanceOf(Role::class, $auth->getIdentity()->role);
        $this->assertNoLoginData($user);
    }

    public function testPasswordIsCheckedAndChangedWithoutTheFields(): void
    {
        $user = $this->signIn();

        static::assertFalse($this->auth()->isPasswordValid($user['username'], 'wrong'));
        static::assertSame(200, $this->send('POST', '/v1/auth/confirm-password', ['password' => 'demo'])->getStatusCode());
        $this->assertNoLoginData($user);

        $new = 'n5-' . bin2hex(random_bytes(8));
        static::assertSame(204, $this->send('POST', '/v1/profile/password', ['currentPassword' => 'demo', 'newPassword' => $new])->getStatusCode());
        static::assertSame(200, $this->send('GET', '/v1/me')->getStatusCode());
        $changed = $this->user((int) $user['id']);
        static::assertNotSame($user['password'], $changed['password']);
        $this->assertNoLoginData($changed);
        static::assertSame($changed['password'], $this->auth()->getIdentity()->password);
        static::assertTrue($this->auth()->isPasswordValid($user['username'], $new));
    }

    /**
     * Both backends get the new id, otherwise one of them would sign the user out.
     */
    public function testACheckedPasswordRenewsTheSessionId(): void
    {
        $user = $this->signIn();
        $new = 'n5-' . bin2hex(random_bytes(8));
        foreach ([
            '/v1/auth/confirm-password' => ['password' => 'demo'],
            '/v1/profile/password' => ['currentPassword' => 'demo', 'newPassword' => $new],
        ] as $path => $body) {
            $before = $this->session()->getId();
            $response = $this->send('POST', $path, array_merge($body, [array_key_first($body) => 'wrong']));
            static::assertGreaterThanOrEqual(400, $response->getStatusCode());
            static::assertSame([], $response->headers->getCookies());
            static::assertSame($before, $this->session()->getId(), 'a wrong password changes nothing');

            $response = $this->send('POST', $path, $body);
            static::assertTrue($response->isSuccessful(), $path);
            $id = $this->session()->getId();
            static::assertNotSame($before, $id, $path);
            static::assertSame(
                ['/admin-api/' => $id, '/backend/' => $id],
                array_column(array_map(static fn (Cookie $cookie): array => [$cookie->getPath(), $cookie->getValue()], $response->headers->getCookies()), 1, 0),
                $path
            );
            static::assertSame($id, $this->user((int) $user['id'])['sessionID'], 'only the new session is valid');
        }
    }

    /**
     * A single sign-on writes its own object and completes it afterwards.
     */
    public function testObjectOfAPluginStaysTheSame(): void
    {
        $user = $this->signIn();
        $auth = $this->auth();
        $auth->clearIdentity();
        $object = (object) ($user + ['ssoToken' => 'kept']);
        $auth->getStorage()->write($object);
        $object->role = $this->getContainer()->get('models')->find(Role::class, $user['roleID']);

        static::assertSame($object, $auth->getIdentity());
        static::assertInstanceOf(Role::class, $auth->getIdentity()->role);
        static::assertSame('kept', $auth->getIdentity()->ssoToken);
        $this->assertNoLoginData($user);

        $this->nextRequest();
        static::assertSame($user['password'], $this->auth()->getIdentity()->password);
        static::assertSame('kept', $this->auth()->getIdentity()->ssoToken);
    }

    public function testAdapterStillReturnsNamedColumns(): void
    {
        $user = $this->signIn();
        $adapter = new Shopware_Components_Auth_Adapter_Default($this->session());
        $adapter->setIdentity($user['username']);
        $adapter->setCredential('demo');
        static::assertTrue($adapter->authenticate()->isValid());

        static::assertEquals((object) ['password' => $user['password']], $adapter->getResultRowObject(['password']));
        static::assertInstanceOf(BackendIdentity::class, $adapter->getResultRowObject());
    }

    /**
     * Columns that plugins add to the table. Only the object is tested: a new column would end the transaction of the test.
     */
    public function testLoginDataOfPluginsIsNotKept(): void
    {
        $identity = BackendIdentity::fromRow(['id' => 0, 'username' => 'demo', 'totp_secret' => 'a', 'google_2fa' => 'b', 'theme' => 'dark']);

        static::assertSame(['id' => 0, 'username' => 'demo', 'theme' => 'dark'], get_object_vars($identity));
        static::assertFalse(isset($identity->totp_secret));
    }

    /**
     * @return array<string, mixed>
     */
    private function signIn(): array
    {
        $this->loginWith([['overview', 'read']]);
        $id = (int) $this->auth()->getIdentity()->id;
        $this->connection->update('s_core_auth', ['apiKey' => self::API_KEY], ['id' => $id]);
        $username = (string) $this->auth()->getIdentity()->username;
        $this->signOut();
        // Again, now with an API key in the row
        $this->login($username);

        return $this->user($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function user(int $id): array
    {
        $user = $this->connection->fetchAssociative('SELECT * FROM s_core_auth WHERE id = ?', [$id]);
        static::assertIsArray($user);

        return $user;
    }

    /**
     * The identity as Shopware 5.7.20 stored it.
     *
     * @param array<string, mixed> $user
     */
    private function makeOldSession(array $user): void
    {
        $identity = $this->auth()->getIdentity();
        $this->session()->set('Auth', (object) ($user + ['role' => $identity->role, 'locale' => $identity->locale, 'ssoToken' => 'second']));
        static::assertStringContainsString(self::API_KEY, $this->rawSession());
        $this->nextRequest();
    }

    private function nextRequest(): void
    {
        $session = $this->session();
        $session->replace(unserialize(serialize($session->all())));
        $this->getContainer()->reset('auth');
        Shopware_Components_Auth::resetInstance();
    }

    /**
     * @param array<string, mixed> $user
     */
    private function assertNoLoginData(array $user): void
    {
        $raw = $this->rawSession();
        static::assertStringContainsString($user['username'], $raw);
        static::assertStringNotContainsString($user['password'], $raw);
        static::assertStringNotContainsString(self::API_KEY, $raw);
        static::assertStringNotContainsString('"encoder"', $raw);
    }

    /**
     * The tests keep the session in memory. This writes it like PHP at the end of a request and reads the table.
     */
    private function rawSession(): string
    {
        $handler = $this->createSaveHandler();
        $handler->open('', BackendSessionManager::SESSION_NAME);
        $handler->read(self::SESSION_ID);
        $handler->write(self::SESSION_ID, 'ShopwareBackend|' . serialize($this->session()->all()));
        $handler->close();

        $handler = $this->createSaveHandler();
        $handler->open('', BackendSessionManager::SESSION_NAME);
        $raw = $handler->read(self::SESSION_ID);
        $handler->close();
        static::assertIsString($raw);

        return $raw;
    }

    private function createSaveHandler(): PdoSessionHandler
    {
        $manager = $this->getContainer()->get(BackendSessionManager::class);
        $handler = (new ReflectionMethod($manager, 'createSaveHandler'))->invoke($manager);
        static::assertInstanceOf(PdoSessionHandler::class, $handler);

        return $handler;
    }

    private function session(): Enlight_Components_Session_Namespace
    {
        $session = $this->getContainer()->get('backendsession');
        static::assertInstanceOf(Enlight_Components_Session_Namespace::class, $session);

        return $session;
    }

    private function auth(): Shopware_Components_Auth
    {
        $auth = $this->getContainer()->get('auth');
        static::assertInstanceOf(Shopware_Components_Auth::class, $auth);

        return $auth;
    }
}
