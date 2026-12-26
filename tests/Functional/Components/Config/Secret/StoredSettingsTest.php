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

namespace Shopware\Tests\Functional\Components\Config\Secret;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Settings\SettingsStore;
use Nuevo5\AdminApi\Webhook\Webhooks;
use Nuevo5\AdminApi\Webhook\WebhookTypes;
use Nuevo5\Components\Config\Secret\SecretConversion;
use Nuevo5\Components\Config\Secret\SecretEnvelope;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\Secret\SecretKeyRing;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\Components\Security\InstallationSecret;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Commands\ConfigSetCommand;
use Shopware\Commands\PluginConfigListCommand;
use Shopware\Commands\PluginConfigSetCommand;
use Shopware\Components\CacheManager;
use Shopware\Components\ConfigWriter;
use Shopware\Components\Plugin\CachedConfigReader;
use Shopware\Components\Plugin\Configuration\CachedReader;
use Shopware\Components\Plugin\Configuration\ReaderInterface;
use Shopware\Components\Plugin\Configuration\WriterInterface;
use Shopware\Models\Config\Element;
use Shopware\Models\Config\Value;
use Shopware\Models\Plugin\Plugin;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\AdminApi\WebhookWorld;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Every official way to read and write settings behaves as without encryption.
 */
class StoredSettingsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PLUGIN = 'AcmeN5Encrypted';
    private const PASSWORD = 'n5-test-pässword';

    private SecretWorld $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new SecretWorld($this->getContainer());
        $this->world->clearCaches();
        $this->world->useKey(SecretKey::generate());
    }

    protected function tearDown(): void
    {
        $this->world->reset();
        parent::tearDown();
    }

    public function testASettingOfTheShop(): void
    {
        $id = $this->mailPassword();
        $writer = $this->getContainer()->get('config_writer');
        static::assertInstanceOf(ConfigWriter::class, $writer);
        $writer->save('mailer_password', self::PASSWORD);

        static::assertTrue($this->world->isSealed($id));
        static::assertSame(self::PASSWORD, $writer->get('mailer_password'));
        static::assertSame(self::PASSWORD, $this->config()->get('mailer_password'));
        static::assertSame(self::PASSWORD, $this->config()->get('sMAILERPASSWORD'));
        static::assertSame(self::PASSWORD, $this->config()->getByNamespace('Mail', 'mailer_password'));
        $settings = $this->getContainer()->get(SettingsStore::class);
        static::assertSame(self::PASSWORD, $settings->values((int) $this->getContainer()->get(Connection::class)->fetchOne("SELECT id FROM s_core_config_forms WHERE name = 'Mail'"), 1, null)['mailer_password']['value']);
        $writer->save('mailer_host', 'n5.example');
        static::assertSame('n5.example', $this->world->stored($this->element('mailer_host')), 'only secrets');
        $writer->save('mailer_password', '');
        static::assertSame('', $this->world->stored($id), 'nothing to hide');
    }

    public function testAPlainValueIsUnderstoodAndEncryptedWithTheNextSave(): void
    {
        $id = $this->mailPassword();
        $this->world->write($id, self::PASSWORD);
        static::assertSame(self::PASSWORD, $this->config()->get('mailer_password'));

        $this->execute(ConfigSetCommand::class, ['name' => 'mailer_password', 'value' => self::PASSWORD . '2']);
        static::assertTrue($this->world->isSealed($id));
        $this->world->clearCaches();
        static::assertSame(self::PASSWORD . '2', $this->config()->get('mailer_password'));
    }

    public function testModels(): void
    {
        $id = $this->mailPassword();
        $this->world->write($id, self::PASSWORD);
        $models = $this->getContainer()->get('models');
        $models->clear();
        $value = $models->getRepository(Value::class)->findOneBy(['element' => $id, 'shopId' => 1]);
        static::assertInstanceOf(Value::class, $value);
        static::assertSame(self::PASSWORD, $value->getValue());
        $value->setValue('n5-other');
        $models->flush();
        static::assertTrue($this->world->isSealed($id));
        static::assertSame('n5-other', $value->getValue());

        $sealed = $this->world->stored($id);
        $models->clear();
        $element = $models->find(Element::class, $id);
        static::assertInstanceOf(Element::class, $element);
        foreach ($element->getValues() as $stored) {
            static::assertSame('n5-other', $stored->getValue());
        }
        $models->flush();
        static::assertSame($sealed, $this->world->stored($id), 'reading changes nothing');
    }

    public function testAPluginThatAgrees(): void
    {
        $elements = $this->world->plugin(self::PLUGIN, true);
        $this->writer()->setByPluginName(self::PLUGIN, ['apiKey' => self::PASSWORD, 'mode' => 'live'], 1);

        static::assertTrue($this->world->isSealed($elements['apiKey']));
        static::assertSame('live', $this->world->stored($elements['mode']));
        $this->assertReadEverywhere(['apiKey' => self::PASSWORD, 'mode' => 'live']);
        $this->execute(PluginConfigSetCommand::class, ['plugin' => self::PLUGIN, 'key' => 'apiKey', 'value' => 'n5-command', '--shop' => 1]);
        static::assertTrue($this->world->isSealed($elements['apiKey']));
        $this->world->clearCaches();
        $this->assertReadEverywhere(['apiKey' => 'n5-command', 'mode' => 'live']);
        static::assertStringContainsString('n5-command', $this->execute(PluginConfigListCommand::class, ['plugin' => self::PLUGIN]));
    }

    public function testThePluginManagerOfOldPlugins(): void
    {
        $elements = $this->world->plugin(self::PLUGIN, true);
        $models = $this->getContainer()->get('models');
        $plugin = $models->getRepository(Plugin::class)->findOneBy(['name' => self::PLUGIN]);
        $shop = $models->find(Shop::class, 1);
        static::assertInstanceOf(Plugin::class, $plugin);
        static::assertInstanceOf(Shop::class, $shop);
        $manager = $this->getContainer()->get('shopware_plugininstaller.plugin_manager');
        $manager->saveConfigElement($plugin, 'apiKey', self::PASSWORD, $shop);

        static::assertTrue($this->world->isSealed($elements['apiKey']));
        $this->world->clearCaches();
        static::assertSame(self::PASSWORD, $manager->getPluginConfig($plugin, $shop)['apiKey']);
    }

    public function testAPluginThatDoesNotAgreeStaysAsItWas(): void
    {
        $elements = $this->world->plugin(self::PLUGIN, false);
        $this->writer()->setByPluginName(self::PLUGIN, ['apiKey' => self::PASSWORD, 'mode' => 'live'], 1);
        static::assertSame(self::PASSWORD, $this->world->stored($elements['apiKey']));
        $this->assertReadEverywhere(['apiKey' => self::PASSWORD, 'mode' => 'live']);

        $this->getContainer()->get('models')->clear();
        $this->execute(PluginConfigSetCommand::class, ['plugin' => self::PLUGIN, 'key' => 'apiKey', 'value' => 'n5-command', '--shop' => 1]);
        static::assertSame('n5-command', $this->world->stored($elements['apiKey']));
    }

    public function testAPluginThatNoLongerAgreesIsStillReadable(): void
    {
        $elements = $this->world->plugin(self::PLUGIN, true);
        $this->writer()->setByPluginName(self::PLUGIN, ['apiKey' => self::PASSWORD, 'mode' => 'live'], 1);
        static::assertTrue($this->world->isSealed($elements['apiKey']));
        $this->world->plugin(self::PLUGIN . '2', false);
        $this->getContainer()->get(Connection::class)->executeStatement('UPDATE s_core_config_forms SET plugin_id = (SELECT id FROM s_core_plugins WHERE name = ?) WHERE name = ?', [self::PLUGIN . '2', self::PLUGIN]);
        $this->world->clearCaches();

        static::assertSame(self::PASSWORD, $this->getContainer()->get(CachedReader::class)->getByPluginName(self::PLUGIN . '2', 1)['apiKey']);
    }

    public function testCachesContainNoPassword(): void
    {
        $this->world->plugin(self::PLUGIN, true);
        $this->getContainer()->get('config_writer')->save('mailer_password', self::PASSWORD);
        $this->writer()->setByPluginName(self::PLUGIN, ['apiKey' => 'n5-plugin-key', 'mode' => 'live'], 1);
        $this->world->clearCaches();
        $this->config()->get('mailer_password');
        $this->assertReadEverywhere(['apiKey' => 'n5-plugin-key', 'mode' => 'live']);

        $cache = $this->getContainer()->get('cache');
        $seen = 0;
        foreach ($cache->getIds() as $id) {
            $entry = serialize($cache->load($id));
            static::assertStringNotContainsString(self::PASSWORD, $entry, $id);
            static::assertStringNotContainsString('n5-plugin-key', $entry, $id);
            $seen += substr_count($entry, SecretEnvelope::PREFIX);
        }
        static::assertGreaterThan(1, $seen, 'the caches are in use');
    }

    public function testAValueWithoutItsKeyIsEmptyAndSurvivesOtherSaves(): void
    {
        $id = $this->mailPassword();
        $elements = $this->world->plugin(self::PLUGIN, true);
        $first = SecretKey::generate();
        $this->world->useKey($first);
        $this->getContainer()->get('config_writer')->save('mailer_password', self::PASSWORD);
        $this->writer()->setByPluginName(self::PLUGIN, ['apiKey' => self::PASSWORD, 'mode' => 'live'], 1);
        $this->assertReadEverywhere(['apiKey' => self::PASSWORD, 'mode' => 'live']);
        static::assertSame(self::PASSWORD, $this->config()->get('mailer_password'));
        $stored = [$this->world->stored($id), $this->world->stored($elements['apiKey'])];

        foreach ([null, SecretKey::generate()] as $other) {
            $this->world->useKey($other);
            static::assertNull($this->config()->get('mailer_password'));
            $this->assertReadEverywhere(['apiKey' => null, 'mode' => 'live']);
            $this->getContainer()->get('models')->clear();
            $read = $this->getContainer()->get(CachedReader::class)->getByPluginName(self::PLUGIN, 1);
            static::assertNull($read['apiKey']);
            $this->writer()->setByPluginName(self::PLUGIN, $read, 1);
            static::assertSame($stored, [$this->world->stored($id), $this->world->stored($elements['apiKey'])]);
        }

        // The key is back: the values are as well, without clearing the caches
        $this->world->useRing(SecretKeyRing::create($first)->changed(SecretKey::generate()));
        static::assertSame(self::PASSWORD, $this->config()->get('mailer_password'));
        $this->assertReadEverywhere(['apiKey' => self::PASSWORD, 'mode' => 'live']);

        // Decrypted on the console, which does not reach the caches of the web server, and the key was removed
        $this->getContainer()->get(Connection::class)->update('s_core_config_values', ['value' => serialize('n5-plain')], ['element_id' => $id]);
        $this->world->useKey(null);
        static::assertSame('n5-plain', $this->config()->get('mailer_password'));
    }

    public function testWithoutTheKeyTheCacheIsNotWrittenWithEveryPage(): void
    {
        $this->world->useKey(SecretKey::generate());
        $this->getContainer()->get('config_writer')->save('mailer_password', self::PASSWORD);
        $this->world->clearCaches();
        static::assertSame(self::PASSWORD, $this->config()->get('mailer_password'));

        $cache = $this->getContainer()->get('cache');
        $id = CacheManager::ITEM_TAG_CONFIG . '_1';
        $settings = $cache->load($id);
        static::assertIsArray($settings);
        $cache->save($settings + ['n5marker' => 'n5'], $id, [CacheManager::ITEM_TAG_CONFIG]);
        $this->world->useKey(null);
        foreach (['mailer_password', 'mailerpassword', 'mailerPassword'] as $name) {
            static::assertNull($this->config()->get($name), $name);
            static::assertSame('n5', $this->config()->get('n5marker'), $name);
        }
    }

    public function testAnEncryptedValueIsOnlyValidForItsSetting(): void
    {
        $this->getContainer()->get('config_writer')->save('mailer_password', self::PASSWORD);
        $elements = $this->world->plugin(self::PLUGIN, true);
        $this->world->write($elements['mode'], $this->world->stored($this->mailPassword()));

        $this->assertReadEverywhere(['apiKey' => '', 'mode' => null]);
    }

    public function testWebhooks(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $webhooks = $this->getContainer()->get(Webhooks::class);
        $created = $webhooks->create(['name' => 'n5', 'url' => 'https://93.184.216.34/n5', 'active' => true, 'events' => [WebhookTypes::names()[0]]], static fn () => null);
        $stored = $connection->fetchOne('SELECT secret FROM s_nuevo5_webhook WHERE id = ?', [$created['id']]);

        static::assertTrue(SecretEnvelope::isEnvelope($stored));
        $sending = static fn (): ?array => $webhooks->forSending($created['id'], new DateTimeImmutable());
        static::assertSame([$created['secret']], $sending()['secrets'] ?? null);
        $new = $webhooks->renewSecret($created['id'])['secret'];
        static::assertSame([$new, $created['secret']], $sending()['secrets']);
        $this->world->useKey(null);
        static::assertNull($sending(), 'nothing is sent with a wrong signature');
        static::assertSame('secret', (new WebhookWorld($this->getContainer(), $connection))->sender->test($created['id'])['error'] ?? null);

        $this->world->useKey(SecretKey::generate());
        $renewed = $webhooks->renewSecret($created['id']);
        static::assertNull($renewed['previousSecretUntil'], 'the old secret is lost');
        static::assertSame([$renewed['secret']], $webhooks->forSending($created['id'], new DateTimeImmutable())['secrets'] ?? null);
        static::assertSame([], $this->getContainer()->get(SecretConversion::class)->status()->unreadable);
    }

    public function testIncomingWebhooks(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $secrets = $this->incoming();
        $secret = $secrets->get('webhook-in:n5-incoming');
        $stored = static fn (): mixed => $connection->fetchOne("SELECT `value` FROM s_nuevo5_secret WHERE `name` = 'webhook-in:n5-incoming'");

        static::assertTrue(SecretEnvelope::isEnvelope($stored()));
        static::assertSame($secret, $secrets->get('webhook-in:n5-incoming'));
        $before = $stored();
        $this->world->useKey(SecretKey::generate());
        $secrets = $this->incoming();
        try {
            $secrets->get('webhook-in:n5-incoming');
            static::fail('A secret that cannot be read must not be replaced silently');
        } catch (RuntimeException) {
            static::assertSame($before, $stored());
        }
        static::assertSame($secrets->renew('webhook-in:n5-incoming'), $this->incoming()->get('webhook-in:n5-incoming'));
    }

    /**
     * All services for the settings of a plugin.
     *
     * @param array<string, mixed> $expected
     */
    private function assertReadEverywhere(array $expected): void
    {
        $container = $this->getContainer();
        // Twice: the second time from the cache
        foreach ([1, 2] as $time) {
            static::assertEquals($expected, $container->get(CachedReader::class)->getByPluginName(self::PLUGIN, 1), 'reader ' . $time);
            static::assertEquals($expected, $container->get('shopware.plugin.config_reader')->getByPluginName(self::PLUGIN), 'service ' . $time);
            static::assertEquals($expected, $container->get(CachedConfigReader::class)->getByPluginName(self::PLUGIN), 'old reader ' . $time);
        }
        static::assertEquals($expected, $container->get(ReaderInterface::class)->getByPluginName(self::PLUGIN, 1));
        foreach ($expected as $name => $value) {
            static::assertEquals($value, $this->config()->getByNamespace(self::PLUGIN, $name));
        }
    }

    /**
     * Shopware()->Config() of a new request.
     */
    private function config(): Shopware_Components_Config
    {
        $container = $this->getContainer();
        $config = clone $container->get(Shopware_Components_Config::class);
        $shop = $container->get('models')->find(Shop::class, 1);
        static::assertInstanceOf(Shop::class, $shop);
        $config->setShop($shop);

        return $config;
    }

    /**
     * As in a new request: the service remembers what it has read.
     */
    private function incoming(): InstallationSecret
    {
        return new InstallationSecret($this->getContainer()->get(Connection::class), $this->getContainer()->get(SettingSecrets::class));
    }

    private function writer(): WriterInterface
    {
        return $this->getContainer()->get(WriterInterface::class);
    }

    /**
     * @param class-string<Command> $command
     * @param array<string, mixed>  $input
     */
    private function execute(string $command, array $input): string
    {
        $this->getContainer()->get('models')->clear();
        $service = $this->getContainer()->get($command);
        static::assertInstanceOf(Command::class, $service);
        $tester = new CommandTester($service);
        static::assertSame(0, $tester->execute($input), $tester->getDisplay());

        return $tester->getDisplay();
    }

    private function mailPassword(): int
    {
        return $this->element('mailer_password');
    }

    private function element(string $name): int
    {
        return (int) $this->getContainer()->get(Connection::class)->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [$name]);
    }
}
