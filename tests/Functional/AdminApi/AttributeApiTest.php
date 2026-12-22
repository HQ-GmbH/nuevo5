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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Field descriptions of free text fields through the Admin API (step C2c, docs/admin-api/attributes.md).
 */
class AttributeApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const TABLE = 's_articles_attributes';

    private AdminApiHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->configureColumns($container->get(Connection::class));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testDescribesConfiguredFields(): void
    {
        $this->login();
        $cookies = $this->sessionCookie();

        $response = $this->request('GET', '/v1/attributes/' . self::TABLE, $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->decode($response);
        static::assertSame(self::TABLE, $data['table']);

        $fields = array_column($data['fields'], null, 'name');
        static::assertArrayNotHasKey('attr19', $fields, 'hidden in the backend');
        static::assertArrayNotHasKey('id', $fields);
        static::assertArrayNotHasKey('articledetailsID', $fields);

        $names = array_keys($fields);
        static::assertLessThan(array_search('attr17', $names, true), array_search('attr18', $names, true), 'sorted by position');

        static::assertSame('select', $fields['attr17']['type']);
        static::assertSame('Farbe', $fields['attr17']['label']);
        static::assertSame("Farbe des Artikels\nWird im Shop angezeigt", $fields['attr17']['help']);
        static::assertSame([['value' => 'red', 'label' => 'Rot'], ['value' => 'blue', 'label' => 'Blau']], $fields['attr17']['options']);
        static::assertSame('red', $fields['attr17']['default']);
        static::assertSame('record', $fields['attr17']['scope']);
        static::assertTrue($fields['attr17']['translatable']);
        static::assertFalse($fields['attr17']['readOnly']);

        static::assertSame('date', $fields['attr18']['type']);
        static::assertTrue($fields['attr18']['readOnly']);
        static::assertFalse($fields['attr18']['translatable']);

        static::assertSame(['entity', true, 100], [$fields['attr20']['type'], $fields['attr20']['multiple'], $fields['attr20']['maxItems']]);
        static::assertSame(['type' => 'article', 'key' => 'number', 'sortable' => true, 'filter' => []], $fields['attr20']['entity']);
        static::assertSame(['media', ['accept' => 'any', 'albumId' => null, 'store' => 'id', 'allowExternal' => false]], [$fields['attr15']['type'], $fields['attr15']['media']]);
        static::assertContains(['name' => 'attr16', 'label' => 'Ohne Typ', 'reason' => 'type'], $data['unsupported']);
    }

    public function testRejectsOtherTablesAndAnonymousUsers(): void
    {
        $this->login();
        $cookies = $this->sessionCookie();

        static::assertSame(404, $this->request('GET', '/v1/attributes/s_core_auth', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/attributes/s_unknown_attributes', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/attributes/S_ARTICLES_ATTRIBUTES', $cookies)->getStatusCode());

        static::assertSame(401, $this->request('GET', '/v1/attributes/' . self::TABLE)->getStatusCode());
    }

    private function configureColumns(Connection $connection): void
    {
        $columns = ['attr15', 'attr16', 'attr17', 'attr18', 'attr19', 'attr20'];
        $connection->executeStatement(
            'DELETE FROM s_attribute_configuration WHERE table_name = :table AND column_name IN (:columns)',
            ['table' => self::TABLE, 'columns' => $columns],
            ['columns' => ArrayParameterType::STRING]
        );
        $rows = [
            ['attr17', 'combobox', 'red', 20, 1, 1, 0, 'Farbe des Artikels', 'Wird im Shop angezeigt', 'Farbe', '[{"key":"red","value":"Rot"},{"key":"blue","value":"Blau"}]'],
            ['attr18', 'date', null, 10, 0, 1, 1, null, null, 'Verfügbar ab', null],
            ['attr19', 'string', null, 30, 0, 0, 0, null, null, 'Versteckt', null],
            ['attr20', 'multi_selection', null, 40, 0, 1, 0, null, null, 'Zubehör', null, 'Shopware\Models\Article\Article'],
            ['attr15', 'single_selection', null, 50, 0, 1, 0, null, null, 'Bild', null, 'Shopware\Models\Media\Media'],
            ['attr16', 'single_selection', null, 60, 0, 1, 0, null, null, 'Ohne Typ', null, 'Shopware\Models\Menu\Menu'],
        ];
        foreach ($rows as $row) {
            [$column, $type, $default, $position, $translatable, $display, $readonly, $help, $support, $label, $store] = $row;
            $connection->insert('s_attribute_configuration', [
                'table_name' => self::TABLE,
                'column_name' => $column,
                'column_type' => $type,
                'default_value' => $default,
                'position' => $position,
                'translatable' => $translatable,
                'display_in_backend' => $display,
                'readonly' => $readonly,
                'custom' => 0,
                'help_text' => $help,
                'support_text' => $support,
                'label' => $label,
                'entity' => $row[11] ?? null,
                'array_store' => $store,
            ]);
        }
    }

    private function login(): void
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
