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

namespace Shopware\Tests\Unit\Components\Http;

use Enlight_Components_Snippet_Manager;
use Enlight_Components_Snippet_Namespace;
use Enlight_Config_Adapter_File;
use Nuevo5\Components\Http\FileUpload;
use Nuevo5\Components\Http\FileUploadException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\FileBag;

class FileUploadTest extends TestCase
{
    public function testCompleteFile(): void
    {
        $file = new UploadedFile(__FILE__, 'n5.php', null, null, true);

        static::assertSame($file, FileUpload::single(new FileBag(['file' => $file]), 'file'));
    }

    /**
     * @param array<string, mixed> $files
     */
    #[DataProvider('problems')]
    public function testProblemsAreExplained(array $files, string $problem, string $german): void
    {
        $exception = null;
        try {
            FileUpload::single(new FileBag($files), 'file');
        } catch (FileUploadException $exception) {
        }

        static::assertNotNull($exception);
        static::assertSame($problem, $exception->problem);
        static::assertSame($exception->getMessage(), $exception->translated($this->snippets('en_GB')));
        static::assertSame($german, $exception->translated($this->snippets('de_DE')));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function problems(): iterable
    {
        $missing = 'Es ist keine Datei angekommen. Bitte lade genau eine Datei hoch.';
        $tooLarge = 'Die Datei ist größer, als der Server für Uploads erlaubt.';
        $failed = 'Die Datei konnte nicht hochgeladen werden.';
        $file = static fn (?int $error, bool $test = true): UploadedFile => new UploadedFile(__FILE__, 'n5.php', null, $error, $test);

        yield 'no field' => [[], FileUploadException::MISSING, $missing];
        yield 'several files' => [['file' => [$file(null), $file(null)]], FileUploadException::MISSING, $missing];
        yield 'nothing chosen' => [['file' => $file(\UPLOAD_ERR_NO_FILE)], FileUploadException::MISSING, $missing];
        yield 'limit of the server' => [['file' => $file(\UPLOAD_ERR_INI_SIZE)], FileUploadException::TOO_LARGE, $tooLarge];
        yield 'limit of the form' => [['file' => $file(\UPLOAD_ERR_FORM_SIZE)], FileUploadException::TOO_LARGE, $tooLarge];
        yield 'interrupted' => [['file' => $file(\UPLOAD_ERR_PARTIAL)], FileUploadException::INCOMPLETE, 'Die Datei wurde nicht vollständig übertragen. Bitte versuche es noch einmal.'];
        yield 'not stored' => [['file' => $file(\UPLOAD_ERR_CANT_WRITE)], FileUploadException::FAILED, $failed];
        yield 'no upload' => [['file' => $file(null, false)], FileUploadException::FAILED, $failed];
    }

    private function snippets(string $locale): Enlight_Components_Snippet_Manager
    {
        $snippets = static::createStub(Enlight_Components_Snippet_Manager::class);
        $snippets->method('getNamespace')->willReturnCallback(static fn (string $name): Enlight_Components_Snippet_Namespace => new Enlight_Components_Snippet_Namespace([
            'adapter' => new Enlight_Config_Adapter_File(['configDir' => __DIR__ . '/../../../../snippets/']),
            'name' => $name,
            'section' => [$locale],
        ]));

        return $snippets;
    }
}
