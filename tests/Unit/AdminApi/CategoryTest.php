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

use Nuevo5\AdminApi\Category\CategoryPaths;
use Nuevo5\AdminApi\Category\CategoryRuns;
use Nuevo5\AdminApi\Controller\CategoryController;
use PHPUnit\Framework\TestCase;

class CategoryTest extends TestCase
{
    public function testTemplatesOfTheSetting(): void
    {
        static::assertSame([], CategoryController::templates(''));
        static::assertSame(
            [['file' => 'index.tpl', 'name' => 'Standard'], ['file' => 'a.tpl', 'name' => 'a.tpl'], ['file' => 'b.tpl', 'name' => 'B: groß']],
            CategoryController::templates('index.tpl:Standard; a.tpl ;:leer;b.tpl:B: groß;')
        );
    }

    public function testPath(): void
    {
        static::assertSame('', CategoryPaths::path([]));
        static::assertSame('|5|3|', CategoryPaths::path([5, 3]));
    }

    public function testRunType(): void
    {
        static::assertLessThanOrEqual(20, \strlen(CategoryRuns::TYPE));
    }
}
