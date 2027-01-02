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

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Uploads of the classic backend take one file that arrived completely.
 */
class UploadTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const MISSING = ['No file was received. Please send exactly one file.', 'Es ist keine Datei angekommen. Bitte lade genau eine Datei hoch.'];

    private const TOO_LARGE = ['The file is larger than the upload limit of the server.', 'Die Datei ist größer, als der Server für Uploads erlaubt.'];

    private const INCOMPLETE = ['The file was not transferred completely. Please try again.', 'Die Datei wurde nicht vollständig übertragen. Bitte versuche es noch einmal.'];

    #[DataProvider('uploads')]
    public function testIncompleteUploadsAreRefused(string $path, string $field): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $media = $connection->fetchAllAssociative('SELECT id, path FROM s_media ORDER BY id');
        $file = static fn (?int $error): UploadedFile => new UploadedFile(__FILE__, 'n5.png', 'image/png', $error, true);

        $this->assertRefused(self::MISSING, $path, []);
        $this->assertRefused(self::MISSING, $path, [$field => [$file(null), $file(null)]]);
        $this->assertRefused(self::TOO_LARGE, $path, [$field => $file(\UPLOAD_ERR_INI_SIZE)]);
        $this->assertRefused(self::INCOMPLETE, $path, [$field => $file(\UPLOAD_ERR_PARTIAL)]);
        static::assertSame($media, $connection->fetchAllAssociative('SELECT id, path FROM s_media ORDER BY id'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function uploads(): iterable
    {
        yield 'media' => ['mediaManager/upload', 'fileId'];
        yield 'replace a medium' => ['mediaManager/singleReplace', 'file'];
        yield 'ESD' => ['article/uploadEsdFile', 'fileId'];
        yield 'shopping world' => ['emotion/upload', 'emotionfile'];
        yield 'snippets' => ['snippet/importSnippet', 'file'];
    }

    public function testCompleteArchiveOfAShoppingWorldIsTaken(): void
    {
        $upload = (string) tempnam(sys_get_temp_dir(), 'n5');
        file_put_contents($upload, 'n5');

        $result = $this->upload('emotion/upload', ['emotionfile' => new UploadedFile($upload, 'n5.zip', 'application/zip', null, true)]);

        static::assertTrue($result['success']);
        $stored = sys_get_temp_dir() . '/' . $result['filePath'];
        static::assertStringEqualsFile($stored, 'n5');
        unlink($stored);
        static::assertFileDoesNotExist($upload);
    }

    public function testEsdFilesNeedAValidName(): void
    {
        $this->assertRefused(
            ['The name of the file contains characters that are not allowed.', 'Der Name der Datei enthält Zeichen, die nicht erlaubt sind.'],
            'article/uploadEsdFile',
            ['fileId' => new UploadedFile(__FILE__, "a\u{202E}b.zip", 'application/zip', null, true)]
        );
    }

    public function testEsdFilesWithAnInvalidNameAreNotFound(): void
    {
        foreach (["a\u{85}b.zip", "a\u{202E}b.zip", "a\x01b.zip"] as $name) {
            $this->reset();
            Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
            Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
            $this->dispatch('/backend/article/getEsdDownload?filename=' . rawurlencode($name));
            static::assertSame(['File not found', false], [$this->View()->getAssign('message'), $this->View()->getAssign('success')], rawurlencode($name));
        }
    }

    /**
     * @param list<string>         $messages English and German
     * @param array<string, mixed> $files
     */
    private function assertRefused(array $messages, string $path, array $files): void
    {
        $result = $this->upload($path, $files);

        static::assertFalse($result['success']);
        static::assertContains($result['message'], $messages);
    }

    /**
     * @param array<string, mixed> $files
     *
     * @return array<string, mixed>
     */
    private function upload(string $path, array $files): array
    {
        $this->reset();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['mediaId' => 1]);
        $this->Request()->files->replace($files);
        // The import of snippets writes its answer itself
        ob_start();
        try {
            $this->dispatch('/backend/' . $path);
        } finally {
            $output = (string) ob_get_clean();
        }

        $assigned = $this->View()->getAssign();
        if (\array_key_exists('success', $assigned)) {
            return $assigned;
        }
        $body = $output === '' ? $this->Response()->getBody() : $output;
        static::assertIsString($body);

        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }
}
