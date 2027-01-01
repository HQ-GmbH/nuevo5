<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-24; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use Enlight_Template_Manager;
use Enlight_View_Default;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionNotAllowedException;
use Shopware\Models\Media\Media;
use Shopware\Models\Shop\Locale;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Controllers_Backend_MediaManager;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class MediaManagerTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private bool $useAcl = true;

    protected function setUp(): void
    {
        parent::setUp();
        // The actions are called without a dispatch, so the authentication plugin does not know its ACL yet
        $auth = Shopware()->Plugins()->Backend()->Auth();
        $this->useAcl = $auth->shouldUseAcl();
        $auth->setNoAcl();
    }

    protected function tearDown(): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl(!$this->useAcl);
        parent::tearDown();
    }

    /**
     * Creates a new album,
     * checks if the new album has inherited the parents settings
     * and deletes it afterwards
     */
    public function testAlbumInheritance(): void
    {
        $params = [
            'albumID' => '',
            'createThumbnails' => '',
            'iconCls' => 'sprite-target',
            'id' => '',
            'leaf' => false,
            'mediaCount' => '',
            'parentId' => '-11',
            'position' => '',
            'text' => 'PHPUNIT_ALBUM',
            'thumbnailSize' => '',
        ];

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setParams($params);

        $controller = $this->getController();
        $controller->setRequest($request);
        $controller->saveAlbumAction();

        $jsonBody = $controller->View()->getAssign();
        static::assertTrue($jsonBody['success']);

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setParams(['albumId' => '-11']);
        $controller = $this->getController();
        $controller->getAlbumsAction();

        $jsonBody = $controller->View()->getAssign();
        static::assertTrue($jsonBody['success']);

        $parentNode = null;
        foreach ($jsonBody['data'] as $nodes) {
            if ($nodes['id'] === -11) {
                $parentNode = $nodes;
                break;
            }
        }

        $newAlbum = $parentNode['data'][0];

        static::assertEquals($parentNode['thumbnailSize'], $newAlbum['thumbnailSize']);
        static::assertEquals($parentNode['thumbnailHighDpi'], $newAlbum['thumbnailHighDpi']);
        static::assertEquals($parentNode['thumbnailHighDpiQuality'], $newAlbum['thumbnailHighDpiQuality']);
        static::assertEquals($parentNode['thumbnailQuality'], $newAlbum['thumbnailQuality']);
        static::assertEquals($parentNode['createThumbnails'], $newAlbum['createThumbnails']);
        static::assertEquals($parentNode['id'], $newAlbum['parentId']);
        static::assertEquals(1, $newAlbum['leaf']);
        static::assertEquals('sprite-target', $newAlbum['iconCls']);

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setParam('albumID', $newAlbum['id']);
        $controller = $this->getController();
        $controller->setRequest($request);
        $controller->removeAlbumAction();
        $jsonBody = $controller->View()->getAssign();

        static::assertTrue($jsonBody['success']);
    }

    public function testResolveAlbumDataRemoveWhiteSpaces(): void
    {
        $params = [
            'albumID' => '',
            'createThumbnails' => '',
            'iconCls' => 'sprite-target',
            'id' => '',
            'leaf' => false,
            'mediaCount' => '',
            'position' => '',
            'text' => 'PHPUNIT_ALBUM',
            'thumbnailSize' => [
                [
                    'index' => 6,
                    'value' => '50 x 50',
                ],
            ],
        ];

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setParams($params);

        $controller = $this->getController();
        $controller->setRequest($request);
        $controller->saveAlbumAction();

        $jsonBody = $controller->View()->getAssign();
        static::assertTrue($jsonBody['success']);

        $albumId = $jsonBody['data']['id'];
        $db = $this->getContainer()->get('dbal_connection');

        $thumbnailSize = $db->fetchOne('SELECT thumbnail_size FROM s_media_album_settings WHERE albumID = ?;', [$albumId]);

        static::assertStringContainsString('50x50', $thumbnailSize);
        static::assertStringNotContainsString('50 x 50', $thumbnailSize);
    }

    public function testGetAlbumsDoesNotThrowErrorIfNoDataIsAvailable(): void
    {
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setParam('albumFilter', 'foo');

        $controller = $this->getController();
        $controller->setRequest($request);
        $controller->getAlbumsAction();
        $results = $controller->View()->getAssign();

        static::assertTrue($results['success']);
        static::assertEmpty($results['data']);
        static::assertSame(0, $results['total']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function getRefusedFiles(): iterable
    {
        yield 'upload, unknown type' => ['upload', 'fileId', 'n5x'];
        yield 'upload, blocked type' => ['upload', 'fileId', 'php'];
        yield 'replace' => ['singleReplace', 'file', 'n5x'];
    }

    #[DataProvider('getRefusedFiles')]
    public function testRefusedFileTypesAreExplainedInTheLanguageOfTheUser(string $action, string $field, string $extension): void
    {
        $snippets = $this->getContainer()->get('snippets');
        $locales = $this->getContainer()->get('models')->getRepository(Locale::class);
        $connection = $this->getContainer()->get('dbal_connection');
        $mediaId = (int) $connection->fetchOne('SELECT MIN(id) FROM s_media');
        // Replacing checks the kind of file first
        $connection->executeStatement('UPDATE s_media SET type = ? WHERE id = ?', [Media::TYPE_UNKNOWN, $mediaId]);
        $this->getContainer()->get('models')->clear();
        try {
            foreach (['de_DE' => 'Diese Dateiendung ist nicht erlaubt.', 'en_GB' => 'This file extension is not allowed.'] as $locale => $message) {
                $language = $locales->findOneBy(['locale' => $locale]);
                static::assertInstanceOf(Locale::class, $language);
                $snippets->setLocale($language);
                $path = (string) tempnam(sys_get_temp_dir(), 'n5');
                file_put_contents($path, 'text');
                $request = new Enlight_Controller_Request_RequestTestCase();
                $request->setParams(['mediaId' => $mediaId]);
                $request->files->set($field, new UploadedFile($path, 'test.' . $extension, 'text/plain', null, true));
                $controller = $this->getController();
                $controller->setRequest($request);
                $controller->setResponse(new Enlight_Controller_Response_ResponseTestCase());
                $controller->{$action . 'Action'}();

                $result = $controller->View()->getAssign();
                static::assertFalse($result['success']);
                static::assertSame([$message, MediaFileExtensionNotAllowedException::class], [$result['message'], $result['exception']['_class']]);
            }
        } finally {
            $snippets->setShop($this->getContainer()->get('shop'));
        }
    }

    public function getController(): Shopware_Controllers_Backend_MediaManager
    {
        $view = new Enlight_View_Default(new Enlight_Template_Manager());

        $controller = $this->getContainer()->get('shopware_controllers_backend_mediamanager');
        $controller->setView($view);
        $controller->setContainer($this->getContainer());

        return $controller;
    }
}
