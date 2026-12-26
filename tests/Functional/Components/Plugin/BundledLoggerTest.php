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

namespace Shopware\Tests\Functional\Components\Plugin;

use Monolog\Logger as MonologLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware\Components\Logger;
use Symfony\Component\Process\PhpProcess;

/**
 * Many plugins bring their own psr/log or Monolog, and their autoloader comes first. The logger of the shop does not work
 * with an older version, so its classes have to be loaded before the first plugin.
 */
class BundledLoggerTest extends TestCase
{
    public function testLoggerOfTheShopIsLoadedBeforeThePlugins(): void
    {
        $process = new PhpProcess(<<<'PHP'
            <?php
            require 'engine/Nuevo5/Components/Autoload/DeferredFiles.php';
            Nuevo5\Components\Autoload\DeferredFiles::allow();
            require 'autoload.php';

            $kernel = new class('testing', true) extends Shopware\Tests\Functional\TestKernel {
                protected function createPluginInitializer(PDO $connection, array $pluginDirectories): Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer
                {
                    echo json_encode([...get_declared_classes(), ...get_declared_interfaces()], JSON_THROW_ON_ERROR);
                    exit;
                }
            };
            $kernel->boot();
            PHP, __DIR__ . '/../../../..');
        $process->mustRun();
        $classes = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        foreach ([Logger::class, MonologLogger::class, LoggerInterface::class] as $class) {
            static::assertContains($class, $classes);
        }
    }
}
