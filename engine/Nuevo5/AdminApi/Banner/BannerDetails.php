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

namespace Nuevo5\AdminApi\Banner;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Models\Media\Media;

/**
 * Reads a banner in the form of the API.
 */
class BannerDetails
{
    public const ATTRIBUTES = 's_emarketing_banners_attributes';

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributes,
        private readonly MediaLibrary $media,
    ) {
    }

    /**
     * SQL of the state of a banner "b": "active", "planned" or "expired". With the time of PHP, as the shop compares it
     * ({@see \Shopware\Models\Banner\Repository::getBannerIds()}).
     */
    public static function status(): string
    {
        $now = "'" . (new DateTimeImmutable())->format('Y-m-d H:i:s') . "'";

        return '(CASE WHEN b.valid_to < ' . $now . " THEN 'expired' WHEN b.valid_from > " . $now . " THEN 'planned' ELSE 'active' END)";
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT b.*, ' . self::status() . ' AS status, (SELECT COUNT(*) FROM s_emarketing_banners o WHERE o.categoryID = b.categoryID AND o.id <> b.id) AS others
             FROM s_emarketing_banners b WHERE b.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown banner.');
        }
        $fields = self::fields($row);
        $image = $fields['image'];
        $medium = $image !== null ? $this->media->byPaths([$image])[$image] ?? null : null;

        return ['id' => $id] + $fields + [
            'status' => (string) $row['status'],
            'imageMedium' => $medium,
            'imageProblem' => $medium === null ? 'missing' : ($medium['type'] === Media::TYPE_IMAGE && $this->hasThumbnails($medium['albumId']) ? null : 'no_thumbnails'),
            'otherBanners' => (int) $row['others'],
            'attributes' => (object) $this->attributes->values(self::ATTRIBUTES, $id, $this->attributeFields($context)),
            'changed' => $this->fingerprint($row),
        ];
    }

    /**
     * Editable fields of a stored row.
     *
     * @param array<string, mixed> $row
     *
     * @return array{description: string|null, categoryId: int|null, image: string|null, link: string|null, linkTarget: string, validFrom: string|null, validTo: string|null}
     */
    public static function fields(array $row): array
    {
        return [
            'description' => self::text($row['description']),
            'categoryId' => (int) $row['categoryID'] > 0 ? (int) $row['categoryID'] : null,
            'image' => self::text($row['img']),
            'link' => self::text($row['link']),
            'linkTarget' => (string) $row['link_target'],
            'validFrom' => self::time($row['valid_from']),
            'validTo' => self::time($row['valid_to']),
        ];
    }

    /**
     * Value of "changed": the editable fields with the free text fields.
     *
     * @param array<string, mixed> $row
     */
    public function fingerprint(array $row): string
    {
        $attributes = $this->connection->fetchAssociative('SELECT * FROM ' . self::ATTRIBUTES . ' WHERE bannerID = ?', [(int) $row['id']]) ?: [];
        unset($attributes['id'], $attributes['bannerID']);

        // A missing row is the same as one without values
        return ChangeGuard::fingerprint(self::fields($row) + ['attributes' => array_filter($attributes, static fn (mixed $value): bool => $value !== null)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
    }

    public static function text(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? $value : null;
    }

    public static function time(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? $value : null;
    }

    /**
     * The shop shows only thumbnails of a banner; there are none of vector graphics (SVG). Albums without
     * a setting of their own follow the one above them.
     */
    private function hasThumbnails(?int $albumId): bool
    {
        for ($level = 0; $albumId !== null && $level < 20; ++$level) {
            $album = $this->connection->fetchAssociative(
                'SELECT a.parentID, s.create_thumbnails, s.thumbnail_size FROM s_media_album a LEFT JOIN s_media_album_settings s ON s.albumID = a.id WHERE a.id = ?',
                [$albumId]
            );
            if ($album === false) {
                return false;
            }
            if ($album['create_thumbnails'] !== null) {
                return (int) $album['create_thumbnails'] === 1 && (string) $album['thumbnail_size'] !== '';
            }
            $albumId = $album['parentID'] !== null ? (int) $album['parentID'] : null;
        }

        return false;
    }
}
