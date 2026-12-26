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
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Config\Secret\PluginManifests;
use Nuevo5\Components\Config\Secret\PluginSecrets;
use Nuevo5\Components\Config\Secret\SecretConversion;
use Nuevo5\Components\Config\Secret\SecretEnvelope;
use Nuevo5\Components\Config\Secret\SecretKey;
use Nuevo5\Components\Config\Secret\SecretKeyFile;
use Nuevo5\Components\Config\Secret\SecretKeyRing;
use Nuevo5\Components\Config\Secret\SecretKeys;
use Nuevo5\Components\Config\Secret\SecretSearch;
use Nuevo5\Components\Config\Secret\SecretStorage;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Secret\SecretStore;
use Psr\Log\AbstractLogger;
use Shopware\Components\DependencyInjection\Container;
use Stringable;
use Zend_Cache_Core;

/**
 * Keys in the services of the shop without a file next to its config.php, plugins with secret settings, and a conversion
 * with a key file in a directory of its own.
 */
final class SecretWorld
{
    /**
     * @var list<string>
     */
    public array $logged = [];

    private readonly Connection $connection;

    private string $directory = '';

    public function __construct(private readonly Container $container)
    {
        $this->connection = $container->get(Connection::class);
    }

    public function useKey(?SecretKey $key): void
    {
        $this->useRing($key === null ? null : SecretKeyRing::create($key));
    }

    public function useRing(?SecretKeyRing $ring): void
    {
        Closure::bind(static function (SecretKeys $keys) use ($ring): void {
            $keys->reset();
            $keys->loaded = true;
            $keys->ring = $ring;
            $keys->keys = $ring->keys ?? [];
        }, null, SecretKeys::class)($this->container->get(SecretKeys::class));
    }

    public function reset(): void
    {
        $this->container->get(SecretKeys::class)->reset();
        Closure::bind(static function (ExtensionRegistry $registry): void {
            $registry->manifests = [];
        }, null, ExtensionRegistry::class)($this->container->get(ExtensionRegistry::class));
        $this->clearCaches();
        if ($this->directory !== '') {
            foreach (glob($this->directory . '/{,.}*.php', \GLOB_BRACE) ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->directory);
        }
    }

    public function clearCaches(): void
    {
        $this->container->get('cache')->clean();
    }

    /**
     * A plugin with the settings "apiKey" (secret) and "mode".
     *
     * @param array<string, mixed> $manifest further fields of extension.json
     *
     * @return array<string, int> ids of the elements
     */
    public function plugin(string $name, bool $encrypt, array $manifest = []): array
    {
        $this->connection->insert('s_core_plugins', [
            'namespace' => 'ShopwarePlugins', 'name' => $name, 'label' => $name, 'source' => 'php unit', 'active' => 1, 'added' => date('Y-m-d H:i:s'), 'installation_date' => date('Y-m-d H:i:s'), 'version' => '1.0.0',
            'capability_update' => 0, 'capability_install' => 0, 'capability_enable' => 1, 'capability_secure_uninstall' => 1,
        ]);
        $pluginId = (int) $this->connection->lastInsertId();
        $elements = $this->form($name, $pluginId, ['apiKey' => 'password', 'mode' => 'text']);
        $manifest = ExtensionManifest::parse((string) json_encode(['sdk' => '1.0', 'prefix' => 'acme-n5', 'encryptSettings' => $encrypt] + $manifest));
        $this->manifest($name, $manifest);

        return $elements;
    }

    public function manifest(string $name, ExtensionManifest $manifest): void
    {
        Closure::bind(static function (ExtensionRegistry $registry) use ($name, $manifest): void {
            $registry->manifests[$name] = $manifest;
        }, null, ExtensionRegistry::class)($this->container->get(ExtensionRegistry::class));
    }

    /**
     * @param array<string, string> $elements type by name
     *
     * @return array<string, int> ids of the elements
     */
    public function form(string $name, ?int $pluginId, array $elements): array
    {
        $this->connection->insert('s_core_config_forms', ['name' => $name, 'label' => $name, 'position' => 0, 'plugin_id' => $pluginId]);
        $formId = (int) $this->connection->lastInsertId();
        $ids = [];
        foreach ($elements as $element => $type) {
            $this->connection->insert('s_core_config_elements', [
                'form_id' => $formId, 'name' => $element, 'label' => $element, 'type' => $type, 'value' => serialize(''), 'required' => 0, 'position' => 0, 'scope' => 1, 'options' => serialize([]),
            ]);
            $ids[$element] = (int) $this->connection->lastInsertId();
        }

        return $ids;
    }

    /**
     * Writes the table directly, as some plugins do.
     */
    public function write(int $element, mixed $value, int $shop = 1): void
    {
        $this->connection->delete('s_core_config_values', ['element_id' => $element, 'shop_id' => $shop]);
        $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => $shop, 'value' => serialize($value)]);
        $this->clearCaches();
    }

    /**
     * Content of the table.
     */
    public function stored(int $element, int $shop = 1): mixed
    {
        $value = $this->connection->fetchOne('SELECT value FROM s_core_config_values WHERE element_id = ? AND shop_id = ?', [$element, $shop]);

        return \is_string($value) ? unserialize($value, ['allowed_classes' => false]) : null;
    }

    public function isSealed(int $element, int $shop = 1): bool
    {
        return SecretEnvelope::isEnvelope($this->stored($element, $shop));
    }

    /**
     * @param array<string, mixed> $options nuevo5_secrets of config.php
     * @param list<SecretStore>    $stores  services of plugins that are switched on
     */
    public function conversion(array $options = [], array $stores = []): SecretConversion
    {
        $keys = new SecretKeys($options, $this->keyFile());
        $logger = new class($this) extends AbstractLogger {
            public function __construct(private readonly SecretWorld $world)
            {
            }

            /**
             * @param array<mixed> $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->world->logged[] = $message . json_encode($context);
            }
        };
        $cache = $this->container->get(Zend_Cache_Core::class);
        $plugins = new PluginSecrets($stores, $this->container->get('events'), $this->container->get(PluginManifests::class), $keys, $this->connection);
        $secrets = new SettingSecrets($keys, $this->connection, $cache, fn (): PluginManifests => $this->container->get(PluginManifests::class), static fn () => $logger);

        return new SecretConversion($this->connection, $keys, new SecretStorage($this->connection, $secrets), $cache, static fn () => $logger, $plugins, new SecretSearch($this->connection));
    }

    public function keyFile(): SecretKeyFile
    {
        if ($this->directory === '') {
            $this->directory = sys_get_temp_dir() . '/n5_secret_' . bin2hex(random_bytes(6));
            mkdir($this->directory);
            file_put_contents($this->directory . '/config.php', '<?php return [];');
        }

        return new SecretKeyFile($this->directory, 'testing');
    }
}
