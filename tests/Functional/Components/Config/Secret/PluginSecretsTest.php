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

use Closure;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Enlight_Event_Handler_Default;
use InvalidArgumentException;
use Nuevo5\Commands\SecretsChangeKeyCommand;
use Nuevo5\Commands\SecretsDecryptCommand;
use Nuevo5\Commands\SecretsEncryptCommand;
use Nuevo5\Commands\SecretsStatusCommand;
use Nuevo5\Components\Config\Secret\PluginManifests;
use Nuevo5\Components\Config\Secret\PluginSecrets;
use Nuevo5\Components\Config\Secret\SecretConversion;
use Nuevo5\Components\Config\Secret\SecretEnvelope;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\Secret\SecretKeyException;
use Nuevo5\Components\Config\Secret\SecretKeyFile;
use Nuevo5\Components\Config\Secret\SecretKeys;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Secret\PluginSecret;
use Nuevo5\PluginSdk\Secret\SecretCipher;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Values plugins keep encrypted in tables of their own (docs/plugins/geheimnisse.md).
 */
class PluginSecretsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PLUGIN = 'AcmeN5Tables';
    private const TOKEN = 'n5-test-token';

    private SecretWorld $world;

    private TableStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getContainer()->get(Connection::class);
        $connection->executeStatement('DELETE FROM s_nuevo5_webhook');
        $connection->executeStatement("DELETE FROM s_nuevo5_secret WHERE `name` LIKE 'webhook-in:%'");
        $this->world = new SecretWorld($this->getContainer());
        $this->world->plugin(self::PLUGIN, true, ['storesSecrets' => true]);
        $this->store = new TableStore($connection, self::PLUGIN);
        $this->store->add('one', self::TOKEN);
        $this->store->add('two', self::TOKEN . '-ü');
    }

    protected function tearDown(): void
    {
        $this->world->reset();
        parent::tearDown();
    }

    public function testTheValuesFollowTheKeyAndTheWayBack(): void
    {
        $before = $this->store->contents();
        $conversion = $this->world->conversion([], [$this->store]);
        $conversion->createKey();
        $result = $conversion->encryptPlugins()[0];
        static::assertSame([self::PLUGIN, 2, 0, 0, 2, null], [$result->plugin, $result->sealed, $result->old, $result->plain, $result->changed, $result->failure]);
        static::assertSame([true, true], array_values(array_map(SecretEnvelope::isEnvelope(...), $this->store->contents())));

        $conversion->changeKey();
        static::assertSame(2, $conversion->pluginStatus()[0]->old);
        $this->assertOldKeysStay($conversion, self::PLUGIN);
        static::assertSame(2, $conversion->encryptPlugins()[0]->changed);
        static::assertSame(0, $conversion->encryptPlugins()[0]->changed, 'a second time changes nothing');
        $conversion->forgetOldKeys();
        static::assertCount(1, $this->world->keyFile()->read()->keys ?? []);

        $conversion->decrypt();
        static::assertSame(2, $conversion->decryptPlugins()[0]->changed);
        static::assertSame($before, $this->store->contents());
        static::assertSame([], $conversion->encryptedElsewhere());
    }

    public function testOldKeysStayWhileThePluginIsSwitchedOff(): void
    {
        $this->sealWithAnOldKey();
        $conversion = $this->world->conversion();
        static::assertSame([self::PLUGIN], $conversion->absentPlugins());
        $this->assertOldKeysStay($conversion, self::PLUGIN);
    }

    /**
     * Plugins from before the interface, and values an uninstalled plugin has left.
     */
    public function testOldKeysStayForValuesNobodyHasNamed(): void
    {
        $this->sealWithAnOldKey();
        $this->getContainer()->get(Connection::class)->delete('s_core_plugins', ['name' => self::PLUGIN]);
        $conversion = $this->world->conversion();
        static::assertSame([], $conversion->absentPlugins());
        $this->assertOldKeysStay($conversion, 's_core_snippets.value');

        $this->getContainer()->get(Connection::class)->delete('s_core_snippets', ['namespace' => self::PLUGIN]);
        $conversion->forgetOldKeys();
        static::assertCount(1, $this->world->keyFile()->read()->keys ?? []);
    }

    /**
     * The shop only converts settings that are encrypted as a whole.
     */
    public function testOldKeysStayForAValueInsideAnotherSetting(): void
    {
        $element = $this->world->form('AcmeN5Json', null, ['data' => 'text'])['data'];
        $conversion = $this->world->conversion();
        $conversion->createKey();
        $ring = $this->world->keyFile()->read();
        static::assertNotNull($ring);
        $this->world->write($element, ['token' => SecretEnvelope::seal(self::TOKEN, 'acme.token', $ring->keys[$ring->current])]);
        $this->getContainer()->get(Connection::class)->delete('s_core_plugins', ['name' => self::PLUGIN]);
        $conversion->changeKey();
        $this->assertOldKeysStay($conversion, 's_core_config_values.value');
        static::assertSame(['s_core_config_values.value'], $conversion->encryptedElsewhere());

        $this->world->write($element, []);
        $conversion->forgetOldKeys();
    }

    /**
     * Restoring the lost file later would replace the new key, and everything encrypted with that would be lost.
     */
    public function testAnUpdateMakesNoNewKeyWhileAPluginNeedsTheLostOne(): void
    {
        $this->store->add('lost', SecretEnvelope::seal(self::TOKEN, 'acme.token', SecretKey::generate()));
        $conversion = $this->world->conversion([], [$this->store]);
        static::assertSame(SecretConversion::KEY_LOST, $conversion->setUp());
        static::assertSame(SecretKeyFile::MISSING, $this->world->keyFile()->state());

        $this->store->fails = true;
        $this->getContainer()->get(Connection::class)->delete('s_core_snippets', ['namespace' => self::PLUGIN, 'name' => 'lost']);
        static::assertSame(SecretConversion::DONE, $this->world->conversion([], [$this->store])->setUp());
    }

    public function testAPluginThatFailsLosesNothingAndItsMessageIsNotShown(): void
    {
        $this->sealWithAnOldKey();
        $before = $this->store->contents();
        $this->store->fails = true;
        $other = new TableStore($this->getContainer()->get(Connection::class), 'AcmeN5Zebra');
        $other->add('three', self::TOKEN);
        $conversion = $this->world->conversion([], [$this->store, $other]);
        [$failed, $done] = $conversion->encryptPlugins();
        static::assertStringContainsString('RuntimeException in TableStore.php', (string) $failed->failure);
        static::assertStringNotContainsString('Cannot store', (string) $failed->failure);
        static::assertSame($before, $this->store->contents());
        static::assertSame(1, $done->changed, 'the next plugin is not affected');
        $this->assertOldKeysStay($conversion, self::PLUGIN);
    }

    public function testValuesNobodyCanDecryptAreOnlyGivenUpOnRequest(): void
    {
        $lost = SecretEnvelope::seal(self::TOKEN, 'acme.token', SecretKey::generate());
        $this->store->add('lost', $lost);
        $conversion = $this->world->conversion([], [$this->store]);
        $conversion->createKey();
        $result = $conversion->encryptPlugins()[0];
        static::assertSame([2, 1, ['lost']], [$result->sealed, $result->lost, $result->unreadable]);
        static::assertCount(1, $result->missing);
        static::assertSame($lost, $this->store->contents()['lost']);
        $this->assertOldKeysStay($conversion, self::PLUGIN);

        static::assertSame([1, 0], [$conversion->discardLostOfPlugins()[0]->changed, $conversion->pluginStatus()[0]->lost]);
        static::assertSame('', $this->store->contents()['lost']);
        static::assertTrue(SecretEnvelope::isEnvelope($this->store->contents()['one']), 'readable values stay');
        $conversion->forgetOldKeys();
    }

    /**
     * Plugins with a Bootstrap.php: extension.json in their directory, the values through the event.
     */
    public function testAPluginWithABootstrapTakesPart(): void
    {
        $container = $this->getContainer();
        $connection = $container->get(Connection::class);
        $files = new PluginWorld();
        try {
            $files->write('Community/Frontend/AcmeN5Legacy/Resources/admin/extension.json', '{"sdk": "1.0", "prefix": "acme-n5", "storesSecrets": true, "credentialRights": [["shipping", "sql_rule"]]}');
            $connection->insert('s_core_plugins', ['namespace' => 'Frontend', 'name' => 'AcmeN5Legacy', 'label' => 'n5', 'source' => 'Community', 'active' => 0, 'added' => date('Y-m-d H:i:s'), 'installation_date' => date('Y-m-d H:i:s'), 'version' => '1.0.0', 'capability_update' => 0, 'capability_install' => 0, 'capability_enable' => 1, 'capability_secure_uninstall' => 1]);
            $manifests = new PluginManifests($container->get(ExtensionRegistry::class), $connection, $files->paths());
            static::assertSame([['shipping', 'sql_rule']], $manifests->of('AcmeN5Legacy')?->credentialRights);
            static::assertNull($manifests->of('AcmeN5Unknown'));

            $keys = new SecretKeys([], $this->world->keyFile());
            $plugins = new PluginSecrets([$this->store], $container->get('events'), $manifests, $keys, $connection);
            static::assertSame(['AcmeN5Legacy'], $plugins->absent());
            $legacy = new TableStore($connection, 'AcmeN5Legacy');
            $legacy->add('four', self::TOKEN);
            $listener = new Enlight_Event_Handler_Default(PluginSecrets::EVENT, static fn (): ArrayCollection => new ArrayCollection([$legacy]));
            $container->get('events')->registerListener($listener);
            static::assertSame([], $plugins->absent());
            static::assertSame(['AcmeN5Legacy', self::PLUGIN], array_column($plugins->status(), 'plugin'));
        } finally {
            if (isset($listener)) {
                $container->get('events')->removeListener($listener);
            }
            $files->remove();
        }
    }

    public function testTheCommandsNameThePluginsAndStopBeforeALoss(): void
    {
        $container = $this->getContainer();
        $this->world->useKey(SecretKey::generate());
        $status = new CommandTester($container->get(SecretsStatusCommand::class));
        static::assertSame(0, $status->execute([]));
        static::assertStringContainsString(self::PLUGIN, $status->getDisplay());

        $before = $this->world->keyFile()->state();
        $decrypt = new CommandTester($container->get(SecretsDecryptCommand::class));
        static::assertSame(1, $decrypt->execute([]));
        static::assertStringContainsString('Nothing was changed', $decrypt->getDisplay());
        static::assertStringContainsString(self::PLUGIN, $decrypt->getDisplay());
        static::assertSame($before, $this->world->keyFile()->state());
        static::assertStringNotContainsString(self::TOKEN, $status->getDisplay() . $decrypt->getDisplay());
    }

    public function testTheCommandsConvertThePlugins(): void
    {
        $container = $this->getContainer();
        $connection = $container->get(Connection::class);
        $plain = $this->store->contents();
        $original = $container->get(SecretConversion::class);
        $run = function (string $class, array $options = []): CommandTester {
            $command = $this->getContainer()->get($class);
            static::assertInstanceOf(Command::class, $command);
            $tester = new CommandTester($command);
            $tester->execute($options);

            return $tester;
        };
        try {
            $container->set(SecretConversion::class, $this->world->conversion([], [$this->store]));
            $keys = Closure::bind(static fn (SecretConversion $conversion): SecretKeys => $conversion->keys, null, SecretConversion::class)($container->get(SecretConversion::class));
            $originalKeys = $container->get(SecretKeys::class);
            $container->set(SecretKeys::class, $keys);

            $tester = $run(SecretsEncryptCommand::class);
            static::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
            static::assertStringContainsString('Plugin ' . self::PLUGIN . ', changed: 2', $tester->getDisplay());
            $tester = $run(SecretsChangeKeyCommand::class);
            static::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
            $tester = $run(SecretsChangeKeyCommand::class, ['--forget-old' => true]);
            static::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

            $connection->insert('s_core_snippets', ['namespace' => 'n5', 'shopID' => 1, 'localeID' => 1, 'name' => 'n5', '`value`' => $this->store->contents()['one'], 'created' => '2026-01-01 00:00:00', 'updated' => '2026-01-01 00:00:00', 'dirty' => 0]);
            $tester = $run(SecretsDecryptCommand::class);
            static::assertSame(1, $tester->getStatusCode(), 'somebody else still has encrypted values');
            static::assertStringContainsString('s_core_snippets.value', $tester->getDisplay());
            static::assertSame($plain, $this->store->contents());
            $connection->delete('s_core_snippets', ['namespace' => 'n5']);
            static::assertSame(0, $run(SecretsDecryptCommand::class)->getStatusCode());
        } finally {
            $container->set(SecretConversion::class, $original);
            if (isset($originalKeys)) {
                $container->set(SecretKeys::class, $originalKeys);
            }
        }
    }

    public function testPluginsEncryptWithTheServiceOfTheShop(): void
    {
        $this->world->useKey(SecretKey::generate());
        $cipher = $this->getContainer()->get(SecretCipher::class);
        $sealed = $cipher->seal('acme.token', self::TOKEN);
        static::assertTrue(SecretEnvelope::isEnvelope($sealed));
        static::assertSame(self::TOKEN, $cipher->open('acme.token', $sealed));
        static::assertSame(self::TOKEN, $cipher->open('acme.token', self::TOKEN));
        static::assertNull($cipher->open('acme.other', $sealed));
    }

    #[TestWith(['setting.17'])]
    #[TestWith(['webhook'])]
    #[TestWith(['incoming.x'])]
    #[TestWith(['acme token'])]
    #[TestWith([''])]
    public function testThePluginCannotNameValuesOfTheShop(string $context): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PluginSecret('one', $context, self::TOKEN);
    }

    public function testDumpsDoNotShowTheContent(): void
    {
        static::assertStringNotContainsString(self::TOKEN, print_r(new PluginSecret('one', 'acme.token', self::TOKEN), true));
    }

    private function sealWithAnOldKey(): void
    {
        $conversion = $this->world->conversion([], [$this->store]);
        $conversion->createKey();
        $conversion->encryptPlugins();
        $conversion->changeKey();
    }

    private function assertOldKeysStay(SecretConversion $conversion, string $named): void
    {
        $before = $this->world->keyFile()->read()->keys ?? [];
        try {
            $conversion->forgetOldKeys();
            static::fail('The old keys are still needed');
        } catch (SecretKeyException $exception) {
            static::assertStringContainsString($named, $exception->getMessage());
            static::assertEquals($before, $this->world->keyFile()->read()->keys ?? []);
        }
    }
}
