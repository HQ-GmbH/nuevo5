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

namespace Shopware\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * A feed that fails shows a short text, the details are in the log.
 */
class ExportErrorTest extends TestCase
{
    public function testDetailsAreOnlyInTheLog(): void
    {
        $process = new Process([\PHP_BINARY, __DIR__ . '/_files/export-error.php']);
        $process->run();

        static::assertSame('The export could not be created. Details are in the log.', $process->getOutput(), $process->getErrorOutput());
        static::assertStringContainsString('error: marker of the database (feed 7)', $process->getErrorOutput());
    }
}
