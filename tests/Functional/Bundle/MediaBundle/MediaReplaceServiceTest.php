<?php

declare(strict_types=1);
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
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Bundle\MediaBundle;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\MediaBundle\MediaExtensionMappingServiceInterface;
use Shopware\Bundle\MediaBundle\MediaReplaceService;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Thumbnail\Manager;
use Shopware\Models\Media\Media;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class MediaReplaceServiceTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    /**
     * @var MediaReplaceService
     */
    private $service;

    public function setUp(): void
    {
        $this->service = Shopware()->Container()->get('shopware_media.replace_service');
    }

    public function testInvalidId(): void
    {
        $source = __DIR__ . '/../../Components/Api/fixtures/test-bild.jpg';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Media with id -1 not found');
        $this->service->replace(-1, new UploadedFile($source, 'test-bild.jpg'));
    }

    public function testReplaceImage(): void
    {
        $source = __DIR__ . '/../../Components/Api/fixtures/test-bild.jpg';
        $newImage = __DIR__ . '/../../Components/Api/fixtures/variant-image.png';

        $apiResource = Shopware()->Container()->get('shopware.api.media');
        $mediaService = Shopware()->Container()->get('shopware_media.media_service');

        $media = $apiResource->create([
            'album' => -1,
            'file' => $source,
            'description' => 'Test',
        ]);

        static::assertInstanceOf(Media::class, $media);

        $mediaPath = $mediaService->read($media->getPath());
        static::assertIsString($mediaPath);
        static::assertEquals(md5_file($source), md5($mediaPath));

        $this->service->replace($media->getId(), new UploadedFile($newImage, 'variant-image.png'));

        $media = Shopware()->Models()->find(Media::class, $media->getId());
        static::assertEquals('png', $media->getExtension());
        static::assertEquals('png', pathinfo($media->getPath(), PATHINFO_EXTENSION));
    }

    /**
     * The thumbnails fail after the old file is gone: the medium must still lead to the new one.
     */
    public function testReplaceWithAnImageWithoutThumbnails(): void
    {
        $mediaService = Shopware()->Container()->get('shopware_media.media_service');
        $media = Shopware()->Container()->get('shopware.api.media')->create([
            'album' => -1,
            'file' => __DIR__ . '/../../Components/Api/fixtures/test-bild.jpg',
            'description' => 'Test',
        ]);
        $oldPath = $media->getPath();
        $id = $media->getId();
        $broken = (string) tempnam(sys_get_temp_dir(), 'n5');
        file_put_contents($broken, "\x89PNG\r\n\x1a\nbroken");

        try {
            $this->service->replace($id, new UploadedFile($broken, 'broken.png'));

            $path = (string) Shopware()->Models()->getConnection()->fetchOne('SELECT path FROM s_media WHERE id = ?', [$id]);
            static::assertStringEndsWith('.png', $path);
            static::assertSame(file_get_contents($broken), $mediaService->read($path));
            static::assertFalse($mediaService->has($oldPath));
            $mediaService->delete($path);
        } finally {
            unlink($broken);
        }
    }

    public function testKeepsTheOldFileIfWritingFails(): void
    {
        $container = Shopware()->Container();
        $source = __DIR__ . '/../../Components/Api/fixtures/test-bild.jpg';
        $media = $container->get('shopware.api.media')->create(['album' => -1, 'file' => $source, 'description' => 'Test']);
        $path = (string) $media->getPath();

        $files = [$path => 'old'];
        $storage = static::createStub(MediaServiceInterface::class);
        $storage->method('has')->willReturnCallback(static function (string $name) use (&$files): bool {
            return isset($files[$name]);
        });
        $storage->method('rename')->willReturnCallback(static function (string $from, string $to) use (&$files): bool {
            $files[$to] = $files[$from];
            unset($files[$from]);

            return true;
        });
        $storage->method('write')->willThrowException(new RuntimeException('disk full'));
        $service = new MediaReplaceService($storage, $container->get(Manager::class), $container->get(ModelManager::class), $container->get(MediaExtensionMappingServiceInterface::class));

        try {
            $service->replace($media->getId(), new UploadedFile($source, 'new.jpg'));
            static::fail('The error has to reach the caller.');
        } catch (RuntimeException $exception) {
            static::assertSame('disk full', $exception->getMessage());
        }
        static::assertSame([$path => 'old'], $files);
        $container->get(MediaServiceInterface::class)->delete($path);
    }
}
