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
 * since 2026-12-31; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\Api;

use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionNotAllowedException;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Resource\Media;
use Symfony\Component\Filesystem\Filesystem;

class MediaTest extends TestCase
{
    /**
     * @var Media
     */
    protected $resource;

    public function createResource(): Media
    {
        return new Media();
    }

    public function testUploadName(): void
    {
        $data = $this->getSimpleTestData();
        $source = __DIR__ . '/fixtures/test-bild.jpg';
        $dest = __DIR__ . '/fixtures/test-bild-used.jpg';

        // copy image to execute test case multiple times.
        @unlink($dest);
        copy($source, $dest);

        $data['file'] = $dest;
        $path = Shopware()->DocPath('media_image') . 'test-bild-used.jpg';
        $mediaService = Shopware()->Container()->get(MediaServiceInterface::class);
        if ($mediaService->has($path)) {
            $mediaService->delete($path);
        }

        $this->resource->create($data);
        static::assertTrue($mediaService->has($path));

        // check if the thumbnails are generated
        $path = Shopware()->DocPath('media_image_thumbnail') . 'test-bild-used_140x140.jpg';
        static::assertTrue($mediaService->has($path));

        unlink($dest);
    }

    public function testUploadNameWithOver50Characters(): void
    {
        $data = $this->getSimpleTestData();
        $source = __DIR__ . '/fixtures/test-bild.jpg';
        $dest = __DIR__ . '/fixtures/test-bild-with-more-than-50-characaters-more-more-more-more-used.jpg';

        // copy image to execute test case multiple times.
        @unlink($dest);
        copy($source, $dest);

        $data['file'] = $dest;
        $media = $this->resource->create($data);

        $pathPicture = Shopware()->DocPath('media_image') . $media->getFileName();
        $mediaService = Shopware()->Container()->get(MediaServiceInterface::class);
        static::assertTrue($mediaService->has($pathPicture));

        // check if the thumbnails are generated
        $path = Shopware()->DocPath('media_image_thumbnail') . $media->getName() . '_140x140.jpg';
        static::assertTrue($mediaService->has($path));

        $mediaService->delete(Shopware()->DocPath('media_image') . $media->getFileName());
        $mediaService->delete($path);

        unlink($dest);
    }

    public function testSubmittedNameIsUsed(): void
    {
        $data = $this->getExtendedTestData();
        $image = file_get_contents(__DIR__ . '/fixtures/shopware_logo.png');
        static::assertIsString($image);
        $base64Data = base64_encode($image);
        $data['file'] = 'data:image/png;base64,' . $base64Data;
        $ids = [];

        // Assert that the given name is used
        $media = $this->resource->create($data);
        $ids[] = $media->getId();
        static::assertEquals($data['name'], $media->getName());

        // On the second pass the given name should still be used (extended with a random string)
        $media = $this->resource->create($data);
        $ids[] = $media->getId();
        static::assertStringContainsString($data['name'], $media->getName());

        // Delete the created media
        foreach ($ids as $id) {
            $this->resource->delete($id);
        }
    }

    public function testReplaceMedia(): void
    {
        $data = $this->getSimpleTestData();
        $image = file_get_contents(__DIR__ . '/fixtures/shopware_logo.png');
        static::assertIsString($image);
        $base64Data = base64_encode($image);
        $updateData = [
            'file' => 'data:image/png;base64,' . $base64Data,
        ];

        $source = __DIR__ . '/fixtures/test-bild.jpg';
        $dest = __DIR__ . '/fixtures/test-bild-used.jpg';

        // copy image to execute test case multiple times.
        @unlink($dest);
        copy($source, $dest);

        $data['file'] = $dest;
        $deletePath = Shopware()->DocPath('media_image') . 'test-bild-used.jpg';
        $readPath = Shopware()->DocPath('media_image') . 'test-bild-used.png';
        $mediaService = Shopware()->Container()->get(MediaServiceInterface::class);

        if ($mediaService->has($deletePath)) {
            $mediaService->delete($deletePath);
        }

        $media = $this->resource->create($data);

        // check if the thumbnails are generated
        $this->resource->update($media->getId(), $updateData);

        $mediaPath = $mediaService->read($readPath);
        static::assertIsString($mediaPath);
        $content = base64_encode($mediaPath);

        $mediaService->delete($readPath);

        static::assertEquals($content, $base64Data, 'Replaced file was not persisted correctly.');
    }

