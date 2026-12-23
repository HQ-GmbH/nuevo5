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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Emotion\EmotionImportRuns;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;

/**
 * Pictures for tests of presets and files of shopping worlds. What a test leaves outside of the database is removed.
 */
trait EmotionMediaTrait
{
    private int $lastMediaId = 0;

    #[Before(-1)]
    public function rememberMedia(): void
    {
        $this->lastMediaId = (int) $this->getContainer()->get(Connection::class)->fetchOne('SELECT MAX(id) FROM s_media');
    }

    /**
     * Before the transaction is rolled back
     */
    #[After(2)]
    public function removeFiles(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $service = $this->getContainer()->get(MediaServiceInterface::class);
        foreach ($connection->fetchFirstColumn('SELECT path FROM s_media WHERE id > ?', [$this->lastMediaId]) as $path) {
            $directory = \dirname((string) $path) . '/thumbnail/' . pathinfo((string) $path, \PATHINFO_FILENAME);
            foreach ([$path, ...array_map(static fn (string $suffix): string => $directory . $suffix, ['_140x140.png', '_140x140@2x.png'])] as $file) {
                if ($service->has($file)) {
                    $service->delete($file);
                }
            }
        }
        $connection->executeStatement('UPDATE ' . EmotionImportRuns::TABLE . " SET created_at = '2020-01-01 00:00:00', finished_at = IF(status = ?, NULL, '2020-01-01 00:00:00')", [EmotionImportRuns::CHECKED]);
        $connection->executeStatement('UPDATE ' . EmotionImportRuns::TABLE . ' SET status = ? WHERE status = ?', [EmotionImportRuns::FAILED, EmotionImportRuns::RUNNING]);
        $this->getContainer()->get(EmotionImportRuns::class)->cleanup();
    }

    /**
     * @return string path of a new picture
     */
    private function picture(string $name): string
    {
        $path = 'media/image/' . $name . '-' . bin2hex(random_bytes(4)) . '.png';
        $this->getContainer()->get(MediaServiceInterface::class)->write($path, $this->png());
        $this->connection->insert('s_media', [
            'albumID' => -3, 'name' => pathinfo($path, \PATHINFO_FILENAME), 'description' => '', 'path' => $path, 'type' => 'IMAGE', 'extension' => 'png',
            'file_size' => \strlen($this->png()), 'width' => 1, 'height' => 1, 'userID' => 1, 'created' => '2026-12-01',
        ]);

        return $path;
    }

    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    }
}
