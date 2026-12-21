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

namespace Shopware\Tests\Unit\Tools;

use Nuevo5\Tools\AdminApi\EndpointList;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/../../../tools/admin-api/EndpointList.php';

/**
 * List of the guide pages in docs/admin-api/README.md (tools/admin-api/openapi.php).
 */
class EndpointListTest extends TestCase
{
    private const OLD = "# Head\n\n" . EndpointList::BEGIN . "\n<<<<<<< conflict\n" . EndpointList::END . "\n\nFoot\n";

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-endpoints-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        file_put_contents(
            $this->directory . '/admin-api.xml',
            '<import resource="admin-api/second.xml"/><import resource="admin-api/planned.xml"/><import resource="admin-api/first.xml"/>'
        );
        file_put_contents($this->directory . '/first.md', "# Admin-API: Eins | Zwei\n\nText\n");
        file_put_contents($this->directory . '/second.md', "# Admin-API: Drei\n");
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testListsPagesInTheOrderOfTheImports(): void
    {
        $list = new EndpointList($this->directory . '/admin-api.xml', $this->directory);
        $updated = $list->update(self::OLD);

        static::assertSame(
            "# Head\n\n" . EndpointList::BEGIN . "\n\n| Modul | Seite |\n|---|---|\n"
            . "| Drei | [`second.md`](./second.md) |\n| Eins \\| Zwei | [`first.md`](./first.md) |\n\n"
            . EndpointList::END . "\n\nFoot\n",
            $updated
        );
        static::assertSame($updated, $list->update($updated));
    }

    public function testPageWithoutTitleIsRejected(): void
    {
        file_put_contents($this->directory . '/second.md', "Text\n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('docs/admin-api/second.md: the first line must be');
        (new EndpointList($this->directory . '/admin-api.xml', $this->directory))->update(self::OLD);
    }

    public function testMissingMarkersAreRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('docs/admin-api/README.md needs the lines');
        (new EndpointList($this->directory . '/admin-api.xml', $this->directory))->update("# Head\n");
    }
}
