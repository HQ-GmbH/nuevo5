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
use Shopware\Components\Emotion\Exception\EmotionImportException;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use ZipArchive;

class EmotionTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testCopyIsInactiveAndHasItsOwnViewports(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT e.id FROM s_emotion e INNER JOIN s_emotion_element_viewports v ON v.emotionID = e.id WHERE e.active = 1 LIMIT 1');
        static::assertGreaterThan(0, $id);
        $viewports = $this->countViewports($id);

        static::assertTrue($this->callBackend('emotion/duplicate', ['emotionId' => $id, 'forDevice' => '0'])['success']);

        $copy = $this->connection->fetchAssociative('SELECT id, active FROM s_emotion ORDER BY id DESC LIMIT 1');
        static::assertIsArray($copy);
        static::assertGreaterThan($id, (int) $copy['id']);
        static::assertEquals(0, $copy['active']);
        static::assertSame($viewports, $this->countViewports($id));
        static::assertSame($viewports, $this->countViewports((int) $copy['id']));
        static::assertEquals(0, $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion_element_viewports v INNER JOIN s_emotion_element e ON e.id = v.elementID WHERE v.emotionID <> e.emotionID'));
    }

    public function testDatesWithoutTimeAndWarningForTheSameCategory(): void
    {
        $category = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_categories WHERE active = 1');
        $this->connection->delete('s_emotion_categories', ['category_id' => $category]);
        $emotion = [
            'name' => 'Erste', 'active' => 1, 'categories' => [$category], 'device' => '0,1', 'mode' => 'fluid', 'rows' => 20, 'cols' => 4, 'cellSpacing' => 10, 'cellHeight' => 185, 'articleHeight' => 2,
            'validFrom' => '24.12.2026', 'validTo' => '26.12.2026', 'position' => 1, 'templateId' => 1, 'seoTitle' => '', 'seoKeywords' => '', 'seoDescription' => '', 'listingVisibility' => 'only_start',
        ];

        $first = $this->callBackend('emotion/save', $emotion);
        static::assertTrue($first['success'], (string) ($first['message'] ?? ''));
        static::assertFalse($first['alreadyExists']);
        static::assertEquals(
            ['valid_from' => '2026-12-24 00:00:00', 'valid_to' => '2026-12-26 23:59:00'],
            $this->connection->fetchAssociative('SELECT valid_from, valid_to FROM s_emotion WHERE id = ?', [$first['data']['id']])
        );

        static::assertFalse($this->callBackend('emotion/save', ['name' => 'Anderes Gerät', 'device' => '2'] + $emotion)['alreadyExists']);
        static::assertTrue($this->callBackend('emotion/save', ['name' => 'Gleiches Gerät', 'device' => '1'] + $emotion)['alreadyExists']);
    }

    public function testFailedExportShowsNoDetails(): void
    {
        $this->callBackend('emotion/export', ['emotionId' => 999999999]);

        static::assertSame(500, $this->Response()->getHttpResponseCode());
        static::assertStringStartsWith('text/plain', (string) $this->Response()->getHeader('content-type'));
        static::assertSame('The shopping world could not be exported. The log contains the reason.', $this->Response()->getBody());
    }

    public function testARefusedImportLeavesNoFiles(): void
    {
        $name = bin2hex(random_bytes(16));
        $file = sys_get_temp_dir() . '/' . $name . '.zip';
        $zip = new ZipArchive();
        static::assertTrue($zip->open($file, ZipArchive::CREATE));
        $zip->addFromString('emotion.json', '{}');
        $zip->addFromString('images/a.txt', 'x');
        $zip->close();
        try {
            $this->callBackend('emotion/import', ['filePath' => $name . '.zip']);
            static::fail('The import must be refused.');
        } catch (EmotionImportException) {
            static::assertSame([], glob(sys_get_temp_dir() . '/*' . $name . '*'));
        }
    }

    private function countViewports(int $emotionId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion_element_viewports WHERE emotionID = ?', [$emotionId]);
    }
}
