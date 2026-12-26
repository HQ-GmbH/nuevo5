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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Components_Test_Controller_TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Themes are uploaded on the page of the new backend, the classic action names it.
 */
class ThemeUploadTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
        $auth->setNoAuth();
        $auth->setNoAcl();
    }

    public function testNoFileIsAccepted(): void
    {
        $this->Request()->setMethod('POST');
        $body = $this->dispatch('/backend/theme/upload')->getBody();
        static::assertIsString($body);
        $answer = json_decode($body, true);
        static::assertFalse($answer['success']);
        static::assertStringEndsWith('/shop-themes', $answer['error']);
    }
}
