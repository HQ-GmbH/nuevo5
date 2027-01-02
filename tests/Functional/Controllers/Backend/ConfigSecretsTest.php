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
use Enlight_Event_EventArgs;
use Nuevo5\AdminApi\Shipping\BasketColumns;
use Nuevo5\Components\Acl\EntityAccess;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\SecretSetting;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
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
     * As in the Admin API: a form is saved as a whole or not at all.
     */
    public function testOneRefusedValueKeepsTheWholeFormAsItWas(): void
    {
        $this->connection->update('s_core_config_elements', ['type' => 'number', 'options' => serialize(['minValue' => 5]), 'position' => 9], ['id' => $this->elements['marked']]);
        $before = $this->stored();
        $elements = $this->form();
        $elements['open']['values'] = [['shopId' => 1, 'value' => 'n5-changed']];
        $elements['typed']['values'] = [['shopId' => 1, 'value' => 'n5-new']];
        $elements['marked']['values'] = [['shopId' => 1, 'value' => 3]];
        $this->save($elements, false);
        static::assertSame($before, $this->stored());
        static::assertStringContainsString('marked', (string) $this->View()->getAssign('message'));

        // The serialized value could not be read any more
        $elements['open']['values'] = [['shopId' => 1, 'value' => 'n5-😀']];
        $elements['marked']['values'] = [['shopId' => 1, 'value' => 7]];
        $this->save($elements, false);
        static::assertSame($before, $this->stored());
        $elements['open']['values'] = [['shopId' => 1, 'value' => 'n5-changed']];

        $elements['marked']['values'] = [['shopId' => 1, 'value' => 7]];
        $this->save($elements);
        static::assertSame(['n5-changed', 'n5-new', 7], [$this->stored()['open-1'], $this->stored()['typed-1'], $this->stored()['marked-1']]);
    }

    /**
     * Stored before a new version of the plugin set a limit: the form sends the old value as a text.
     */
    public function testAnOldValueOutsideTheLimitsDoesNotBlockTheForm(): void
    {
        $this->connection->update('s_core_config_elements', ['type' => 'number', 'options' => serialize(['minValue' => 5]), 'position' => 9], ['id' => $this->elements['marked']]);
        $this->connection->update('s_core_config_values', ['value' => serialize(3)], ['element_id' => $this->elements['marked'], 'shop_id' => 1]);
        $this->getContainer()->get('cache')->clean();
        $elements = $this->form();
        $elements['open']['values'] = [['shopId' => 1, 'value' => 'n5-changed']];
        $elements['marked']['values'] = [['shopId' => 1, 'value' => '3']];
        $this->save($elements);
        static::assertSame(['n5-changed', 3], [$this->stored()['open-1'], $this->stored()['marked-1']]);
        $elements['marked']['values'] = [['shopId' => 1, 'value' => '2']];
        $this->save($elements, false);
        static::assertSame(3, $this->stored()['marked-1']);
    }

    /**
     * The checkout runs the additional columns for every order.
     */
    public function testColumnsForTheShippingCostsAreTriedFirst(): void
    {
        $element = $this->connection->fetchAssociative('SELECT id, form_id FROM s_core_config_elements WHERE name = ?', [BasketColumns::SETTING]);
        static::assertIsArray($element);
        $id = (int) $element['id'];
        $this->formId = (int) $element['form_id'];
        $this->signInWithRole($this->createRole(['config' => ['read', 'update'], 'shipping' => ['read', 'sql_rule']]));
        $this->connection->delete('s_core_config_values', ['element_id' => $id]);
        $save = function (string $sql, bool $isSaved) use ($id): void {
            $this->resetWithRights();
            $this->Request()->setMethod('POST');
            $this->Request()->setPost(['id' => $this->formId, 'elements' => [['id' => $id, 'name' => BasketColumns::SETTING, 'values' => [['shopId' => 1, 'value' => $sql]]]]]);
            $this->dispatch('backend/Config/saveForm');
            static::assertSame($isSaved, $this->View()->getAssign('success'), $sql);
        };
        $key = BasketColumns::SETTING . '-1';

        $save('MAX(a.topseller) as has_topseller', true);
        $save('MAX(a.n5_no_such_column) as n5', false);
        $save('(SELECT password FROM s_core_auth LIMIT 1) as n5', false);
        static::assertSame('MAX(a.topseller) as has_topseller', $this->stored()[$key]);

        // Stored before this check: the form can still be saved
        $this->connection->update('s_core_config_values', ['value' => serialize('MAX(a.n5_old) as n5')], ['element_id' => $id]);
        $this->getContainer()->get('cache')->clean();
        $save('MAX(a.n5_old) as n5', true);
        $save('', true);
    }

    public function testAPluginThatStopsTheFormKeepsItAsItWas(): void
    {
        $before = $this->stored();
        $elements = $this->form();
        $elements['open']['values'] = [['shopId' => 1, 'value' => 'n5-changed']];
        $elements['markedInXml']['values'] = [['shopId' => 1, 'value' => 'n5-new']];
        $id = $this->elements['markedInXml'];
        $isStopped = false;
        // Makes a new event manager
        $this->resetWithRights();
        $this->getContainer()->get('events')->addListener('Shopware_Controllers_Backend_Config_Before_Save_Config_Element', static function (Enlight_Event_EventArgs $arguments) use ($id, &$isStopped): void {
            if (!$isStopped && $arguments->get('element')->getId() === $id) {
                $isStopped = true;
                throw new RuntimeException('n5 refused');
            }
        });
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $this->formId, 'elements' => array_values($elements)]);
        try {
            $this->dispatch('backend/Config/saveForm');
            static::assertNotTrue($this->View()->getAssign('success'));
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('n5 refused', $exception->getMessage());
        }
        static::assertTrue($isStopped);
        static::assertSame($before, $this->stored());
    }

    #[TestWith([1])]
    #[TestWith([0])]
    public function testCredentialsOfAPluginNeedTheRightItStates(int $active): void
    {
        $world = new SecretWorld($this->getContainer());
        try {
            $ids = $world->plugin('AcmeN5Rights', false, ['credentialRights' => [['shipping', 'sql_rule']], 'credentialSettings' => ['mode']]);
            $this->connection->update('s_core_plugins', ['active' => $active], ['name' => 'AcmeN5Rights']);
            $this->formId = (int) $this->connection->fetchOne('SELECT form_id FROM s_core_config_elements WHERE id = ?', [$ids['apiKey']]);
            $this->connection->insert('s_core_config_elements', ['form_id' => $this->formId, 'name' => 'title', 'label' => 'title', 'type' => 'text', 'value' => serialize(''), 'required' => 0, 'position' => 0, 'scope' => 1, 'options' => serialize([])]);
            $world->write($ids['apiKey'], self::SECRET);
            $world->write($ids['mode'], 'live');

            $elements = $this->form();
            static::assertSame([true, true, null], array_map(static fn (string $name): ?bool => $elements[$name]['options']['readOnly'] ?? null, ['apiKey', 'mode', 'title']));
            static::assertSame(SecretSetting::MASK, $elements['apiKey']['values'][0]['value']);
            $elements['title']['values'] = [['shopId' => 1, 'value' => 'n5-title']];
            $this->save($elements);
            // Another shop without values: the basic settings show those of the main shop, the plugin manager the default
            $shop = $this->languageShop();
            $this->connection->update('s_core_config_elements', ['value' => serialize('sandbox')], ['id' => $ids['mode']]);
            foreach (['live', 'sandbox'] as $shown) {
                $elements['mode']['values'] = [['shopId' => 1, 'value' => 'live'], ['shopId' => $shop, 'value' => $shown]];
                $elements['apiKey']['values'] = [['shopId' => 1, 'value' => SecretSetting::MASK], ['shopId' => $shop, 'value' => SecretSetting::MASK]];
                $this->save($elements);
            }
            $elements['mode']['values'][1]['value'] = 'other';
            $this->save($elements, false);
            $elements['mode']['values'] = [['shopId' => 1, 'value' => 'live']];
            static::assertCount(3, $this->stored());
            $before = $this->stored();
            static::assertSame([self::SECRET, 'live', 'n5-title'], [$before['apiKey-1'], $before['mode-1'], $before['title-1']]);

            foreach ([['apiKey', 'n5-new'], ['apiKey', self::SECRET], ['apiKey', ''], ['mode', 'test'], ['mode', '']] as [$name, $value]) {
                $changed = $elements;
                $changed['title']['values'] = [['shopId' => 1, 'value' => 'n5-other']];
                $changed[$name]['values'] = [['shopId' => 1, 'value' => $value]];
                // What the request says about the field does not count
                $changed[$name]['type'] = 'text';
                $changed[$name]['name'] = 'title';
                $this->save($changed, false);
                static::assertStringContainsString($name, (string) $this->View()->getAssign('message'));
                static::assertStringNotContainsString(self::SECRET, (string) $this->View()->getAssign('message'));
                static::assertSame($before, $this->stored(), $name . ' ' . $value);
            }
            unset($elements['apiKey']['values'], $elements['mode']);
            $this->save($elements);
            static::assertSame($before, $this->stored(), 'left out');

            // The form sends a hidden setting back empty
            $options = (string) $this->connection->fetchOne('SELECT options FROM s_core_config_elements WHERE id = ?', [$ids['apiKey']]);
            $this->connection->update('s_core_config_elements', ['options' => serialize(['hidden' => true])], ['id' => $ids['apiKey']]);
            foreach (['', null, false] as $empty) {
                $elements['apiKey']['values'] = [['shopId' => 1, 'value' => $empty]];
                $this->save($elements);
                static::assertSame($before, $this->stored(), 'hidden');
            }
            $elements['apiKey']['values'] = [['shopId' => 1, 'value' => 'n5-new']];
            $this->save($elements, false);
            static::assertSame($before, $this->stored(), 'hidden, changed');
            $this->connection->update('s_core_config_elements', ['options' => $options], ['id' => $ids['apiKey']]);

            $this->signInWithRole($this->createRole(['config' => ['read', 'update'], 'shipping' => ['sql_rule']]));
            $elements = $this->form();
            static::assertArrayNotHasKey('readOnly', $elements['apiKey']['options']);
            $elements['apiKey']['values'] = [['shopId' => 1, 'value' => 'n5-new']];
            $this->save($elements);
            static::assertSame('n5-new', $this->stored()['apiKey-1']);
        } finally {
            $world->reset();
        }
    }

    public function testAStatementThatCannotBeReadLeavesTheCredentialsToAdministrators(): void
    {
        $world = new SecretWorld($this->getContainer());
        try {
            $ids = $world->plugin('AcmeN5Rights', false);
            $world->manifest('AcmeN5Rights', ExtensionManifest::parse('{'));
            $this->formId = (int) $this->connection->fetchOne('SELECT form_id FROM s_core_config_elements WHERE id = ?', [$ids['apiKey']]);
            $elements = $this->form();
            $elements['apiKey']['values'] = [['shopId' => 1, 'value' => 'n5-new']];
            $this->save($elements, false);

            $admin = $this->createRole([]);
            $this->connection->insert('s_core_acl_roles', ['roleID' => $admin, 'resourceID' => null, 'privilegeID' => null]);
            $this->connection->update('s_core_auth_roles', ['admin' => 1], ['id' => $admin]);
            $this->signInWithRole($admin);
            $this->save($elements);
            static::assertSame('n5-new', $this->stored()['apiKey-1']);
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
    private function save(array $elements, bool $isSaved = true): void
    {
        $this->resetWithRights();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $this->formId, 'elements' => array_values($elements)]);
        $this->dispatch('backend/Config/saveForm');
        static::assertSame($isSaved, $this->View()->getAssign('success'));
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
