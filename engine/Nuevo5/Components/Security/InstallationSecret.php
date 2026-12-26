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

namespace Nuevo5\Components\Security;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Config\Secret\SecretStorage;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;
use RuntimeException;
use SensitiveParameter;

/**
 * Random secrets of the installation (256 bits, table s_nuevo5_secret), one for each use and made on first use. They
 * sign links in mails and check incoming webhooks; without its secret all links of a use become invalid.
 *
 * Secrets of incoming webhooks are encrypted: another service knows them as well. The others are only of use together
 * with this database, and the pages of the shop must not depend on a key.
 */
final class InstallationSecret
{
    /**
     * @var array<string, string>
     */
    private array $secrets = [];

    public function __construct(private readonly Connection $connection, private readonly ?SettingSecrets $encryption = null)
    {
    }

    public function get(string $name): string
    {
        if (isset($this->secrets[$name])) {
            return $this->secrets[$name];
        }
        $secret = $this->read($name);
        if ($secret === '') {
            $this->connection->executeStatement(
                'INSERT IGNORE INTO s_nuevo5_secret (`name`, `value`, created_at) VALUES (?, ?, ?)',
                [$name, $this->seal($name, bin2hex(random_bytes(32))), date('Y-m-d H:i:s')]
            );
            // Another process may have been faster
            $secret = $this->read($name);
        }
        if ($secret === '') {
            throw new RuntimeException('The secret of the installation could not be stored.');
        }

        return $this->secrets[$name] = $secret;
    }

    /**
     * Replaces a secret; everything signed with the old one becomes invalid at once.
     */
    public function renew(string $name): string
    {
        $secret = bin2hex(random_bytes(32));
        $this->connection->executeStatement(
            'INSERT INTO s_nuevo5_secret (`name`, `value`, created_at) VALUES (:name, :value, :now) ON DUPLICATE KEY UPDATE `value` = :value, created_at = :now',
            ['name' => $name, 'value' => $this->seal($name, $secret), 'now' => date('Y-m-d H:i:s')]
        );

        return $this->secrets[$name] = $secret;
    }

    private function read(string $name): string
    {
        $stored = (string) $this->connection->fetchOne('SELECT `value` FROM s_nuevo5_secret WHERE `name` = ?', [$name]);
        if ($this->encryption === null || !str_starts_with($name, IncomingSecrets::USE)) {
            return $stored;
        }

        return $this->encryption->open(SecretStorage::incomingContext($name), $stored)
            ?? throw new RuntimeException('The secret of an incoming webhook cannot be decrypted. See "bin/console nuevo5:secrets:status".');
    }

    private function seal(string $name, #[SensitiveParameter] string $secret): string
    {
        return $this->encryption === null || !str_starts_with($name, IncomingSecrets::USE)
            ? $secret
            : $this->encryption->seal(SecretStorage::incomingContext($name), $secret);
    }
}
