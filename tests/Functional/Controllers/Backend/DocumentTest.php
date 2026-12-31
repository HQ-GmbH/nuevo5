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
use Nuevo5\AdminApi\Http\FrameResponse;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Values entered for a document are plain text.
 */
class DocumentTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->getContainer()->get('backendsession')->clear();
        $this->getContainer()->reset('acl');
        $this->getContainer()->reset('auth');
        $this->reset();
    }

    public function testPreviewShowsEnteredValuesAsText(): void
    {
        $this->callBackend('document/index', [
            'id' => 57,
            'typ' => 1,
            'preview' => 1,
            'renderer' => 'html',
            'date' => '24.12.2026 <i>marker-date</i>',
            'docComment' => "Größe <i>marker-comment</i>\nZwei",
        ]);
        $html = $this->Response()->getBody();
        static::assertIsString($html);

        static::assertStringContainsString('24.12.2026 &lt;i&gt;marker-date&lt;/i&gt;', $html);
        static::assertStringContainsString("Größe &lt;i&gt;marker-comment&lt;/i&gt;<br>\nZwei", $html);
        static::assertSame(FrameResponse::POLICY, $this->Response()->getHeader('content-security-policy'));
    }
}
