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
use Nuevo5\PluginSdk\Secret\PluginSecret;
use Nuevo5\PluginSdk\Secret\SecretStore;
use RuntimeException;

/**
 * Encrypted values of a plugin. They are in rows of s_core_snippets with the name of the plugin as namespace: a table of
 * its own would end the transaction of the test.
 */
final class TableStore implements SecretStore
{
    public const TABLE = 's_core_snippets';

    public bool $fails = false;

    public function __construct(private readonly Connection $connection, private readonly string $name)
    {
    }

    public function plugin(): string
    {
        return $this->name;
    }

    public function add(string $name, string $content): void
    {
        $now = date('Y-m-d H:i:s');
        $this->connection->insert(self::TABLE, ['namespace' => $this->name, 'shopID' => 1, 'localeID' => 1, 'name' => $name, '`value`' => $content, 'created' => $now, 'updated' => $now, 'dirty' => 0]);
    }

    /**
     * @return array<string, string>
     */
    public function contents(): array
    {
        return array_map(strval(...), $this->connection->fetchAllKeyValue('SELECT name, `value` FROM s_core_snippets WHERE namespace = ? ORDER BY id', [$this->name]));
    }

    public function secrets(): iterable
    {
        foreach ($this->contents() as $name => $content) {
            yield new PluginSecret((string) $name, 'acme.token', $content);
        }
    }

    public function read(PluginSecret $secret): ?string
    {
        $content = $this->connection->fetchOne('SELECT `value` FROM s_core_snippets WHERE namespace = ? AND name = ? FOR UPDATE', [$this->name, $secret->place]);

        return \is_string($content) ? $content : null;
    }

    public function write(PluginSecret $secret, string $content): void
    {
        if ($this->fails) {
            throw new RuntimeException('Cannot store ' . $secret->content);
        }
        $this->connection->executeStatement('UPDATE s_core_snippets SET `value` = ? WHERE namespace = ? AND name = ?', [$content, $this->name, $secret->place]);
    }

    public function discard(PluginSecret $secret): bool
    {
        $this->write($secret, '');

        return true;
    }
}
