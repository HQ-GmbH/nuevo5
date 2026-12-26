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
use Nuevo5\Components\Config\SecretSetting;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Components\Config\Secret\SecretWorld;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Credentials of a plugin that names a right for them in its extension.json (docs/plugins/sicherheit.md).
 */
class CredentialRightsApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PLUGIN = 'AcmeN5Rights';
    private const PATH = '/v1/plugins/' . self::PLUGIN . '/config';
    private const SECRET = 'n5-topsecret';

    private SecretWorld $world;

    /**
     * @var array<string, int>
     */
    private array $elements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new SecretWorld($this->getContainer());
        $this->elements = $this->world->plugin(self::PLUGIN, false, ['credentialRights' => [['shipping', 'sql_rule']], 'credentialSettings' => ['mode']]);
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_config_elements', [
            'form_id' => (int) $connection->fetchOne('SELECT form_id FROM s_core_config_elements WHERE id = ?', [$this->elements['apiKey']]),
            'name' => 'title', 'label' => 'title', 'type' => 'text', 'value' => serialize(''), 'required' => 0, 'position' => 0, 'scope' => 1, 'options' => serialize([]),
        ]);
        $this->elements['title'] = (int) $connection->lastInsertId();
    }

    protected function tearDown(): void
    {
        $this->world->reset();
        parent::tearDown();
    }

    #[TestWith([1])]
    #[TestWith([0])]
    public function testTheRightIsNeededWhetherThePluginIsOnOrOff(int $active): void
    {
        $this->getContainer()->get(Connection::class)->update('s_core_plugins', ['active' => $active], ['name' => self::PLUGIN]);
        $this->world->write($this->elements['apiKey'], self::SECRET);
        $this->world->write($this->elements['mode'], 'live');
        $this->signInWithPrivileges(['config' => ['read', 'update']]);

        $fields = array_column($this->requestJson(200, 'GET', self::PATH)['fields'], null, 'name');
        static::assertSame([true, true, false], array_map(static fn (string $name): bool => $fields[$name]['readOnly'], ['apiKey', 'mode', 'title']));
        static::assertTrue($fields['apiKey']['forbidden']);
        static::assertArrayNotHasKey('forbidden', $fields['title']);

        // The right value gets the same answer as a wrong one
        foreach ([['apiKey', 'n5-new'], ['apiKey', self::SECRET], ['apiKey', null], ['apiKey', ''], ['mode', 'test'], ['mode', null]] as [$name, $value]) {
            $answer = $this->requestJson(422, 'PUT', self::PATH, ['values' => ['title' => 'n5', $name => $value]]);
            static::assertSame([['field' => $name, 'code' => 'forbidden']], $answer['errors']);
            static::assertSame([self::SECRET, 'live', null], $this->stored());
        }
        $this->requestJson(200, 'PUT', self::PATH, ['values' => ['title' => 'n5', 'apiKey' => SecretSetting::MASK, 'mode' => 'live']]);
        static::assertSame([self::SECRET, 'live', 'n5'], $this->stored());

        $this->signInWithPrivileges(['config' => ['read', 'update'], 'shipping' => ['sql_rule']]);
        $this->requestJson(200, 'PUT', self::PATH, ['values' => ['apiKey' => 'n5-new', 'mode' => 'test']]);
        static::assertSame(['n5-new', 'test', 'n5'], $this->stored());
    }

    public function testAnEmptyFieldWithoutAStoredValueIsNoChange(): void
    {
        $this->signInWithPrivileges(['config' => ['read', 'update']]);
        $this->requestJson(200, 'PUT', self::PATH, ['values' => ['title' => 'n5', 'apiKey' => null]]);
        static::assertSame([null, null, 'n5'], $this->stored());
    }

    public function testPluginsWithoutTheStatementStayAsTheyWere(): void
    {
        $this->world->plugin('AcmeN5Open', false);
        $this->signInWithPrivileges(['config' => ['read', 'update']]);
        $fields = array_column($this->requestJson(200, 'PUT', '/v1/plugins/AcmeN5Open/config', ['values' => ['apiKey' => 'n5-new']])['fields'], null, 'name');
        static::assertTrue($fields['apiKey']['isSet']);
        static::assertFalse($fields['apiKey']['readOnly']);
    }

    /**
     * @return list<mixed> apiKey, mode, title
     */
    private function stored(): array
    {
        return array_map($this->world->stored(...), [$this->elements['apiKey'], $this->elements['mode'], $this->elements['title']]);
    }
}
