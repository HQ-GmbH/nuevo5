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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRegistry;
use Nuevo5\Commands\SecretsStatusCommand;
use Nuevo5\Components\Config\Secret\SecretConversion;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\Secret\SecretKeyException;
use Nuevo5\Components\Config\Secret\SecretKeyFile;
use Nuevo5\Components\Config\Secret\StoredSecret;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Encrypting an existing shop, the way back, a new key and a lost one.
 */
class SecretConversionTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PASSWORD = 'n5-test-password';

    private Connection $connection;

    private SecretWorld $world;

    /**
     * @var array<string, int>
     */
    private array $elements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook');
        $this->connection->executeStatement("DELETE FROM s_nuevo5_secret WHERE `name` LIKE 'webhook-in:%'");
        $this->connection->executeStatement("DELETE v FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = 'mailer_password'");
        $this->world = new SecretWorld($this->getContainer());
        $agreed = $this->world->plugin('AcmeN5Encrypted', true);
        $other = $this->world->plugin('AcmeN5Plain', false);
        $core = $this->world->form('Nuevo5SecretForm', null, ['n5Password' => 'password', 'n5Open' => 'text']);
        $this->elements = ['agreed' => $agreed['apiKey'], 'other' => $other['apiKey'], 'core' => $core['n5Password'], 'open' => $core['n5Open']];
        foreach ($this->elements as $id) {
            $this->world->write($id, self::PASSWORD);
        }
        $this->connection->insert('s_nuevo5_webhook', ['name' => 'n5', 'url' => 'https://example.org', 'events' => '[]', 'secret' => 'whsec_a', 'previous_secret' => 'whsec_b', 'previous_until' => date('Y-m-d H:i:s', time() + 3600), 'created_at' => date('Y-m-d H:i:s'), 'changed_at' => date('Y-m-d H:i:s')]);
        $this->connection->insert('s_nuevo5_secret', ['`name`' => 'webhook-in:n5', '`value`' => 'abc', 'created_at' => date('Y-m-d H:i:s')]);
    }

    protected function tearDown(): void
    {
        $this->world->reset();
        parent::tearDown();
    }

    public function testEverythingIsEncryptedAndDecryptedAgain(): void
    {
        $before = $this->tables();
        $conversion = $this->world->conversion();
        static::assertCount(5, $conversion->status()->plain);
        static::assertSame(SecretConversion::DONE, $conversion->setUp());
        static::assertSame(SecretConversion::DONE, $conversion->setUp(), 'a second time changes nothing');

        $status = $conversion->status();
        static::assertSame([5, 0, [], []], [$status->sealed, $status->old, $status->plain, $status->unreadable]);
        static::assertSame([true, true, false, false], array_map($this->world->isSealed(...), [$this->elements['agreed'], $this->elements['core'], $this->elements['other'], $this->elements['open']]));
        static::assertStringNotContainsString('whsec_', $this->tables()['webhook']);

        static::assertSame(5, $conversion->decrypt());
        static::assertSame($before, $this->tables());
        static::assertFalse($this->world->conversion()->status()->enabled, 'the file remembers it');
        static::assertSame(SecretConversion::DISABLED, $this->world->conversion()->setUp(), 'an update does not switch it on again');
        $conversion->switchOn();
        static::assertSame(5, $conversion->encrypt());
    }

    public function testANewKey(): void
    {
        $conversion = $this->world->conversion();
        $conversion->setUp();
        $old = $conversion->status()->keyId;
        $conversion->prepareKey();
        static::assertSame($old, $conversion->status()->keyId, 'prepared, but not in use');
        static::assertSame(5, $conversion->changeKey());
        $new = $conversion->status();
        static::assertNotSame($old, $new->keyId);
        static::assertSame([5, 0, []], [$new->sealed, $new->old, $new->unreadable]);
        static::assertCount(2, $this->world->keyFile()->read()->keys ?? []);
        $conversion->forgetOldKeys();
        static::assertCount(1, $this->world->keyFile()->read()->keys ?? []);
        static::assertSame([], $this->world->conversion()->status()->unreadable);
    }

    public function testALostKeyAndItsReturn(): void
    {
        $conversion = $this->world->conversion();
        $conversion->setUp();
        $file = $this->world->keyFile()->path();
        $key = (string) file_get_contents($file);
        $before = $this->tables();
        unlink($file);

        $conversion = $this->world->conversion();
        $status = $conversion->status();
        static::assertCount(5, $status->unreadable);
        static::assertCount(1, $status->missing);
        static::assertSame(SecretConversion::KEY_LOST, $conversion->setUp());
        static::assertSame(SecretKeyFile::MISSING, $this->world->keyFile()->state(), 'no new key as long as the old one may come back');
        static::assertSame(0, $conversion->decrypt());
        static::assertSame($before, $this->tables());

        file_put_contents($file, $key);
        $conversion = $this->world->conversion();
        static::assertSame([], $conversion->status()->unreadable);
        $conversion->decrypt();
        static::assertSame(self::PASSWORD, $this->world->stored($this->elements['core']));
    }

    public function testValuesThatAreLostForGood(): void
    {
        $conversion = $this->world->conversion();
        $conversion->setUp();
        unlink($this->world->keyFile()->path());
        $before = $this->tables();
        $conversion = $this->world->conversion();
        try {
            $conversion->discardLost();
            static::fail('the key may only be missing for a moment');
        } catch (SecretKeyException) {
            static::assertSame($before, $this->tables());
        }

        $conversion->createKey();
        $this->world->write($this->elements['core'], self::PASSWORD);
        static::assertSame(1, $conversion->encrypt());
        static::assertSame(3, $conversion->discardLost());
        static::assertTrue($this->world->isSealed($this->elements['core']), 'readable values stay');
        static::assertNull($this->world->stored($this->elements['agreed']));
        static::assertSame(self::PASSWORD, $this->world->stored($this->elements['other']));
        static::assertSame(['Webhook: n5'], array_map(static fn (StoredSecret $secret): string => $secret->label(), $conversion->status()->unreadable), 'the receiver needs the new secret as well');
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_nuevo5_secret WHERE `name` LIKE 'webhook-in:%'"));
    }

    public function testExpiredSecretsOfWebhooksAreRemoved(): void
    {
        $this->connection->executeStatement('UPDATE s_nuevo5_webhook SET previous_until = ?', [date('Y-m-d H:i:s', time() - 60)]);
        $conversion = $this->world->conversion();
        static::assertCount(4, $conversion->status()->plain);
        $conversion->setUp();
        static::assertNull($this->connection->fetchOne('SELECT previous_secret FROM s_nuevo5_webhook'));
    }

    public function testWithoutAWritableDirectoryEverythingStaysAsItIs(): void
    {
        $before = $this->tables();
        unlink(\dirname($this->world->keyFile()->path()) . '/config.php');
        $conversion = $this->world->conversion();

        static::assertSame(SecretConversion::FAILED, $conversion->setUp());
        static::assertSame($before, $this->tables());
        static::assertSame(SecretKeyFile::MISSING, $this->world->keyFile()->state());
        static::assertCount(1, $this->world->logged);
        static::assertStringNotContainsString(self::PASSWORD, $this->world->logged[0]);
    }

    /**
     * As before migration 3250: the encrypted text does not fit into the column, and the server cuts it off.
     */
    public function testAValueThatTheColumnCutsOffStaysAsItWas(): void
    {
        static::assertSame('', $this->connection->fetchOne('SELECT @@SESSION.sql_mode'), 'the server does not report the loss itself');
        $long = str_repeat('n5', 110);
        $this->connection->executeStatement('UPDATE s_nuevo5_webhook SET secret = ?', [$long]);
        $before = $this->tables();
        $conversion = $this->world->conversion();

        static::assertSame(SecretConversion::FAILED, $conversion->setUp());
        static::assertSame($before, $this->tables());
        static::assertSame(SecretKeyFile::MISSING, $this->world->keyFile()->state(), 'a key without use is removed');
        static::assertCount(1, $this->world->logged);
        static::assertStringNotContainsString($long, $this->world->logged[0]);

        $conversion->createKey();
        try {
            $conversion->encrypt();
            static::fail('A part of a secret must not count as written');
        } catch (SecretKeyException) {
            static::assertSame($before, $this->tables());
        }
        $this->connection->executeStatement("UPDATE s_nuevo5_webhook SET secret = 'whsec_a'");
        static::assertSame(5, $conversion->encrypt());
    }

    public function testAKeyFromTheConfiguration(): void
    {
        $key = SecretKey::generate();
        $next = SecretKey::generate();
        static::assertSame(SecretConversion::DONE, $this->world->conversion(['key' => $key->toText()])->setUp());
        static::assertSame(SecretKeyFile::MISSING, $this->world->keyFile()->state(), 'nothing is written');
        static::assertSame(5, $this->world->conversion(['key' => $next->toText(), 'previous_keys' => [$key->toText()]])->encrypt());
        foreach (['decrypt', 'changeKey'] as $method) {
            try {
                $this->world->conversion(['key' => $next->toText()])->{$method}();
                static::fail($method . ' cannot change config.php');
            } catch (SecretKeyException) {
                static::assertTrue($this->world->isSealed($this->elements['core']));
            }
        }
        static::assertSame(5, $this->world->conversion(['enabled' => false, 'key' => $next->toText()])->decrypt());
        static::assertSame(self::PASSWORD, $this->world->stored($this->elements['core']));
    }

    public function testTheSystemCheckNamesTheSettingButNeverItsValue(): void
    {
        $this->world->useKey(null);
        static::assertSame([['no_key', null]], $this->findings());
        $this->world->useKey(SecretKey::generate());
        static::assertSame([['plain', null]], $this->findings());
        $container = $this->getContainer();
        $container->get(SecretConversion::class)->encrypt();
        static::assertSame([], $this->findings());

        $this->world->useKey(SecretKey::generate());
        $findings = $this->findings();
        static::assertCount(5, $findings);
        static::assertContains(['unreadable', 'n5Password (Shop 1)'], $findings);
        $names = array_map(static fn (StoredSecret $secret): string => $secret->label(), $container->get(SecretConversion::class)->status()->unreadable);
        $command = new CommandTester($container->get(SecretsStatusCommand::class));
        static::assertSame(1, $command->execute([]));
        foreach ($names as $name) {
            static::assertStringContainsString($name, $command->getDisplay());
        }
        static::assertStringNotContainsString(self::PASSWORD, $command->getDisplay());
    }

    /**
     * @return list<array{string, string|null}>
     */
    private function findings(): array
    {
        $check = $this->getContainer()->get(SystemCheckRegistry::class)->get('stored-secrets');

        return array_map(static fn (CheckFinding $finding): array => [$finding->code, $finding->label], $check->findings(new CheckContext(), 50));
    }

    /**
     * @return array{values: string, webhook: string, incoming: string}
     */
    private function tables(): array
    {
        return [
            'values' => serialize(array_map($this->world->stored(...), $this->elements)),
            'webhook' => serialize($this->connection->fetchAllNumeric('SELECT secret, previous_secret FROM s_nuevo5_webhook ORDER BY id')),
            'incoming' => serialize($this->connection->fetchAllNumeric("SELECT `value` FROM s_nuevo5_secret WHERE `name` LIKE 'webhook-in:%'")),
        ];
    }
}
