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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Enlight_Components_Test_Controller_TestCase;
use Enlight_Controller_Exception;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An address with an unknown action is "not found" (404), not an error of the server (503).
 */
class UnknownActionTest extends Enlight_Components_Test_Controller_TestCase
{
    #[DataProvider('addresses')]
    public function testUnknownActionIsNotFound(string $address): void
    {
        $this->expectException(Enlight_Controller_Exception::class);
        $this->expectExceptionCode(Enlight_Controller_Exception::ActionNotFound);
        $this->dispatch($address, true);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'media' => ['/media/image/n5-unknown.jpg'];
        yield 'blog' => ['/blog/n5unknown'];
        yield 'checkout' => ['/checkout/n5unknown'];
        yield 'widget' => ['/widgets/listing/n5unknown'];
    }
}
