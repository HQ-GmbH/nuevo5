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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\Components\Acl\EntityAccess;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\SecretSetting;
use PHPUnit\Framework\Attributes\TestWith;
use Shopware\Models\Config\Element;
use Shopware\Models\Config\Value;
use Shopware\Tests\Functional\Components\Config\Secret\SecretWorld;
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Secrets and hidden settings in the basic settings of the classic backend.
 */
class ConfigSecretsTest extends ControllerTestCase
{
    use BackendRoleTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const FORM = 'Nuevo5SecretFixture';
    private const SECRET = 'n5-topsecret';

    private Connection $connection;

    private int $formId;

    /**
     * @var array<string, int>
     */
    private array $elements = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->insert('s_core_config_forms', ['name' => self::FORM, 'label' => self::FORM, 'position' => 0]);
        $this->formId = (int) $this->connection->lastInsertId();
        foreach ([
            'open' => ['text', []],
            'typed' => ['password', []],
            'input' => ['text', ['inputType' => 'password']],
            'marked' => ['text', ['secret' => true]],
            'markedInXml' => ['textarea', ['secret' => 'true']],
            'hidden' => ['text', ['hidden' => true]],
        ] as $name => [$type, $options]) {
            $this->connection->insert('s_core_config_elements', [
                'form_id' => $this->formId, 'name' => $name, 'label' => $name, 'type' => $type, 'value' => serialize(''),
                'required' => $name === 'hidden' ? 1 : 0, 'position' => 0, 'scope' => 1, 'options' => serialize($options),
            ]);
            $this->elements[$name] = (int) $this->connection->lastInsertId();
            $this->connection->insert('s_core_config_values', ['element_id' => $this->elements[$name], 'shop_id' => 1, 'value' => serialize(self::SECRET)]);
        }
        $this->signInWithRole($this->createRole(['config' => ['read', 'update']]));
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->getContainer()->get('backendsession')->clear();
        $this->getContainer()->reset('acl');
        $this->getContainer()->reset('auth');
        $this->reset();
    }

    public function testSecretsAndHiddenValuesStayOnTheServer(): void
    {
        $elements = $this->form();

        static::assertSame(self::SECRET, $elements['open']['values'][0]['value']);
        foreach (['typed', 'input', 'marked', 'markedInXml'] as $name) {
            static::assertSame(SecretSetting::MASK, $elements[$name]['values'][0]['value'], $name);
        }
        static::assertSame('password', $elements['marked']['options']['inputType']);
        static::assertSame([null, [], false], [$elements['hidden']['value'], $elements['hidden']['values'], $elements['hidden']['required']]);
    }

    #[TestWith(['value.value'])]
    #[TestWith(['element.value'])]
    #[TestWith(['value.shopId'])]
    public function testStoredValuesCannotBeGuessed(string $property): void
    {
        foreach ([serialize(self::SECRET), '%topsecret%', '1', 'nothing'] as $value) {
            $this->resetWithRights();
            $this->Request()->setPost(['filter' => json_encode([
                ['property' => 'id', 'value' => $this->formId],
                ['property' => $property, 'value' => $value, 'expression' => 'LIKE', 'operator' => 'AND'],
            ])]);
            $this->dispatch('backend/Config/getForm');
            static::assertSame(self::FORM, $this->View()->getAssign('data')['name'] ?? null, 'the condition has no effect');
        }

        $this->resetWithRights();
        $this->Request()->setPost(['filter' => json_encode([['property' => $property, 'value' => '%']])]);
        $this->dispatch('backend/Config/getForm');
        static::assertFalse($this->View()->getAssign('success'));
    }

    public function testValuesAreNoFieldOfTheEntitySearch(): void
    {
        foreach ([Element::class, Value::class] as $entity) {
            static::assertTrue(EntityAccess::isProtectedField($entity, 'value'));
        }
    }

    public function testSavingWhatWasReadChangesNothing(): void
    {
        $shop = $this->languageShop();
        $before = $this->stored();
        $elements = $this->form();
        foreach ($elements as $name => $element) {
            // The form shows the value of the main shop for shops without one
            $elements[$name]['values'] = [
                ['shopId' => 1, 'value' => $element['values'][0]['value'] ?? ''],
                ['shopId' => $shop, 'value' => $name === 'open' ? 'other' : ($element['values'][0]['value'] ?? '')],
            ];
        }
        $this->save($elements);

        static::assertSame(['other'], array_values(array_diff_key($this->stored(), $before)));
        static::assertSame($before, array_intersect_key($this->stored(), $before));
    }

    public function testANewSecretIsSavedAndAnEmptyOneRemovesIt(): void
    {
        $elements = $this->form();
        $elements['marked']['values'] = [['shopId' => 1, 'value' => 'n5-new']];
        $elements['input']['values'] = [['shopId' => 1, 'value' => '']];
        $this->save($elements);

        static::assertSame('n5-new', $this->stored()['marked-1']);
        static::assertSame('', $this->stored()['input-1'] ?? '');
        static::assertSame(self::SECRET, $this->stored()['typed-1']);
    }

    public function testSavingEncryptsSecretsAndKeepsTheOnesNobodyCanRead(): void
    {
        $world = new SecretWorld($this->getContainer());
        try {
            $world->useKey(SecretKey::generate());
            $elements = $this->form();
            static::assertSame(SecretSetting::MASK, $elements['typed']['values'][0]['value']);
            $this->save($elements);
            foreach (['open' => false, 'typed' => true, 'input' => true, 'marked' => true, 'hidden' => false] as $name => $sealed) {
                static::assertSame($sealed, $world->isSealed($this->elements[$name]), $name);
            }

            $this->connection->update('s_core_config_elements', ['type' => 'text'], ['id' => $this->elements['typed']]);
            static::assertSame(self::SECRET, $this->form()['typed']['values'][0]['value'], 'no longer secret, but still encrypted');
            $this->connection->update('s_core_config_elements', ['type' => 'password'], ['id' => $this->elements['typed']]);

            $before = $this->stored();
            $world->useKey(SecretKey::generate());
            $elements = $this->form();
            $elements['open']['values'] = [['shopId' => 1, 'value' => 'n5-changed']];
            $elements['marked']['values'] = [['shopId' => 1, 'value' => 'n5-new']];
            $this->save($elements);
            $stored = $this->stored();
            static::assertSame('n5-changed', $stored['open-1']);
            static::assertSame([$before['typed-1'], $before['input-1']], [$stored['typed-1'], $stored['input-1']]);
            static::assertNotSame($before['marked-1'], $stored['marked-1']);
            static::assertTrue($world->isSealed($this->elements['marked']));
        } finally {
            $world->reset();
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function form(): array
    {
        $this->resetWithRights();
        $this->Request()->setPost(['filter' => json_encode([['property' => 'id', 'value' => $this->formId]])]);
        $this->dispatch('backend/Config/getForm');
        static::assertTrue($this->View()->getAssign('success'));

        return array_column($this->View()->getAssign('data')['elements'], null, 'name');
    }

    /**
     * @param array<string, array<string, mixed>> $elements
     */
    private function save(array $elements): void
    {
        $this->resetWithRights();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $this->formId, 'elements' => array_values($elements)]);
        $this->dispatch('backend/Config/saveForm');
        static::assertTrue($this->View()->getAssign('success'));
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $values = $this->connection->fetchAllKeyValue(
            "SELECT CONCAT(e.name, '-', v.shop_id), v.value FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.form_id = ? ORDER BY e.id, v.shop_id",
            [$this->formId]
        );

        $stored = [];
        foreach ($values as $name => $value) {
            $stored[(string) $name] = unserialize((string) $value, ['allowed_classes' => false]);
        }

        return $stored;
    }

    private function languageShop(): int
    {
        $this->connection->insert('s_core_shops', [
            'main_id' => 1, 'name' => 'n5 test', 'position' => 99, 'hosts' => '', 'secure' => 0, 'customer_scope' => 0, '`default`' => 0, 'active' => 1,
        ]);

        return (int) $this->connection->lastInsertId();
    }
}
