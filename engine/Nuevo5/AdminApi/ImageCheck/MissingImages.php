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

namespace Nuevo5\AdminApi\ImageCheck;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;

/**
 * Pictures of articles that are missing (docs/backend/missing-images.md): variants without a picture of their own, and
 * pictures whose original file is gone. The files are looked for by a maintenance run ("image-files").
 *
 * STRAIGHT_JOIN: the conditions start at the index for the variant or the article. Left to itself, the database can
 * begin with all media for every single variant if its statistics are old, which takes minutes in a large shop.
 */
class MissingImages
{
    /**
     * Written by {@see \Nuevo5\AdminApi\Maintenance\ImageFilesTask}
     */
    public const TABLE = 's_nuevo5_missing_media';

    /**
     * Variant "d" has a picture: a row of its own below a picture of the article, as the shop reads it
     */
    public const VARIANT_HAS_IMAGE = '(EXISTS (SELECT STRAIGHT_JOIN 1 FROM s_articles_img vc
        JOIN s_articles_img vp ON vp.id = vc.parent_id
        JOIN s_media vm ON vm.id = vp.media_id
        WHERE vc.article_detail_id = d.id))';

    /**
     * Article "a" has a picture for all variants: the shop shows it instead
     */
    public const ARTICLE_HAS_IMAGE = '(EXISTS (SELECT STRAIGHT_JOIN 1 FROM s_articles_img ai
        JOIN s_media am ON am.id = ai.media_id
        LEFT JOIN s_articles_img ac ON ac.parent_id = ai.id
        WHERE ai.articleID = a.id AND ai.parent_id IS NULL AND ac.id IS NULL))';

    /**
     * Other variants of article "a" have a picture of their own
     */
    public const OTHERS_HAVE_IMAGE = '(EXISTS (SELECT STRAIGHT_JOIN 1 FROM s_articles_img oi
        JOIN s_articles_img oc ON oc.parent_id = oi.id
        JOIN s_media om ON om.id = oi.media_id
        WHERE oi.articleID = a.id AND oc.article_detail_id IS NOT NULL))';

    /**
     * Picture "i" with its medium "m" and the result of the search "x"
     */
    public const FILE_MISSING = 'i.parent_id IS NULL AND (m.id IS NULL OR x.media_id IS NOT NULL)';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Time of the last complete search, null if there was none.
     */
    public function searchedAt(): ?string
    {
        $time = $this->connection->fetchOne(
            'SELECT MAX(finished_at) FROM ' . MaintenanceRuns::TABLE . ' WHERE kind = ? AND status = ?',
            [MaintenanceKind::IMAGES, MaintenanceRuns::DONE]
        );

        return \is_string($time) ? (new DateTimeImmutable($time))->format(\DATE_ATOM) : null;
    }

    /**
     * Pictures of active articles whose file the last search did not find.
     */
    public function countLostFiles(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' x
             JOIN s_articles_img i ON i.media_id = x.media_id AND i.parent_id IS NULL
             JOIN s_articles a ON a.id = i.articleID AND a.active = 1'
        );
    }
}
