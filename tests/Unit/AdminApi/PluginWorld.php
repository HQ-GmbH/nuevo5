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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Plugin\PluginDirectories;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

/**
 * Plugin directories of a shop in a temporary directory. Tests of the plugin management only touch plugins they
 * create here, never those of the installation.
 */
final class PluginWorld
{
    public readonly string $root;

    private readonly Filesystem $filesystem;

    public function __construct()
    {
        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir() . '/nuevo5_plugins_' . bin2hex(random_bytes(6));
        foreach (['Default/Core/Cron', 'Local', 'Community/Frontend', 'plugins', 'project', 'work'] as $directory) {
            $this->filesystem->mkdir($this->root . '/' . $directory);
        }
        $this->write('Default/Core/Cron/Bootstrap.php', '<?php class Shopware_Plugins_Core_Cron_Bootstrap extends Shopware_Components_Plugin_Bootstrap {}');
    }

    public function remove(): void
    {
        $this->filesystem->remove($this->root);
    }

    /**
     * @return array<string, string>
     */
    public function paths(): array
    {
        return [
            'Default' => $this->root . '/Default/',
            'Local' => $this->root . '/Local/',
            'Community' => $this->root . '/Community/',
            'ShopwarePlugins' => $this->root . '/plugins/',
            'ProjectPlugins' => $this->root . '/project/',
        ];
    }

    public function directories(): PluginDirectories
    {
        return new PluginDirectories($this->paths(), $this->root . '/work');
    }

    public function write(string $file, string $content): void
    {
        $this->filesystem->dumpFile($this->root . '/' . $file, $content);
    }

    /**
     * Files of a plugin, keyed by their path below the directory of the plugin.
     *
     * @return array<string, string>
     */
    public static function files(string $name, string $version = '1.0.0', string $body = '', string $manifest = ''): array
    {
        return [
            $name . '.php' => '<?php namespace ' . $name . '; class ' . $name . ' extends \Shopware\Components\Plugin { ' . $body . ' }',
            'plugin.xml' => '<?xml version="1.0" encoding="utf-8"?><plugin><label lang="de">Prüf-Plugin</label><label>Test plugin</label>'
                . '<version>' . $version . '</version><author>Example GmbH</author>' . $manifest . '</plugin>',
        ];
    }

    /**
     * @param array<string, string> $files
     */
    public function addPlugin(string $directory, array $files): void
    {
        foreach ($files as $file => $content) {
            $this->write($directory . '/' . $file, $content);
        }
    }

    /**
     * @param array<string, string> $files paths below $prefix
     */
    public function zip(string $prefix, array $files): string
    {
        $path = $this->root . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Cannot create ' . $path);
        }
        foreach ($files as $file => $content) {
            $zip->addFromString($prefix . '/' . $file, $content);
        }
        $zip->close();

        return $path;
    }
}
