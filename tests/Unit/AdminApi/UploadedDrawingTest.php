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

use Nuevo5\AdminApi\ImportExport\TableValues;
use Nuevo5\AdminApi\Media\SvgCheck;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class UploadedDrawingTest extends TestCase
{
    public function testDrawingsAreChecked(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h9v9z"/></svg>';
        static::assertTrue($this->accepts($svg, 'n5.svg'));
        static::assertFalse($this->accepts('<svg xmlns="http://www.w3.org/2000/svg"><path></svg>', 'n5.SVG'));
        static::assertTrue($this->accepts('Text', 'n5.txt'));
    }

    public function testCellsOfLists(): void
    {
        $values = ['-1,50' => '-1,50', '+3' => '+3', 'Text' => 'Text', '=1+1' => "'=1+1", '-a' => "'-a", '' => ''];
        foreach ($values as $value => $expected) {
            static::assertSame($expected, TableValues::protectCell((string) $value));
        }
        static::assertSame(-5, TableValues::protectCell(-5));
        static::assertNull(TableValues::protectCell(null));
    }

    private function accepts(string $content, string $name): bool
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5svg');
        file_put_contents($path, $content);
        try {
            return SvgCheck::accepts(new UploadedFile($path, $name, null, null, true));
        } finally {
            unlink($path);
        }
    }
}
