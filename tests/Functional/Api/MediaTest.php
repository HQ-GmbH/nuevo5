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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Api;

use Nuevo5\Components\Api\ApiFileSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use Shopware\Components\Api\Resource\Media as MediaResource;
use Shopware\Models\Media\Media;
use Shopware_Controllers_Api_Media;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[CoversClass(Shopware_Controllers_Api_Media::class)]
class MediaTest extends AbstractApiTestCase
{
    private const UPLOAD_FILE_NAME = 'test-bild';
    private const UPLOAD_OVERWRITTEN_FILE_NAME = 'a-different-file-name';

    public function testRequestWithoutAuthenticationShouldReturnError(): void
    {
        $this->client->request('GET', '/api/media');
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(401, $response->getStatusCode());

        $result = $response->getContent();

        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertFalse($result['success']);

        static::assertArrayHasKey('message', $result);
    }

    public function testGetMediaWithInvalidIdShouldReturnMessage(): void
    {
        $id = 99999999;

        $this->authenticatedApiRequest('GET', '/api/media/' . $id);
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(404, $response->getStatusCode());

        $result = $response->getContent();

        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertFalse($result['success']);

        static::assertArrayHasKey('message', $result);
    }

    public function testGetMediaShouldBeSuccessful(): void
    {
        $this->authenticatedApiRequest('GET', '/api/media/');
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('content-type'));
        static::assertNull($response->headers->get('set-cookie'));
        static::assertSame(200, $response->getStatusCode());

        $response = $response->getContent();
        $response = json_decode($response, true);

        static::assertArrayHasKey('success', $response);
        static::assertTrue($response['success']);

        static::assertArrayHasKey('data', $response);

        static::assertArrayHasKey('total', $response);
        static::assertIsInt($response['total']);

