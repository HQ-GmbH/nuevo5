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

namespace Shopware\Recovery\Install\Service;

use PDO;
use PDOException;
use Throwable;

/**
 * Tells whether this directory already contains an installed shop: config.php names a database, and the shop in it has
 * users of the backend. Without config.php, or with a database that is still empty, there is none.
 */
class ExistingShop
{
    private const UNKNOWN_DATABASE = 1049;
    private const UNKNOWN_TABLE = 1146;

    public function __construct(private readonly string $shopPath)
    {
    }

    public function exists(): bool
    {
        if ($this->isCopyInsideAShop()) {
            return true;
        }
        $file = $this->getConfigurationFile();
        if ($file === null) {
            return false;
        }
        try {
            $config = $this->loadConfiguration($file);
            if ($config === null) {
                return false;
            }
            $statement = $this->connect($config)->query('SELECT COUNT(*) FROM s_core_auth');

            return $statement === false || (int) $statement->fetchColumn() > 0;
        } catch (PDOException $exception) {
            $isEmpty = \in_array((int) ($exception->errorInfo[1] ?? 0), [self::UNKNOWN_DATABASE, self::UNKNOWN_TABLE], true);

            return !$isEmpty || $this->isUpdating();
        } catch (Throwable $exception) {
            // The configuration was changed by hand and only works within the shop
            return true;
        }
    }

    /**
     * @param array<string, mixed> $config section "db" of config.php
     */
    protected function connect(array $config): PDO
    {
        $dsn = 'mysql:host=' . (($config['host'] ?? '') ?: 'localhost');
        foreach (['port' => 'port', 'socket' => 'unix_socket', 'unix_socket' => 'unix_socket', 'dbname' => 'dbname'] as $key => $name) {
            if (!empty($config[$key])) {
                $dsn .= ';' . $name . '=' . $config[$key];
            }
        }

        return new PDO(
            $dsn,
            $config['username'] ?? '',
            $config['password'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5] + (array) ($config['pdoOptions'] ?? [])
        );
    }

    /**
     * Directories of recovery/update.
     */
    private function isCopyInsideAShop(): bool
    {
        $path = rtrim(str_replace('\\', '/', $this->shopPath), '/');

        return preg_match('#^(.*)/files/(?:update/files|backup/[^/]+)$#D', $path, $match) === 1
            && is_file($match[1] . '/shopware.php');
    }

    private function isUpdating(): bool
    {
        return is_dir($this->shopPath . '/update-assets') || is_file($this->shopPath . '/files/update/update.json');
    }

    /**
     * The file that the shop reads, in the same order (engine/Shopware/Configs/Default.php).
     */
    private function getConfigurationFile(): ?string
    {
        foreach (['/config_production.php', '/config.php'] as $file) {
            if (is_file($this->shopPath . $file)) {
                return $this->shopPath . $file;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null null if no database is set yet, as in the template config.php.dist
     */
    private function loadConfiguration(string $configurationFile): ?array
    {
        ob_start();
        try {
            $config = (static fn (string $file): mixed => include $file)($configurationFile);
        } finally {
            ob_end_clean();
        }
        $database = \is_array($config) ? array_change_key_case($config)['db'] ?? null : null;
        if (!\is_array($database)) {
            return null;
        }
        foreach (['username', 'dbname', 'factory'] as $key) {
            $value = $database[$key] ?? '';
            if ($value !== '' && !(\is_string($value) && str_starts_with($value, '%db.'))) {
                return $database;
            }
        }

        return null;
    }
}
