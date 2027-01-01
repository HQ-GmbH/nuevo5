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

namespace Shopware\Tests\Unit\PluginMigration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The lists of services, signatures and entities of the core that the plugin migration uses.
 */
class CoreDataTest extends TestCase
{
    public function testTheGeneratedListsMatchTheCore(): void
    {
        $root = \dirname(__DIR__, 3);
        $process = new Process([\PHP_BINARY, '-d', 'memory_limit=1G', $root . '/build/plugin-migration/generate-core-data.php', '--check'], $root, null, null, 300);
        $process->run();

        static::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }
}
