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
use Nuevo5\AdminApi\ImageCheck\MissingImages;
use Nuevo5\AdminApi\Maintenance\ImageFilesTask;
use Nuevo5\AdminApi\Maintenance\MaintenanceJob;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Variants without a picture and pictures without a file (docs/backend/missing-images.md).
 */
class MissingImageApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const LIST = '/v1/missing-images';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('missing-images');
    }

    public function testVariantsWithoutAPictureOfTheirOwn(): void
    {
        [$articleId, $variants] = $this->article();
        $this->signInWithPrivileges(['article' => ['read']]);
        $rows = fn (string $filter = ''): array => array_column($this->requestJson(200, 'GET', self::LIST . '/variants?q=' . urlencode('n5 bildtest') . $filter)['data'], null, 'id');
        $all = $rows();
        static::assertSame($variants, array_keys($all));
        static::assertSame([$articleId, false, false], [$all[$variants[0]]['articleId'], $all[$variants[0]]['articleImage'], $all[$variants[0]]['othersHaveImage']]);

        // Page by page, without a search
        $next = $this->requestJson(200, 'GET', self::LIST . '/variants?limit=1&sort=-id');
        static::assertSame([$variants[1]], array_column($next['data'], 'id'));
        static::assertSame([$variants[0]], array_column($this->requestJson(200, 'GET', self::LIST . '/variants?limit=1&sort=-id&after=' . $next['meta']['next'])['data'], 'id'));

        // A picture for all: still no own one, but the shop shows something
        $mediaId = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_media');
        $image = $this->image(['articleID' => $articleId, 'media_id' => $mediaId, 'main' => 1]);
        static::assertTrue($rows()[$variants[0]]['articleImage']);

        // For the first variant only
        $this->image(['parent_id' => $image, 'article_detail_id' => $variants[0], 'main' => 1]);
        $left = $rows('&filter[othersHaveImage]=1');
        static::assertSame([$variants[1]], array_keys($left));
        static::assertFalse($left[$variants[1]]['articleImage']);

        // The medium was deleted
        $this->connection->update('s_articles_img', ['media_id' => null], ['id' => $image]);
        static::assertSame($variants, array_keys($rows()));
    }

    public function testRunFindsLostFiles(): void
    {
        [$articleId] = $this->article();
        $this->connection->executeStatement('DELETE FROM ' . MaintenanceRuns::TABLE . ' WHERE kind = ?', [MaintenanceKind::IMAGES]);
        $this->connection->insert('s_media', ['albumID' => -1, 'name' => 'n5', 'description' => '', 'path' => 'media/image/n5-gibt-es-nicht.jpg', 'type' => 'IMAGE', 'extension' => 'jpg', 'file_size' => 1, 'userID' => 0, 'created' => '2026-01-01']);
        $mediaId = (int) $this->connection->lastInsertId();
        $image = $this->image(['articleID' => $articleId, 'media_id' => $mediaId, 'main' => 1]);
        $deleted = $this->image(['articleID' => $articleId, 'media_id' => null, 'main' => 2]);

        $this->signIn();
        $reasons = fn (): array => array_column($this->requestJson(200, 'GET', self::LIST . '/originals?q=' . urlencode('n5 bildtest'))['data'], 'reason', 'id');
        static::assertSame([$deleted => 'no_record'], $reasons());
        static::assertNull($this->requestJson(200, 'GET', self::LIST . '/overview')['lastUpdate']);

        $runId = $this->requestJson(202, 'POST', '/v1/maintenance-runs', ['kind' => MaintenanceKind::IMAGES])['id'];
        $runs = $this->getContainer()->get(MaintenanceRuns::class);
        for ($step = 0; $step < 1000 && $runs->runStatus($runId) === MaintenanceRuns::OPEN; ++$step) {
            $runs->workStep($runId, MaintenanceRuns::OPEN);
        }
        static::assertSame('done', $this->requestJson(200, 'GET', '/v1/maintenance-runs/' . $runId)['status']);
        static::assertSame([$image => 'no_file', $deleted => 'no_record'], $reasons());
        $overview = $this->requestJson(200, 'GET', self::LIST . '/overview');
        static::assertNotNull($overview['lastUpdate']);
        static::assertSame($runId, $overview['run']['id']);
        static::assertGreaterThan(0, (new MissingImages($this->connection))->countLostFiles());
    }

    public function testAFileThatIsBackLeavesTheList(): void
    {
        $service = static::createStub(MediaServiceInterface::class);
        $service->method('has')->willReturn(true);
        $task = new ImageFilesTask($this->connection, static fn (): MediaServiceInterface => $service);
        $mediaId = (int) $this->connection->fetchOne('SELECT MIN(m.id) FROM s_media m JOIN s_articles_img i ON i.media_id = m.id');
        static::assertGreaterThan(0, $mediaId);
        $this->connection->executeStatement('REPLACE INTO ' . MissingImages::TABLE . ' (media_id, checked_at) VALUES (?, ?)', [$mediaId, '2026-01-01 00:00:00']);
        $job = new MaintenanceJob(MaintenanceKind::IMAGES, startedAt: '2026-01-02 00:00:00');
        $task->work($job, $task->stages($job)[0], 0);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM ' . MissingImages::TABLE . ' WHERE media_id = ?', [$mediaId]));
    }

    /**
     * Article with a configurator and two active variants.
     *
     * @return array{0: int, 1: list<int>}
     */
    private function article(): array
    {
        $this->connection->insert('s_article_configurator_sets', ['name' => 'n5 test', 'public' => 0, 'type' => 0]);
        $set = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles', ['name' => 'n5 bildtest', 'taxID' => 1, 'supplierID' => 1, 'active' => 1, 'configurator_set_id' => $set, 'datum' => '2026-01-01', 'pseudosales' => 0, 'topseller' => 0, 'changetime' => '2026-01-01 00:00:00', 'pricegroupActive' => 0, 'laststock' => 0, 'crossbundlelook' => 0, 'notification' => 0, 'template' => '', 'mode' => 0, 'shippingtime' => null]);
        $articleId = (int) $this->connection->lastInsertId();
        $variants = [];
        foreach ([1, 2] as $kind) {
            $this->connection->insert('s_articles_details', ['articleID' => $articleId, 'ordernumber' => 'n5-' . bin2hex(random_bytes(6)), 'kind' => $kind, 'active' => 1, 'additionaltext' => 'V' . $kind]);
            $variants[] = (int) $this->connection->lastInsertId();
        }
        $this->connection->update('s_articles', ['main_detail_id' => $variants[0]], ['id' => $articleId]);

        return [$articleId, $variants];
    }

    /**
     * @param array<string, int|null> $values
     */
    private function image(array $values): int
    {
        $this->connection->insert('s_articles_img', ['main' => 1, 'img' => '', 'description' => '', 'position' => 1, 'width' => 0, 'height' => 0, 'relations' => '', 'extension' => 'jpg']);
        $id = (int) $this->connection->lastInsertId();
        foreach ($values as $column => $value) {
            $this->connection->executeStatement(sprintf('UPDATE s_articles_img SET `%s` = ? WHERE id = ?', $column), [$value, $id]);
        }

        return $id;
    }
}