    public function testUploadMediaWithNonWhitelistedExtension(): void
    {
        $this->expectException(MediaFileExtensionNotAllowedException::class);
        $this->expectExceptionMessage('The media file extension "foo" is not allowed.');
        $source = __DIR__ . '/fixtures/test-bild.jpg';
        $dest = __DIR__ . '/fixtures/test-bild-used.foo';

        // copy image to execute test case multiple times.
        @unlink($dest);
        copy($source, $dest);

        $data = $this->getSimpleTestData();
        $data['file'] = $dest;

        $path = Shopware()->DocPath('media_unknown') . 'test-bild-used.foo';
        $mediaService = Shopware()->Container()->get(MediaServiceInterface::class);
        if ($mediaService->has($path)) {
            $mediaService->delete($path);
        }

        $this->resource->create($data);

        unlink($dest);
    }

    #[DataProvider('dataImages')]
    public function testDataAddressOfAnImage(string $mediaType, string $extension): void
    {
        $path = $this->resource->load('data:' . $mediaType . ';base64,' . base64_encode('n5'), 'n5-image');
        try {
            static::assertSame('n5-image.' . $extension, basename($path));
            static::assertStringEqualsFile($path, 'n5');
        } finally {
            unlink($path);
            rmdir(\dirname($path));
        }
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function dataImages(): iterable
    {
        yield ['image/png', 'png'];
        yield ['image/PNG', 'png'];
        yield ['image/jpeg', 'jpeg'];
        yield ['image/gif', 'gif'];
        yield ['image/webp', 'webp'];
        yield ['image/svg+xml', 'svg'];
        yield ['image/tiff', 'tiff'];
        yield ['image/tif', 'tif'];
        yield ['image/ico', 'ico'];
        yield ['image/x-icon', 'ico'];
        yield ['image/vnd.microsoft.icon', 'ico'];
        yield ['image/avif', 'avif'];
        yield ['image/psd', 'psd'];
    }

    #[DataProvider('otherMediaTypes')]
    public function testDataAddressWithAnotherMediaTypeIsRefused(string $mediaType): void
    {
        $this->expectException(CustomValidationException::class);
        $this->expectExceptionMessage('No valid media type');
        $this->resource->load('data:' . $mediaType . ';base64,' . base64_encode('n5'), 'n5-image');
    }

    /**
     * Only the media types of the list are accepted.
     */
    public function testMediaTypeHasToBeASupportedImageType(): void
    {
        $directory = sys_get_temp_dir() . '/n5-media-' . bin2hex(random_bytes(8));
        // An existing directory stays as it is
        mkdir($directory . '/n5-image.png', 0700, true);
        try {
            (new ReflectionMethod(Media::class, 'uploadBase64File'))
                ->invoke($this->resource, 'data:image/png/n5;base64,' . base64_encode('n5'), $directory, 'n5-image');
            static::fail('The media type was not refused');
        } catch (CustomValidationException $exception) {
            static::assertStringContainsString('No valid media type', $exception->getMessage());
            static::assertSame(['.', '..', 'n5-image.png'], scandir($directory));
            static::assertSame(['.', '..'], scandir($directory . '/n5-image.png'));
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    public function testNothingStaysBehindForAMissingFile(): void
    {
        $name = 'n5-missing-' . bin2hex(random_bytes(8));
        try {
            @$this->resource->load(Shopware()->DocPath() . 'media/image/' . $name . '.png', $name);
            static::fail('The missing file was loaded');
        } catch (Exception $exception) {
            static::assertStringContainsString('for reading', $exception->getMessage());
        }
        static::assertSame([], glob(sys_get_temp_dir() . '/*/' . $name . '*'));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function otherMediaTypes(): iterable
    {
        yield ['image/n5'];
        yield ['image/n5.txt'];
        yield ['image/png/n5'];
    }

    /**
     * @return array{album: -1, description: 'Test description'}
     */
    protected function getSimpleTestData(): array
    {
        return [
            'album' => -1,
            'description' => 'Test description',
        ];
    }

    /**
     * @return array{album: -1, description: 'Test description', name: 'some-name-lorem-ipsum'}
     */
    protected function getExtendedTestData(): array
    {
        $temp = $this->getSimpleTestData();
        $temp['name'] = 'some-name-lorem-ipsum';

        return $temp;
    }
}
