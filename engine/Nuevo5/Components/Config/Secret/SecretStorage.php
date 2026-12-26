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

namespace Nuevo5\Components\Config\Secret;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Config\SecretSetting;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;
use SensitiveParameter;

/**
 * All places in the database whose secrets are encrypted: secret settings, secrets of outgoing and of incoming webhooks.
 */
final class SecretStorage
{
    public const SETTING = 'setting';
    public const WEBHOOK = 'webhook';
    public const WEBHOOK_PREVIOUS = 'webhook-old';
    public const INCOMING = 'incoming';

    /**
     * Also valid for the previous secret of a webhook, which is a copy.
     */
    public const CONTEXT_WEBHOOK = 'webhook';

    public function __construct(private readonly Connection $connection, private readonly SettingSecrets $secrets)
    {
    }

    public static function incomingContext(string $name): string
    {
        return 'incoming.' . substr($name, \strlen(IncomingSecrets::USE));
    }

    /**
     * Secrets with a value.
     *
     * @return list<StoredSecret>
     */
    public function all(): array
    {
        return [...$this->settings(), ...$this->webhooks(), ...$this->incoming()];
    }

    /**
     * Previous secrets of webhooks are valid for a short time only.
     */
    public function removeExpired(): void
    {
        $this->connection->executeStatement(
            'UPDATE s_nuevo5_webhook SET previous_secret = NULL, previous_until = NULL WHERE previous_secret IS NOT NULL AND (previous_until IS NULL OR previous_until <= ?)',
            [date('Y-m-d H:i:s')]
        );
    }

    /**
     * Gives up a secret that cannot be decrypted: a setting becomes empty, the secret of an incoming webhook is made anew
     * on its next use. False for the secret of an outgoing webhook: only the backend can renew it, because the receiver
     * needs it as well. Call it in a transaction.
     */
    public function discard(StoredSecret $secret): bool
    {
        if ($secret->store === self::SETTING) {
            return $this->write($secret, serialize(null));
        }

        return match ($secret->store) {
            self::WEBHOOK => false,
            self::WEBHOOK_PREVIOUS => $this->connection->update('s_nuevo5_webhook', ['previous_secret' => null, 'previous_until' => null], ['id' => (int) $secret->id, 'previous_secret' => $secret->content]) > 0,
            self::INCOMING => $this->connection->delete('s_nuevo5_secret', ['`name`' => (string) $secret->id, '`value`' => $secret->content]) > 0,
        };
    }

    /**
     * Writes the new content of a secret, encrypted or not. False if somebody else has changed it since it was read. Call
     * it in a transaction.
     *
     * @throws SecretKeyException if the database did not take the whole content
     */
    public function write(StoredSecret $secret, #[SensitiveParameter] string $content): bool
    {
        $stored = $this->read($secret);
        if ($stored === null || self::content($secret->store, $stored) !== $secret->content) {
            return false;
        }
        $new = $secret->store === self::SETTING && SecretEnvelope::isEnvelope($content) ? serialize($content) : $content;
        $this->connection->executeStatement(match ($secret->store) {
            self::SETTING => 'UPDATE s_core_config_values SET value = ? WHERE id = ?',
            self::WEBHOOK => 'UPDATE s_nuevo5_webhook SET secret = ? WHERE id = ?',
            self::WEBHOOK_PREVIOUS => 'UPDATE s_nuevo5_webhook SET previous_secret = ? WHERE id = ?',
            self::INCOMING => 'UPDATE s_nuevo5_secret SET `value` = ? WHERE `name` = ?',
        }, [$new, $secret->id]);
        // Without the migration a column is too short, and not every server reports that
        if ($this->read($secret) !== $new) {
            throw new SecretKeyException('A stored secret could not be written completely. Run the migrations of the database first.');
        }

        return true;
    }

    private function read(StoredSecret $secret): ?string
    {
        $stored = $this->connection->fetchOne(match ($secret->store) {
            self::SETTING => 'SELECT value FROM s_core_config_values WHERE id = ? FOR UPDATE',
            self::WEBHOOK => 'SELECT secret FROM s_nuevo5_webhook WHERE id = ? FOR UPDATE',
            self::WEBHOOK_PREVIOUS => 'SELECT previous_secret FROM s_nuevo5_webhook WHERE id = ? FOR UPDATE',
            self::INCOMING => 'SELECT `value` FROM s_nuevo5_secret WHERE `name` = ? FOR UPDATE',
        }, [$secret->id]);

        return \is_string($stored) ? $stored : null;
    }

    /**
     * @return list<StoredSecret>
     */
    private function settings(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT v.id, v.element_id, v.shop_id, v.value, e.name, e.type, e.options, f.plugin_id, f.name AS form, p.name AS plugin, p.source
               FROM s_core_config_values v
               JOIN s_core_config_elements e ON e.id = v.element_id
               LEFT JOIN s_core_config_forms f ON f.id = e.form_id
               LEFT JOIN s_core_plugins p ON p.id = f.plugin_id
              WHERE e.type = 'password' OR e.options LIKE '%password%' OR e.options LIKE '%secret%' OR v.value LIKE ?
              ORDER BY v.id",
            ['%' . SecretEnvelope::PREFIX . '%']
        );
        $secrets = [];
        foreach ($rows as $row) {
            $stored = (string) $row['value'];
            $sealed = SettingSecrets::envelopeIn($stored) !== null;
            if (!$sealed) {
                $value = @unserialize($stored, ['allowed_classes' => false]);
                if (SecretSetting::mask($value) === $value) {
                    continue;
                }
            }
            $eligible = $this->secrets->isEligible($row);
            if ($sealed || $eligible) {
                $secrets[] = new StoredSecret(
                    self::SETTING,
                    (int) $row['id'],
                    SettingSecrets::settingContext((int) $row['element_id']),
                    $row['plugin_id'] === null ? (string) $row['name'] : $row['form'] . ': ' . $row['name'],
                    (int) $row['shop_id'],
                    $eligible,
                    self::content(self::SETTING, $stored)
                );
            }
        }

        return $secrets;
    }

    /**
     * @return list<StoredSecret>
     */
    private function webhooks(): array
    {
        $secrets = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, secret, previous_secret, previous_until FROM s_nuevo5_webhook ORDER BY id') as $row) {
            $previous = $row['previous_until'] > date('Y-m-d H:i:s') ? $row['previous_secret'] : null;
            foreach ([self::WEBHOOK => $row['secret'], self::WEBHOOK_PREVIOUS => $previous] as $store => $content) {
                if (\is_string($content) && $content !== '') {
                    $secrets[] = new StoredSecret($store, (int) $row['id'], self::CONTEXT_WEBHOOK, 'Webhook: ' . $row['name'], null, true, $content);
                }
            }
        }

        return $secrets;
    }

    /**
     * @return list<StoredSecret>
     */
    private function incoming(): array
    {
        $secrets = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT `name`, `value` FROM s_nuevo5_secret WHERE `name` LIKE ? ORDER BY `name`', [IncomingSecrets::USE . '%']) as $name => $content) {
            $secrets[] = new StoredSecret(self::INCOMING, (string) $name, self::incomingContext((string) $name), 'Webhook (incoming): ' . substr((string) $name, \strlen(IncomingSecrets::USE)), null, true, (string) $content);
        }

        return $secrets;
    }

    private static function content(string $store, #[SensitiveParameter] string $stored): string
    {
        return $store === self::SETTING ? SettingSecrets::envelopeIn($stored) ?? $stored : $stored;
    }
}
