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

namespace Shopware\Tests\Unit\Bundle\StaticContentBundle;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StaticContentBundle\Exception\EsdNotFoundException;
use Shopware\Bundle\StaticContentBundle\Gateway\EsdGatewayInterface;
use Shopware\Bundle\StaticContentBundle\Service\Core\EsdService;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\Esd;
use Shopware_Components_Config;

class EsdServiceTest extends TestCase
{
    #[DataProvider('filesInTheFolder')]
    public function testLocation(string $file): void
    {
        static::assertSame('esd-folder/' . $file, $this->location($file));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesInTheFolder(): iterable
    {
        yield 'file' => ['handbuch.pdf'];
        yield 'subfolder' => ['2026/handbuch.pdf'];
        yield 'two dots in the name' => ['handbuch..v2.pdf'];
    }

    #[DataProvider('filesOutsideTheFolder')]
    public function testFileHasToBeInTheEsdFolder(string $file): void
    {
        $this->expectException(EsdNotFoundException::class);
        $this->location($file);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesOutsideTheFolder(): iterable
    {
        yield 'parent folder' => ['../n5.txt'];
        yield 'parent folder in the middle' => ['2026/../../n5.txt'];
        yield 'backslash' => ['..\\n5.txt'];
    }

    private function location(string $file): string
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('offsetGet')->willReturn('esd-folder');
        $esd = new Esd();
        $esd->setFile($file);

        return (new EsdService($config, static::createStub(EsdGatewayInterface::class)))->getLocation($esd);
    }
}
