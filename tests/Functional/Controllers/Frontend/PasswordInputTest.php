<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Shopware\Bundle\AccountBundle\Constraint\CurrentPasswordValidator;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\CustomerLoginTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Every form has to hand over a password exactly as the login does.
 */
class PasswordInputTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use CustomerLoginTrait;
    use DatabaseTransactionBehaviour;

    private const MAIL = 'test@example.com';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->setConfig('accountPasswordCheck', true);
        // Other tests replace the session, the validator keeps the first one it got
        (new ReflectionProperty(CurrentPasswordValidator::class, 'session'))->setValue(
            $this->getContainer()->get('shopware_account.constraint.current_password_validator'),
            $this->getContainer()->get('session')
        );
    }

    protected function tearDown(): void
    {
        $this->Template()->clearAllAssign();
        $this->getContainer()->get('session')->clear();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function passwords(): iterable
    {
        yield 'letters and digits' => ['geheim12345'];
        yield 'brackets around a letter' => ['abc<d>efgh12'];
        yield 'bracket before a letter' => ['Sommerzeit<abc'];
        yield 'ampersand and quotes' => ['a&b"c\'d 1 < 2'];
    }

    #[DataProvider('passwords')]
    public function testRegistration(string $password): void
    {
        $this->register($password, 'account', 'index');
    }

    #[DataProvider('passwords')]
    public function testRegistrationInCheckout(string $password): void
    {
        $this->register($password, 'checkout', 'confirm');
    }

    #[DataProvider('passwords')]
    public function testChangePassword(string $password): void
    {
        $this->storePassword($password);
        $this->loginCustomer();
        $this->post('/account/savePassword', ['password' => [
            'currentPassword' => $password,
            'password' => $password . 'neu',
            'passwordConfirmation' => $password . 'neu',
        ]]);

        static::assertTrue($this->Response()->isRedirect(), 'The current password was not accepted.');
        $this->assertLogin(self::MAIL, $password . 'neu');
    }

    #[DataProvider('passwords')]
    public function testChangeMail(string $password): void
    {
        $this->storePassword($password);
        $this->loginCustomer();
        $this->post('/account/saveEmail', ['email' => [
            'email' => 'passwort-test@example.com',
            'emailConfirmation' => 'passwort-test@example.com',
            'currentPassword' => $password,
        ]]);

        static::assertTrue($this->Response()->isRedirect(), 'The current password was not accepted.');
        $this->assertLogin('passwort-test@example.com', $password);
    }

    #[DataProvider('passwords')]
    public function testResetPassword(string $password): void
    {
        $this->connection->insert('s_core_optin', [
            'type' => 'swPassword',
            'datum' => date('Y-m-d H:i:s'),
            'hash' => 'passwordInputTest',
            'data' => '1',
        ]);
        $this->post('/account/resetPassword', ['hash' => 'passwordInputTest', 'password' => [
            'password' => $password,
            'passwordConfirmation' => $password,
        ]]);

        static::assertTrue($this->Response()->isRedirect(), 'The new password was not accepted.');
        $this->assertLogin(self::MAIL, $password);
    }

    private function register(string $password, string $target, string $targetAction): void
    {
        $data = include __DIR__ . '/fixtures/captchaRequest.php';
        $data['sTarget'] = $target;
        $data['sTargetAction'] = $targetAction;
        $data['register']['personal']['password'] = $password;
        $this->post('/register/saveRegister/sTarget/' . $target . '/sTargetAction/' . $targetAction, $data);

        static::assertTrue($this->Response()->isRedirect(), 'The registration was not accepted.');
        $this->assertLogin($data['register']['personal']['email'], $password);
    }

    private function assertLogin(string $email, string $password): void
    {
        $id = (int) $this->connection->fetchOne('SELECT id FROM s_user WHERE email = ?', [$email]);
        static::assertGreaterThan(0, $id);
        static::assertSame(0, $this->login($email, $password . 'x'), 'The login accepted a wrong password.');
        static::assertSame($id, $this->login($email, $password), 'The login was not accepted.');
    }

    private function login(string $email, string $password): int
    {
        $this->getContainer()->get('session')->clear();
        $this->post('/account/login', ['email' => $email, 'password' => $password]);

        return (int) $this->getContainer()->get('session')->get('sUserId');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(string $url, array $data): void
    {
        $this->reset();
        $this->Request()->setHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0');
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($data);
        $this->dispatch($url);
    }

    private function storePassword(string $password): void
    {
        $encoder = $this->getContainer()->get('passwordencoder');
        $name = $encoder->getDefaultPasswordEncoderName();
        $this->connection->update(
            's_user',
            ['password' => $encoder->encodePassword($password, $name), 'encoder' => $name],
            ['id' => 1]
        );
    }
}
