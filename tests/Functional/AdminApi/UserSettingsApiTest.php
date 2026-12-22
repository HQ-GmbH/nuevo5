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
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Personal settings of the signed-in user (docs/backend/user-settings.md).
 */
class UserSettingsApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const SHELL = '/v1/user-settings/nuevo5.shell';

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('user-settings');
    }

    public function testEveryUserHasOwnSettings(): void
    {
        $first = $this->signInWithPrivileges([]);
        $default = $this->requestJson(200, 'GET', self::SHELL);
        static::assertSame(['nuevo5.shell', 'system', false], [$default['name'], $default['value']['theme'], $default['stored']]);

        $this->requestJson(403, 'PUT', self::SHELL, ['value' => ['theme' => 'dark']], csrf: false);
        $saved = $this->requestJson(200, 'PUT', self::SHELL, ['value' => ['theme' => 'dark']]);
        // Missing properties come from the default
        static::assertSame(['dark', true, true], [$saved['value']['theme'], $saved['value']['menuHints'], $saved['stored']]);
        static::assertSame($saved, $this->requestJson(200, 'GET', self::SHELL));
        static::assertSame('light', $this->requestJson(200, 'PUT', self::SHELL, ['value' => ['theme' => 'light']])['value']['theme']);

        $second = $this->signInWithPrivileges([]);
        static::assertNotSame($first, $second);
        static::assertFalse($this->requestJson(200, 'GET', self::SHELL)['stored']);
        static::assertSame([[$first, '{"theme":"light"}']], $this->rows($first, $second));
    }

    /**
     * Declared by the module "dashboard" ({@see \Nuevo5\AdminApi\Dashboard\HomeSettings}).
     */
    public function testChoiceOfTheTiles(): void
    {
        $this->signInWithPrivileges([]);
        $path = '/v1/user-settings/nuevo5.home';
        static::assertSame(['name' => 'nuevo5.home', 'value' => ['tiles' => []], 'stored' => false], $this->requestJson(200, 'GET', $path));
        $value = ['tiles' => [['name' => 'note', 'visible' => true], ['name' => 'acme-returns', 'visible' => false]]];
        $this->requestJson(200, 'PUT', $path, ['value' => $value]);
        static::assertSame(['name' => 'nuevo5.home', 'value' => $value, 'stored' => true], $this->requestJson(200, 'GET', $path));
        static::assertSame([['field' => 'value.tiles.0.visible', 'code' => 'required']], $this->requestJson(422, 'PUT', $path, ['value' => ['tiles' => [['name' => 'note']]]])['errors']);
    }

    public function testRejectedValues(): void
    {
        $id = $this->signInWithPrivileges([]);
        $this->requestJson(404, 'GET', '/v1/user-settings/nuevo5.unknown');
        $this->requestJson(404, 'PUT', '/v1/user-settings/warm-up', ['value' => ['theme' => 'dark']]);
        static::assertSame([['field' => 'value', 'code' => 'required']], $this->requestJson(422, 'PUT', self::SHELL, [])['errors']);
        $this->requestJson(400, 'PUT', self::SHELL, ['value' => [], 'userId' => 1]);
        static::assertSame([['field' => 'value', 'code' => 'type']], $this->requestJson(422, 'PUT', self::SHELL, ['value' => 'dark'])['errors']);
        static::assertSame([['field' => 'value.theme', 'code' => 'option']], $this->requestJson(422, 'PUT', self::SHELL, ['value' => ['theme' => 'pink']])['errors']);

        // Every list is allowed, all together are too large
        $hidden = [];
        for ($list = 0; $list < 50; ++$list) {
            $hidden['/list-' . $list] = array_map(static fn (int $column): string => str_repeat('c', 40) . $column, range(1, 100));
        }
        static::assertSame([['field' => 'value', 'code' => 'length']], $this->requestJson(422, 'PUT', '/v1/user-settings/nuevo5.lists', ['value' => ['hidden' => $hidden]])['errors']);
        static::assertSame([], $this->rows($id));
    }

    /**
     * The Ext JS backend writes to the same table without any check.
     */
    public function testInvalidStoredValueMeansDefault(): void
    {
        $id = $this->signInWithPrivileges([]);
        foreach (['{"theme":"pink"}', 'no json', '{"theme":"dark","more":1}'] as $config) {
            $this->connection()->executeStatement('REPLACE INTO s_core_auth_config (user_id, `name`, config) VALUES (?, ?, ?)', [$id, 'nuevo5.shell', $config]);
            $setting = $this->requestJson(200, 'GET', self::SHELL);
            static::assertSame(['system', false], [$setting['value']['theme'], $setting['stored']], $config);
        }
    }

    public function testAccessTokensHaveNoSettings(): void
    {
        $token = $this->getContainer()->get(IntegrationTokenRepository::class)->create('n5', 1, null, null)['token'];
        foreach ([['GET', null], ['PUT', ['value' => ['theme' => 'dark']]]] as [$method, $body]) {
            $answer = $this->requestJson(403, $method, self::SHELL, $body, signedIn: false, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
            static::assertSame('session_required', $answer['code']);
        }
    }

    /**
     * @return list<array{int, string}> user and value of all stored settings
     */
    private function rows(int ...$userIds): array
    {
        $rows = [];
        foreach ($userIds as $userId) {
            foreach ($this->connection()->fetchFirstColumn('SELECT config FROM s_core_auth_config WHERE user_id = ? ORDER BY `name`', [$userId]) as $config) {
                $rows[] = [$userId, (string) $config];
            }
        }

        return $rows;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
