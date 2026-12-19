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

namespace Shopware\Tests\Unit\AdminApi;

use finfo;
use Nuevo5\AdminApi\Form\UploadContentType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real type of uploaded article images and downloads (decided 19.12.2026).
 */
class UploadContentTypeTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        if (!class_exists(finfo::class)) {
            static::markTestSkipped('The PHP extension fileinfo is missing.');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    #[DataProvider('cases')]
    public function testContentMustFitTheExtension(string $content, string $extension, bool $image, ?string $expected): void
    {
        static::assertSame($expected, UploadContentType::check($this->file($content), $extension, $image));
    }

    /**
     * @return iterable<string, array{string, string, bool, string|null}>
     */
    public static function cases(): iterable
    {
        $png = (string) base64_decode(self::PNG, true);
        $gif = (string) base64_decode(self::GIF, true);
        $pdf = "%PDF-1.4\n%%EOF\n";

        yield 'png' => [$png, 'png', true, null];
        yield 'png, upper case extension' => [$png, 'PNG', true, null];
        yield 'gif' => [$gif, 'gif', true, null];
        yield 'png named jpg' => [$png, 'jpg', true, UploadContentType::CODE];
        yield 'html named jpg' => ['<html><body><script>alert(1)</script></body></html>', 'jpg', true, UploadContentType::CODE];
        yield 'php named png' => ['<?php echo 1;', 'png', true, UploadContentType::CODE];
        yield 'svg is no image' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'svg', true, UploadContentType::CODE];
        yield 'image type that cannot be checked' => [$png, 'pcx', true, UploadContentType::CODE];
        yield 'pdf download' => [$pdf, 'pdf', false, null];
        yield 'html named pdf' => ['<html><body>keine PDF</body></html>', 'pdf', false, UploadContentType::CODE];
        yield 'image as download' => [$png, 'png', false, null];
        yield 'png named gif as download' => [$png, 'gif', false, UploadContentType::CODE];
        yield 'other download' => ["Zeile 1\nZeile 2\n", 'txt', false, null];
        yield 'php in another download' => ["<?php\necho 1;\n", 'txt', false, UploadContentType::CODE];
    }

    public function testTypeIsDetectedWithFileinfo(): void
    {
        static::assertSame('image/png', UploadContentType::detect($this->file((string) base64_decode(self::PNG, true))));
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5-upload-');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }
}