        $data = $response['data'];
        static::assertIsArray($data);
    }

    public function testPostMediaWithoutImageShouldFailWithMessage(): void
    {
        $requestData = [
            'album' => -1,
            'description' => 'flipflops',
        ];

        $this->authenticatedApiRequest('POST', '/api/media/', [], $requestData);
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(400, $response->getStatusCode());

        $result = $response->getContent();
        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertFalse($result['success']);

        static::assertArrayHasKey('message', $result);
    }

    /**
     * The resource itself, e.g. in plugins and commands, still loads every file it is given.
     */
    public function testFilesComeFromConfiguredSourcesOnly(): void
    {
        $image = sys_get_temp_dir() . '/n5source-' . bin2hex(random_bytes(6)) . '.jpg';
        copy(__DIR__ . '/fixtures/test-bild.jpg', $image);
        $count = static fn (): int => (int) Shopware()->Db()->fetchOne('SELECT COUNT(*) FROM s_media');
        $before = $count();
        try {
            foreach ([$image, 'file://' . $image, 'http://127.0.0.1/a.jpg', 'http://127.0.0.1/data:image/a.jpg', 'ftp://127.0.0.1/a.jpg'] as $file) {
                $this->authenticatedApiRequest('POST', '/api/media/', [], ['album' => -1, 'file' => $file, 'description' => 'n5']);
                $response = $this->client->getResponse();
                static::assertSame(400, $response->getStatusCode(), $file);
                static::assertStringContainsString('nuevo5_api_files', (string) $response->getContent(), $file);
            }
            static::assertSame($before, $count());

            $source = Shopware()->Container()->get(ApiFileSource::class);
            static::assertFalse($source->isRestricted());
            $resource = Shopware()->Container()->get('shopware.api.media');
            static::assertFileEquals($image, $resource->load('file://' . $image, 'n5.jpg'));
        } finally {
            unlink($image);
        }
    }

    public function testPostMediaShouldBeSuccessful(): int
    {
        $requestData = [
            'album' => -1,
            'file' => 'file://' . __DIR__ . '/fixtures/test-bild.jpg',
            'description' => 'flipflops',
        ];

        $this->authenticatedApiRequest('POST', '/api/media/', [], $requestData);
        $response = $this->client->getResponse();

        static::assertSame(201, $response->getStatusCode());
        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull(
            $response->headers->get('Set-Cookie'),
            'There should be no set-cookie header set.'
        );

        $result = $response->getContent();
        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertTrue($result['success']);

        $location = $response->headers->get('location');
        static::assertIsString($location);
        $location = explode('/', $location);
        $identifier = (int) array_pop($location);

        static::assertGreaterThan(0, $identifier);

        // Check userId
        $media = Shopware()->Models()->find(Media::class, $identifier);
        static::assertGreaterThan(0, $media->getUserId());

        return $identifier;
    }

    #[Depends('testPostMediaShouldBeSuccessful')]
    public function testGetMediaWithIdShouldBeSuccessful(int $id): void
    {
        $this->authenticatedApiRequest('GET', '/api/media/' . $id);
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(200, $response->getStatusCode());

        $response = $response->getContent();
        $response = json_decode($response, true);

        static::assertArrayHasKey('success', $response);
        static::assertTrue($response['success']);

        static::assertArrayHasKey('data', $response);

        $data = $response['data'];
        static::assertIsArray($data);
        static::assertArrayHasKey('attribute', $data);
    }

    #[Depends('testPostMediaShouldBeSuccessful')]
    public function testDeleteMediaWithIdShouldBeSuccessful(int $id): void
    {
        $this->authenticatedApiRequest('DELETE', '/api/media/' . $id);
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(200, $response->getStatusCode());

        $result = $response->getContent();
        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertTrue($result['success']);
    }

    public function testPostMediaWithFileUploadShouldBeSuccessful(): int
    {
        $fileSource = __DIR__ . '/fixtures/' . self::UPLOAD_FILE_NAME . '.jpg';
        $requestData = [
            'album' => -1,
            'description' => 'flipflops',
        ];

        $upload = new UploadedFile($fileSource, self::UPLOAD_FILE_NAME . '.jpg');

        $files = [
            'file' => $upload,
        ];

        $this->authenticatedApiRequest('POST', '/api/media/', $requestData, null, $files);
        $response = $this->client->getResponse();

        static::assertSame(201, $response->getStatusCode());
        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull(
            $response->headers->get('Set-Cookie'),
            'There should be no set-cookie header set.'
        );

        $result = $response->getContent();
        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertTrue($result['success']);

        $location = $response->headers->get('location');
        static::assertIsString($location);
        $location = explode('/', $location);
        $identifier = (int) array_pop($location);

        static::assertGreaterThan(0, $identifier);

        return $identifier;
    }

    #[Depends('testPostMediaWithFileUploadShouldBeSuccessful')]
    public function testGetMediaWithUploadedFileByIdShouldBeSuccessful(int $id): void
    {
        $this->authenticatedApiRequest('GET', '/api/media/' . $id);
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(200, $response->getStatusCode());

        $response = $response->getContent();
        $response = json_decode($response, true);

        static::assertArrayHasKey('success', $response);
        static::assertTrue($response['success']);

        static::assertArrayHasKey('data', $response);

        $data = $response['data'];
        static::assertIsArray($data);
        static::assertArrayHasKey('name', $data);
        static::assertSame(0, strpos($data['name'], self::UPLOAD_FILE_NAME));
    }

    public function testPostMediaWithFileUploadAndOverwrittenNameShouldBeSuccessful(): int
    {
        $fileSource = __DIR__ . '/fixtures/' . self::UPLOAD_FILE_NAME . '.jpg';
        $requestData = [
            'album' => -1,
            'description' => 'flipflops',
            'name' => self::UPLOAD_OVERWRITTEN_FILE_NAME,
        ];

        $upload = new UploadedFile($fileSource, self::UPLOAD_FILE_NAME . '.jpg');

        $files = [
            'file' => $upload,
        ];

        $this->authenticatedApiRequest('POST', '/api/media/', $requestData, null, $files);
        $response = $this->client->getResponse();

        static::assertSame(201, $response->getStatusCode());
        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull(
            $response->headers->get('Set-Cookie'),
            'There should be no set-cookie header set.'
        );

        $result = $response->getContent();
        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertTrue($result['success']);

        $location = $response->headers->get('location');
        static::assertIsString($location);
        $location = explode('/', $location);
        $identifier = (int) array_pop($location);

        static::assertGreaterThan(0, $identifier);

        return $identifier;
    }

    #[Depends('testPostMediaWithFileUploadAndOverwrittenNameShouldBeSuccessful')]
    public function testGetMediaWithUploadedFileAndOverwrittenNameByIdShouldBeSuccessful(int $identifier): void
    {
        $this->authenticatedApiRequest('GET', '/api/media/' . $identifier);
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(200, $response->getStatusCode());

        $response = $response->getContent();
        $response = json_decode($response, true);

        static::assertArrayHasKey('success', $response);
        static::assertTrue($response['success']);

        static::assertArrayHasKey('data', $response);

        $data = $response['data'];
        static::assertIsArray($data);
        static::assertArrayHasKey('name', $data);
        static::assertSame(0, strpos($data['name'], self::UPLOAD_OVERWRITTEN_FILE_NAME));
    }

    public function testDeleteMediaWithInvalidIdShouldFailWithMessage(): void
    {
        $id = 9999999;

        $this->authenticatedApiRequest('DELETE', '/api/media/' . $id);
        $response = $this->client->getResponse();

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertNull($response->headers->get('Set-Cookie'));
        static::assertSame(404, $response->getStatusCode());

        $result = $response->getContent();
        $result = json_decode($result, true);

        static::assertArrayHasKey('success', $result);
        static::assertFalse($result['success']);

        static::assertArrayHasKey('message', $result);
    }

    #[DataProvider('incompleteUploads')]
    public function testIncompleteUploadIsRefused(?int $error, bool $several, string $message): void
    {
        $file = new UploadedFile(__DIR__ . '/fixtures/' . self::UPLOAD_FILE_NAME . '.jpg', self::UPLOAD_FILE_NAME . '.jpg', null, $error, true);

        $this->authenticatedApiRequest('POST', '/api/media/', ['album' => -1, 'description' => 'n5'], null, ['file' => $several ? [$file, $file] : $file]);
        $response = $this->client->getResponse();

        static::assertSame(400, $response->getStatusCode());
        $result = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        static::assertFalse($result['success']);
        static::assertSame($message, $result['message']);
    }

    /**
     * @return iterable<string, array{int|null, bool, string}>
     */
    public static function incompleteUploads(): iterable
    {
        yield 'too large' => [UPLOAD_ERR_INI_SIZE, false, 'The file is larger than the upload limit of the server.'];
        yield 'interrupted' => [UPLOAD_ERR_PARTIAL, false, 'The file was not transferred completely. Please try again.'];
        yield 'several files' => [null, true, 'No file was received. Please send exactly one file.'];
    }

    public function testMediaUploadTraversal(): void
    {
        $file = '../../image.jpg';
        $media = new MediaResource();

        static::assertSame('image.jpg', $media->getUniqueFileName('/tmp', $file));
        static::assertSame('a-b.jpg', $media->getUniqueFileName('/tmp', "a\u{85}\u{202E}b.jpg"));
    }
}
