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

namespace Shopware\Tests\Functional\Components\Emotion;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Emotion\Exception\EmotionImportException;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

/**
 * Files of an exported shopping world in the classic module.
 */
class EmotionImporterTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const JSON = '{"presetData":"{\"elements\":[],\"syncData\":{\"assets\":{\"a\":\"images\/a.txt\"}}}","requiredPlugins":[],"emotionTranslations":""}';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5emotion' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testImportsAgainOverItsRemains(): void
    {
        $importer = $this->getContainer()->get('shopware.emotion.emotion_importer');
        foreach (['one', 'two'] as $content) {
            $file = $this->zip(['emotion.json' => self::JSON, 'images/a.txt' => $content]);
            $importer->import($file);
            static::assertFileDoesNotExist($file);
            static::assertStringEqualsFile($this->directory . '/world/images/a.txt', $content);
            // The files remain, the preset does not
            $this->getContainer()->get(Connection::class)->delete('s_emotion_presets', ['name' => 'world']);
        }
        $importer->cleanupImport($file);
        static::assertDirectoryDoesNotExist($this->directory . '/world');
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('refusedFiles')]
    public function testRefusesOtherArchives(array $files): void
    {
        $file = $this->zip($files);
        try {
            $this->getContainer()->get('shopware.emotion.emotion_importer')->import($file);
            static::fail('The archive was accepted');
        } catch (EmotionImportException) {
            static::assertFileExists($file);
            static::assertFileDoesNotExist($this->directory . '/a.txt');
        }
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function refusedFiles(): iterable
    {
        yield 'path' => [['emotion.json' => self::JSON, '../a.txt' => 'x']];
        yield 'too many files' => [['emotion.json' => self::JSON] + array_fill_keys(array_map(static fn (int $i): string => 'images/' . $i, range(1, 1001)), 'x')];
        yield 'no world' => [['images/a.txt' => 'x']];
    }

    /**
     * @param array<string, string> $files
     */
    private function zip(array $files): string
    {
        $path = $this->directory . '/world.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }
}
