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

use ArrayObject;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Settings\SettingsFieldFactory;
use Nuevo5\AdminApi\Settings\SettingsForms;
use Nuevo5\AdminApi\Settings\SettingsPage;
use Nuevo5\AdminApi\Settings\SettingsPageProvider;
use Nuevo5\Components\Config\Secret\SecretEnvelope;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\SecretSetting;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Plugin\Configuration\ReaderInterface;
use Shopware\Models\Config\Element;
use Shopware\Models\Config\Value;
use Shopware\Models\User\Role;
use Shopware\Tests\Functional\Components\Config\Secret\SecretWorld;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Settings of the shop through the Admin API (docs/admin-api/settings.md).
 */
class SettingsApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const FORMS = '/v1/settings/forms';

    private const BEFORE = 'Shopware_Controllers_Backend_Config_Before_Save_Config_Element';

    private const AFTER = 'Shopware_Controllers_Backend_Config_After_Save_Config_Element';

    public function testPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('settings', ['name' => 'MasterData']);

        $this->signInWithPrivileges(['config' => ['read']]);
        $form = $this->requestJson(200, 'GET', self::FORMS . '/MasterData');
        $this->requestJson(403, 'PUT', self::FORMS . '/MasterData', ['changed' => $form['changed'], 'values' => ['company' => 'Example']]);
    }

    public function testTreeAndSearch(): void
    {
        $this->signIn();
        $entries = $this->entries();

        static::assertSame('form', $entries['MasterData']['kind']);
        static::assertNotNull($entries['MasterData']['description']);
        static::assertSame('area', $entries['Tax']['kind']);
        static::assertSame([], $entries['MasterData']['matches']);

        $found = $this->entries('Adresszusatz pflicht');
        static::assertArrayHasKey('Frontend33', $found);
        static::assertContains('requireAdditionAddressLine1', array_column($found['Frontend33']['matches'], 'name'));
        static::assertArrayNotHasKey('MasterData', $found);
        static::assertArrayHasKey('Frontend100', $this->entries('routerarticletemplate'), 'technical names are found');
        static::assertSame([], $this->entries('zzz-does-not-exist'));
        // One word from the name of the form, one from the field
        $combined = $this->entries('MasterData bankAccount');
        static::assertSame(['MasterData'], array_keys($combined));
        static::assertSame(['bankAccount'], array_column($combined['MasterData']['matches'], 'name'));
        $this->requestJson(400, 'GET', self::FORMS . '?q=' . str_repeat('a', 101));
        $this->requestJson(400, 'GET', self::FORMS . '?unknown=1');
    }

    /**
     * Every form of the core opens, and no field of it needs the classic backend.
     */
    public function testAllFormsOfTheCore(): void
    {
        $this->signIn();
        $forms = array_filter($this->entries(), static fn (array $entry): bool => $entry['kind'] === 'form');
        static::assertGreaterThan(25, \count($forms));

        foreach (array_keys($forms) as $name) {
            $form = $this->requestJson(200, 'GET', self::FORMS . '/' . rawurlencode($name));
            static::assertSame([], $form['unsupported'], $name);
            static::assertNotSame([], $form['fields'], $name);
            foreach ($form['fields'] as $field) {
                static::assertNotSame('description', $field['help'], $name . '.' . $field['name']);
                if ($field['type'] === 'select') {
                    static::assertNotSame([], $field['options'], $name . '.' . $field['name'] . ' has no options');
                }
            }
            if ($form['groups'] !== []) {
                static::assertSame([], array_diff(array_filter(array_column($form['fields'], 'group')), array_column($form['groups'], 'name')), $name);
            }
        }
    }

    /**
     * Saving what the form shows is valid for every form and changes no value.
     */
    public function testShownValuesCanBeSaved(): void
    {
        $this->signIn();
        foreach ($this->entries() as $name => $entry) {
            if ($entry['kind'] !== 'form') {
                continue;
            }
            $path = self::FORMS . '/' . rawurlencode($name);
            $form = $this->requestJson(200, 'GET', $path);
            $values = [];
            foreach ($form['fields'] as $field) {
                if ($field['type'] !== 'password' && !($field['required'] && $field['value'] === '')) {
                    $values[$field['name']] = $field['value'];
                }
            }
            $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $form['changed'], 'values' => $values === [] ? (object) [] : $values, 'refreshPages' => false]);
            static::assertSame(array_column($form['fields'], 'value', 'name'), array_column($saved['fields'], 'value', 'name'), $name);
        }
    }

    public function testInheritanceAndValuesOfOtherShops(): void
    {
        $languageShop = $this->languageShop();
        $this->signIn();
        $this->save('MasterData', 1, ['company' => 'Hauptfirma']);

        $inherited = $this->field('MasterData', 'company', $languageShop);
        static::assertSame('Hauptfirma', $inherited['value']);
        static::assertTrue($inherited['inherited']);

        $this->save('MasterData', $languageShop, ['company' => 'Example Ltd']);
        static::assertSame('Example Ltd', $this->field('MasterData', 'company', $languageShop)['value']);
        static::assertFalse($this->field('MasterData', 'company', $languageShop)['inherited']);
        static::assertSame('Hauptfirma', $this->field('MasterData', 'company', $languageShop)['fallback']);
        static::assertSame($this->field('MasterData', 'company', 1)['default'], $this->field('MasterData', 'company', 1)['fallback']);
        static::assertSame('Hauptfirma', $this->field('MasterData', 'company', 1)['value']);

        $this->save('MasterData', 1, ['company' => 'Neue Firma']);
        static::assertSame('Example Ltd', $this->field('MasterData', 'company', $languageShop)['value'], 'value of the other shop is lost');

        $this->save('MasterData', $languageShop, ['company' => null]);
        static::assertSame('Neue Firma', $this->field('MasterData', 'company', $languageShop)['value']);

        // Required fields: another shop goes back to the inherited value, the default shop needs one
        $this->save('MasterData', $languageShop, ['shopName' => 'Sprachshop']);
        $this->save('MasterData', $languageShop, ['shopName' => '']);
        static::assertTrue($this->field('MasterData', 'shopName', $languageShop)['inherited']);
        static::assertSame([['field' => 'shopName', 'code' => 'required']], $this->save('MasterData', 1, ['shopName' => ''], 422)['errors']);
    }

    public function testGlobalFieldsBelongToTheDefaultShop(): void
    {
        $languageShop = $this->languageShop();
        $this->signIn();

        static::assertTrue($this->field('LastArticles', 'lastarticles_time', $languageShop)['readOnly']);
        static::assertSame([['field' => 'lastarticles_time', 'code' => 'scope']], $this->save('LastArticles', $languageShop, ['lastarticles_time' => 3], 422)['errors']);
    }

    public function testDigestSignInToTheRestApiCanBeSwitched(): void
    {
        $this->signIn();
        foreach ([true, false] as $isOn) {
            $this->save('Auth', 1, ['nuevo5RestApiDigest' => $isOn]);
            $field = $this->field('Auth', 'nuevo5RestApiDigest', 1);
            static::assertSame([$isOn, 'api'], [$field['value'], $field['group']]);
            $check = $this->requestJson(200, 'POST', '/v1/system-checks/check', ['keys' => ['rest-api-digest']])['data'][0];
            static::assertSame($isOn ? ['on'] : [], array_column($check['details'], 'code'));
        }
    }

    public function testInvalidValues(): void
    {
        $this->signIn();

        static::assertEqualsCanonicalizing([
            ['field' => 'mail', 'code' => 'invalid'],
            ['field' => 'company', 'code' => 'type'],
            ['field' => 'doesNotExist', 'code' => 'unknown'],
        ], $this->save('MasterData', 1, ['mail' => 'no address', 'company' => 5, 'doesNotExist' => 1], 422)['errors']);
        static::assertSame([['field' => 'shopName', 'code' => 'characters']], $this->save('MasterData', 1, ['shopName' => 'Shop 😀'], 422)['errors']);
        static::assertSame([['field' => 'captchaColor', 'code' => 'invalid']], $this->save('Captcha', 1, ['captchaColor' => '300,0,0'], 422)['errors']);
        static::assertSame([['field' => 'mailer_mailer', 'code' => 'option']], $this->save('Mail', 1, ['mailer_mailer' => 'pigeon'], 422)['errors']);
        static::assertSame([['field' => 'mailer_host', 'code' => 'required']], $this->save('Mail', 1, ['mailer_mailer' => 'smtp', 'mailer_host' => ''], 422)['errors']);
        static::assertSame([['field' => 'backendLocales', 'code' => 'required']], $this->save('Auth', 1, ['backendLocales' => []], 422)['errors']);
        static::assertSame([['field' => 'backendLocales', 'code' => 'not_found']], $this->save('Auth', 1, ['backendLocales' => [999999]], 422)['errors']);
        $this->requestJson(400, 'GET', self::FORMS . '/MasterData?shopId=999999');
        $this->requestJson(404, 'GET', self::FORMS . '/DoesNotExist');
    }

    public function testChangesOfOthersAreNoticed(): void
    {
        $this->signIn();
        $changed = $this->requestJson(200, 'GET', self::FORMS . '/MasterData')['changed'];
        $this->save('MasterData', 1, ['company' => 'Von jemand anderem']);

        $body = ['changed' => $changed, 'values' => ['company' => 'Meine Firma']];
        $this->requestJson(409, 'PUT', self::FORMS . '/MasterData', $body);
        static::assertSame('Von jemand anderem', $this->field('MasterData', 'company', 1)['value']);
        $this->requestJson(200, 'PUT', self::FORMS . '/MasterData', ['force' => true] + $body);
        static::assertSame('Meine Firma', $this->field('MasterData', 'company', 1)['value']);
    }

    public function testSecretsAreNeverDelivered(): void
    {
        $this->signIn();
        $this->save('Mail', 1, ['mailer_password' => 'n5-test-secret']);

        $field = $this->field('Mail', 'mailer_password', 1);
        static::assertSame(SecretSetting::MASK, $field['value']);
        static::assertNull($field['default']);
        static::assertTrue($field['isSet']);
        $this->save('Mail', 1, ['mailer_password' => SecretSetting::MASK]);
        static::assertStringNotContainsString('n5-test-secret', (string) $this->request('GET', self::FORMS . '/Mail')->getContent());
        static::assertSame('n5-test-secret', $this->stored('mailer_password', 1));
        static::assertNull($this->field('Mail', 'mailer_password', $this->languageShop())['fallback']);
        $this->connection()->executeStatement("DELETE v FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = 'esdKey'");
        static::assertTrue($this->field('Esd', 'esdKey', 1)['isSet'], 'the default is in use');
    }

    public function testSecretsAreEncryptedInTheDatabase(): void
    {
        $world = new SecretWorld($this->getContainer());
        try {
            $world->useKey(SecretKey::generate());
            $this->signIn();
            $this->save('Mail', 1, ['mailer_password' => 'n5-test-secret']);
            $stored = $this->stored('mailer_password', 1);
            static::assertTrue(SecretEnvelope::isEnvelope($stored));
            $field = $this->field('Mail', 'mailer_password', 1);
            static::assertSame([SecretSetting::MASK, true], [$field['value'], $field['isSet']]);

            $this->save('Mail', 1, ['mailer_password' => SecretSetting::MASK, 'mailer_host' => 'n5.example.org']);
            static::assertSame($stored, $this->stored('mailer_password', 1));
            static::assertSame('n5-test-secret', $this->getContainer()->get('config_writer')->get('mailer_password'));

            $world->useKey(null);
            static::assertFalse($this->field('Mail', 'mailer_password', 1)['isSet'], 'counts as empty');
        } finally {
            $world->reset();
        }
    }

    public function testResetIsCheckedWithTheInheritedValue(): void
    {
        $languageShop = $this->languageShop();
        $this->signIn();
        $this->connection()->executeStatement("UPDATE s_core_config_elements SET value = ? WHERE name = 'mailer_host'", [serialize('')]);
        $this->save('Mail', 1, ['mailer_mailer' => 'smtp', 'mailer_host' => 'smtp.example.org']);
        $this->save('Mail', $languageShop, ['mailer_host' => 'other.example.org']);

        $this->save('Mail', $languageShop, ['mailer_host' => null]);

        static::assertSame('smtp.example.org', $this->field('Mail', 'mailer_host', $languageShop)['value']);
    }

    /**
     * What docs/backend/settings.md promises to modules and plugins.
     */
    public function testPagesOfModules(): void
    {
        $provider = new class() implements SettingsPageProvider {
            public function pages(): iterable
            {
                $texts = ['de' => 'Beispiel', 'en' => 'Example'];
                yield new SettingsPage('Tax', $texts, $texts, 'Base', ['de' => 'n5keyword', 'en' => 'n5keyword'], [['config', 'read']]);
                yield new SettingsPage('N5Own', $texts, $texts);
                yield new SettingsPage('N5Locked', $texts, $texts, rights: [['n5_unknown_resource', 'read']]);
            }
        };
        $container = $this->getContainer();
        $connection = $this->connection();
        $forms = new SettingsForms(
            $connection,
            new PluginConfigService($connection, static::createStub(ReaderInterface::class)),
            new SettingsFieldFactory([], $container->get('snippets')),
            [$provider],
            []
        );
        $role = $container->get('models')->getRepository(Role::class)->findOneBy(['name' => 'local_admins']);
        static::assertInstanceOf(Role::class, $role);
        $context = new AdminApiContext((object) ['role' => $role], null, $container->get('acl'));

        $groups = array_column($forms->tree('de_DE', $context), 'items', 'name');
        $base = array_column($groups['Base'], null, 'name');
        static::assertSame(['Beispiel', 'area'], [$base['Tax']['label'], $base['Tax']['kind']]);
        static::assertContains('N5Own', array_column($groups['Other'], 'name'));
        static::assertNotContains('N5Locked', array_merge(...array_map(static fn (array $items): array => array_column($items, 'name'), array_values($groups))));

        $found = $forms->tree('en_GB', $context, 'n5keyword');
        static::assertSame([['Tax']], array_map(static fn (array $group): array => array_column($group['items'], 'name'), $found));
    }

    public function testGermanUsersGetGermanTexts(): void
    {
        $config = $this->getContainer()->get(PluginConfigService::class);
        $form = (int) $this->connection()->fetchOne("SELECT id FROM s_core_config_forms WHERE name = 'MasterData'");
        $label = static fn (string $language): string => array_column($config->elements($form, $language), 'label', 'name')['metaIsFamilyFriendly'];

        // German is the language the settings of the core are written in, English a translation
        static::assertSame('Shop ist familienfreundlich', $label('de_DE'));
        static::assertSame('Shop ist familienfreundlich', $label('de_AT'));
        static::assertSame('Shop is family friendly', $label('en_GB'));
        static::assertSame('Shop is family friendly', $label('fr_FR'));

        $this->signIn();
        $matches = $this->entries('familienfreundlich')['MasterData']['matches'];
        static::assertSame('Shop ist familienfreundlich', array_column($matches, 'label', 'name')['metaIsFamilyFriendly']);
    }

    public function testHiddenElementsAreNotFound(): void
    {
        $this->connection()->insert('s_core_config_elements', [
            'form_id' => (int) $this->connection()->fetchOne("SELECT id FROM s_core_config_forms WHERE name = 'MasterData'"),
            'name' => 'n5HiddenField', 'value' => serialize('a'), 'label' => 'Feld', 'type' => 'text', 'required' => 0, 'position' => 99,
            'scope' => 1, 'options' => serialize(['hidden' => true]),
        ]);
        $this->signIn();

        static::assertSame([], $this->entries('n5HiddenField'));
    }

    public function testPagesOfTheShopAreRefreshedOnRequest(): void
    {
        $this->signIn();
        $cleared = new ArrayObject();
        $listener = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_ClearCache', static function () use ($cleared): void {
            $cleared->append(true);
        });
        $events = $this->getContainer()->get('events');
        $events->registerListener($listener);
        try {
            $this->save('MasterData', 1, ['company' => 'Eins']);
            static::assertCount(0, $cleared);
            $form = $this->requestJson(200, 'GET', self::FORMS . '/MasterData');
            $this->requestJson(200, 'PUT', self::FORMS . '/MasterData', ['changed' => $form['changed'], 'values' => ['company' => 'Zwei']]);
            static::assertCount(1, $cleared);
        } finally {
            $events->removeListener($listener);
        }
    }

    public function testShippingSqlNeedsItsOwnRight(): void
    {
        $this->signInWithPrivileges(['config' => ['read', 'update']]);
        $form = $this->requestJson(200, 'GET', self::FORMS . '/Frontend93');

        static::assertContains('premiumshippiungasketselect', array_column($form['locked'], 'name'));
        static::assertSame([['field' => 'premiumshippiungasketselect', 'code' => 'unsupported']], $this->save('Frontend93', 1, ['premiumshippiungasketselect' => '1'], 422)['errors']);

        $this->signInWithPrivileges(['config' => ['read', 'update'], 'shipping' => ['sql_rule']]);
        static::assertFalse($this->field('Frontend93', 'premiumshippiungasketselect', 1)['readOnly']);
    }

    /**
     * A mistake in the additional columns of the basket would stop every order.
     */
    public function testShippingSqlIsTriedBeforeItIsSaved(): void
    {
        $element = 'premiumshippiungasketselect';
        $default = 'MAX(a.topseller) as has_topseller, MAX(at.attr3) as has_comment, MAX(b.esdarticle) as has_esd';
        $save = fn (?string $sql, int $status = 200): array => $this->save('Frontend93', 1, [$element => $sql], $status);
        $code = static fn (array $answer): array => $answer['errors'];
        $this->connection()->executeStatement('UPDATE s_premium_dispatch SET bind_sql = NULL');
        $this->signIn();
        static::assertSame(['textarea', false], [$this->field('Frontend93', $element, 1)['type'], $this->field('Frontend93', $element, 1)['readOnly']]);

        $mistakes = [
            'MAX(a.n5_unknown) as n5' => ['code' => 'sql_unknown_column', 'term' => 'a.n5_unknown'],
            'MAX(a.topseller' => ['code' => 'sql_parentheses', 'term' => '('],
            'MAX(a.topseller) as' => ['code' => 'sql_syntax'],
            '1; SELECT 1' => ['code' => 'sql_not_allowed', 'term' => ';'],
            'SLEEP(5) as n5' => ['code' => 'sql_not_allowed', 'term' => 'SLEEP'],
        ];
        foreach ($mistakes as $sql => $expected) {
            static::assertSame([['field' => $element] + $expected], $code($save($sql, 422)), $sql);
        }
        $save('  ', 422);
        static::assertNull($this->stored($element, 1));

        $save($default . ', SUM(b.quantity) as n5_count');
        static::assertSame($default . ', SUM(b.quantity) as n5_count', $this->stored($element, 1));

        // A condition of a shipping method that needs the column keeps it from being removed
        $this->connection()->executeStatement("UPDATE s_premium_dispatch SET bind_sql = 'b.n5_count > 0' WHERE active = 1 AND type = 0 LIMIT 1");
        $method = $this->connection()->fetchOne("SELECT name FROM s_premium_dispatch WHERE bind_sql = 'b.n5_count > 0'");
        $config = $this->getContainer()->get('config');
        $before = $config->get('sPREMIUMSHIPPIUNGASKETSELECT');
        // The shop reads its settings only once per request
        $config->offsetSet('sPREMIUMSHIPPIUNGASKETSELECT', $default . ', SUM(b.quantity) as n5_count');
        try {
            static::assertSame([['field' => $element, 'code' => 'sql_condition_fails', 'term' => $method]], $code($save(null, 422)));
            $save($default . ', SUM(b.quantity) as n5_count, 1 as n5_more');
        } finally {
            $config->offsetSet('sPREMIUMSHIPPIUNGASKETSELECT', $before);
        }
    }

    /**
     * Plugins see the values of all shops and may change them, as in the classic backend.
     */
    public function testEvents(): void
    {
        $languageShop = $this->languageShop();
        $this->signIn();
        $this->save('MasterData', $languageShop, ['company' => 'Example Ltd']);

        $seen = [];
        $saved = null;
        $events = $this->getContainer()->get('events');
        $before = new Enlight_Event_Handler_Default(self::BEFORE, static function (Enlight_Event_EventArgs $args) use (&$seen): array {
            $values = $args->getReturn();
            static::assertIsArray($values);
            foreach ($values as $shopId => $value) {
                static::assertInstanceOf(Value::class, $value);
                $seen[$shopId] = $value->getValue();
            }
            $values[1]->setValue('Vom Plugin');

            return $values;
        });
        $after = new Enlight_Event_Handler_Default(self::AFTER, static function (Enlight_Event_EventArgs $args) use (&$saved): void {
            $element = $args->get('element');
            static::assertInstanceOf(Element::class, $element);
            $saved = $element->getName();
        });
        $events->registerListener($before);
        $events->registerListener($after);
        try {
            $this->save('MasterData', 1, ['company' => 'Eingabe']);
        } finally {
            $events->removeListener($before);
            $events->removeListener($after);
        }

        ksort($seen);
        static::assertSame([1 => 'Eingabe', $languageShop => 'Example Ltd'], $seen);
        static::assertSame('company', $saved);
        static::assertSame('Vom Plugin', $this->stored('company', 1));
        static::assertSame('Example Ltd', $this->stored('company', $languageShop));
    }

    public function testConfigCacheIsCleared(): void
    {
        $this->signIn();
        $cache = $this->getContainer()->get('cache');
        $cache->save('test', 'n5_settings_test', ['Shopware_Config'], 3600);
        static::assertSame('test', $cache->load('n5_settings_test'));

        $this->save('MasterData', 1, ['company' => 'Neue Firma']);

        static::assertFalse($cache->load('n5_settings_test'));
    }

    public function testNewSalutationsGetATextModule(): void
    {
        $this->signIn();
        $this->save('Frontend33', 1, ['shopsalutations' => 'mr, ms ,n5test,mr']);

        static::assertSame('mr,ms,n5test', $this->stored('shopsalutations', 1));
        static::assertSame(1, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM s_core_snippets WHERE namespace = 'frontend/salutation' AND name = 'n5test'"));
    }

    public function testDefaultIsNotStoredInTheDefaultShop(): void
    {
        $this->signIn();
        $this->save('Compare', 1, ['maxComparisons' => 7]);
        static::assertSame(7, $this->stored('maxComparisons', 1));

        $this->save('Compare', 1, ['maxComparisons' => $this->field('Compare', 'maxComparisons', 1)['default']]);
        static::assertNull($this->stored('maxComparisons', 1));
    }

    public function testFormsOfPlugins(): void
    {
        $connection = $this->connection();
        $connection->insert('s_core_plugins', [
            'namespace' => 'ShopwarePlugins', 'name' => 'N5SettingsFixture', 'label' => 'Fixture', 'source' => 'Community', 'active' => 1,
            'added' => '2026-01-01', 'installation_date' => '2026-01-01', 'version' => '1.0.0', 'capability_update' => 1,
            'capability_install' => 1, 'capability_enable' => 1, 'translations' => '{"de":{"label":"Beispiel-Plugin"}}',
        ]);
        $pluginId = (int) $connection->lastInsertId();
        $connection->insert('s_core_config_forms', [
            'parent_id' => (int) $connection->fetchOne("SELECT id FROM s_core_config_forms WHERE name = 'Other'"),
            'name' => 'N5SettingsFixture', 'label' => 'Fixture', 'position' => 0, 'plugin_id' => $pluginId,
        ]);
        $connection->insert('s_core_config_elements', [
            'form_id' => (int) $connection->lastInsertId(), 'name' => 'n5FixtureField', 'value' => serialize('a'), 'label' => 'Feld',
            'type' => 'text', 'required' => 0, 'position' => 0, 'scope' => 1,
        ]);
        $this->signIn();

        $entry = $this->entries('n5FixtureField')['N5SettingsFixture'];
        static::assertSame(['plugin', 'N5SettingsFixture', 'Beispiel-Plugin'], [$entry['kind'], $entry['plugin'], $entry['label']]);
        static::assertSame('plugin_form', $this->requestJson(409, 'GET', self::FORMS . '/N5SettingsFixture')['code']);

        $connection->update('s_core_plugins', ['installation_date' => null], ['id' => $pluginId]);
        static::assertArrayNotHasKey('N5SettingsFixture', $this->entries());
    }

    /**
     * Elements a plugin adds to a form of the core with its own Ext JS code.
     */
    public function testUnknownElementsAreReported(): void
    {
        $formId = (int) $this->connection()->fetchOne("SELECT id FROM s_core_config_forms WHERE name = 'MasterData'");
        foreach (['n5Widget' => ['example-widget', []], 'n5Store' => ['select', ['store' => 'Shopware.apps.Example.store.Thing']]] as $name => [$type, $options]) {
            $this->connection()->insert('s_core_config_elements', [
                'form_id' => $formId, 'name' => $name, 'value' => serialize('kept'), 'label' => $name, 'type' => $type,
                'required' => 0, 'position' => 99, 'scope' => 1, 'options' => serialize($options),
            ]);
        }
        $this->signIn();

        $form = $this->requestJson(200, 'GET', self::FORMS . '/MasterData');
        static::assertSame(['n5Widget' => 'type', 'n5Store' => 'extjs'], array_column($form['unsupported'], 'reason', 'name'));
        static::assertSame([['field' => 'n5Widget', 'code' => 'unsupported']], $this->save('MasterData', 1, ['n5Widget' => 'x'], 422)['errors']);
        $this->save('MasterData', 1, ['company' => 'Example']);
        static::assertSame(serialize('kept'), $this->connection()->fetchOne("SELECT value FROM s_core_config_elements WHERE name = 'n5Widget'"));
    }

    /**
     * @return array<string, array<string, mixed>> by name
     */
    private function entries(string $search = ''): array
    {
        $entries = [];
        foreach ($this->requestJson(200, 'GET', self::FORMS . ($search !== '' ? '?q=' . rawurlencode($search) : ''))['data'] as $group) {
            foreach ($group['items'] as $item) {
                $entries[$item['name']] = $item;
            }
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function save(string $form, int $shopId, array $values, int $status = 200): array
    {
        $path = self::FORMS . '/' . $form . '?shopId=' . $shopId;

        return $this->requestJson($status, 'PUT', $path, ['changed' => $this->requestJson(200, 'GET', $path)['changed'], 'values' => $values, 'refreshPages' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function field(string $form, string $name, int $shopId): array
    {
        $fields = array_column($this->requestJson(200, 'GET', self::FORMS . '/' . $form . '?shopId=' . $shopId)['fields'], null, 'name');
        static::assertArrayHasKey($name, $fields);

        return $fields[$name];
    }

    private function stored(string $element, int $shopId): mixed
    {
        $value = $this->connection()->fetchOne(
            'SELECT v.value FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = ? AND v.shop_id = ?',
            [$element, $shopId]
        );

        return \is_string($value) ? unserialize($value, ['allowed_classes' => false]) : null;
    }

    private function languageShop(): int
    {
        $connection = $this->connection();
        $row = $connection->fetchAssociative('SELECT * FROM s_core_shops WHERE id = 1');
        static::assertIsArray($row);
        unset($row['id']);
        $row = array_replace($row, ['main_id' => 1, 'name' => 'N5 Sprachshop', 'default' => 0]);
        $connection->executeStatement(
            sprintf('INSERT INTO s_core_shops (`%s`) VALUES (%s)', implode('`, `', array_keys($row)), implode(', ', array_fill(0, \count($row), '?'))),
            array_values($row)
        );

        return (int) $connection->lastInsertId();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
