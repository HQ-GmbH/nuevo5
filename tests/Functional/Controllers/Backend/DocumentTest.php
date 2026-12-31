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
use Enlight_Controller_Exception;
use Enlight_Controller_Request_RequestTestCase;
use Nuevo5\AdminApi\Http\FrameResponse;
use ReflectionClass;
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Controllers_Backend_Document;

/**
 * Values entered for a document are plain text.
 */
class DocumentTest extends Enlight_Components_Test_Controller_TestCase
{
    use BackendRoleTrait;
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

    /**
     * A document that is no preview is stored for the order, this needs the right to change orders.
     */
    public function testOnlyThePreviewIsOpenedWithoutTokenAndWithTheRightToRead(): void
    {
        $controller = (new ReflectionClass(Shopware_Controllers_Backend_Document::class))->newInstanceWithoutConstructor();
        foreach ([[[], []], [['preview' => '0'], []], [['preview' => '1'], ['index']]] as [$params, $expected]) {
            $request = new Enlight_Controller_Request_RequestTestCase();
            $request->setParams($params);
            $controller->setRequest($request);
            static::assertSame($expected, $controller->getWhitelistedCSRFActions());
        }

        $documents = fn (): array => $this->getContainer()->get('dbal_connection')->fetchAllAssociative('SELECT * FROM s_order_documents ORDER BY id');
        $before = $documents();
        $this->signInWithRole($this->createRole(['order' => ['read']]));

        $this->resetWithRights();
        try {
            $this->dispatch('/backend/document/index?id=57&typ=1&renderer=html');
            static::fail('The document was not refused');
        } catch (Enlight_Controller_Exception $exception) {
            static::assertSame(401, $exception->getCode());
        }
        static::assertSame($before, $documents());

        $this->resetWithRights();
        $this->dispatch('/backend/document/index?id=57&typ=1&renderer=html&preview=1');
        $body = $this->Response()->getBody();
        static::assertIsString($body);
        static::assertStringContainsString('<html', $body);
        static::assertSame($before, $documents());
    }
}
