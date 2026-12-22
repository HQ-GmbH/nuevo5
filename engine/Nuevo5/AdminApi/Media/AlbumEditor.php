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

namespace Nuevo5\AdminApi\Media;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Media\Album;
use Shopware\Models\Media\Settings;

/**
 * Albums of the media manager: create, change, move, delete. Saved with the models of the core.
 *
 * Albums with a negative id belong to the system: they can be renamed and configured, but not deleted.
 *
 * @phpstan-type AlbumDetail array{id: int, name: string, parentId: int|null, system: bool, trash: bool, garbageCollectable: bool, createThumbnails: bool, thumbnailSizes: list<array{width: int, height: int}>, thumbnailHighDpi: bool, thumbnailQuality: int, thumbnailHighDpiQuality: int, icon: string, mediaCount: int, childCount: int, changed: string}
 */
final class AlbumEditor
{
    /**
     * Icons of the Ext JS backend, which shows the albums with them.
     */
    public const ICONS = [
        'sprite-blue-folder', 'sprite-inbox-document-folder', 'sprite-inbox-document-text', 'sprite-inbox-document-music', 'sprite-inbox-film',
        'sprite-inbox-document-image', 'sprite-images-stack', 'sprite-pictures', 'sprite-films', 'sprite-music-beam', 'sprite-blue-document-pdf-text',
        'sprite-box', 'sprite-target', 'sprite-globe-green', 'sprite-inbox', 'sprite-leaf', 'sprite-store', 'sprite-hard-hat', 'sprite-sd-memory-card',
    ];

    public const MAX_SIZES = 20;

    public const MAX_PIXELS = 9999;

    private const DEFAULTS = [
        'garbageCollectable' => true,
        'createThumbnails' => false,
        'thumbnailSizes' => [],
        'thumbnailHighDpi' => false,
        'thumbnailQuality' => 90,
        'thumbnailHighDpiQuality' => 70,
        'icon' => 'sprite-blue-folder',
    ];

    public function __construct(private readonly Connection $connection, private readonly ModelManager $models)
    {
    }

    /**
     * @return AlbumDetail
     */
    public function detail(int $id): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT a.id, a.name, a.parentID, a.garbage_collectable, s.create_thumbnails, s.thumbnail_size, s.thumbnail_high_dpi, s.thumbnail_quality, s.thumbnail_high_dpi_quality, s.icon,
                    (SELECT COUNT(*) FROM s_media m WHERE m.albumID = a.id) AS media_count,
                    (SELECT COUNT(*) FROM s_media_album c WHERE c.parentID = a.id) AS child_count
             FROM s_media_album a
             LEFT JOIN s_media_album_settings s ON s.albumID = a.id
             WHERE a.id = ? ORDER BY s.id LIMIT 1',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown album.');
        }
        $sizes = [];
        foreach (explode(';', (string) $row['thumbnail_size']) as $size) {
            // "200" means "200x200"
            if (preg_match('/^\s*(\d+)(?:x(\d+))?\s*$/D', $size, $match) === 1) {
                $sizes[] = ['width' => (int) $match[1], 'height' => (int) ($match[2] ?? $match[1])];
            }
        }
        $album = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'parentId' => (int) $row['parentID'] !== 0 ? (int) $row['parentID'] : null,
            'system' => $id < 0,
            'trash' => $id === MediaLibrary::TRASH_ALBUM_ID,
            'garbageCollectable' => (bool) $row['garbage_collectable'],
            'createThumbnails' => (int) $row['create_thumbnails'] === 1,
            'thumbnailSizes' => $sizes,
            'thumbnailHighDpi' => (bool) $row['thumbnail_high_dpi'],
            'thumbnailQuality' => (int) ($row['thumbnail_quality'] ?? self::DEFAULTS['thumbnailQuality']),
            'thumbnailHighDpiQuality' => (int) ($row['thumbnail_high_dpi_quality'] ?? self::DEFAULTS['thumbnailHighDpiQuality']),
            'icon' => (string) ($row['icon'] ?? '') !== '' ? (string) $row['icon'] : self::DEFAULTS['icon'],
        ];

        return $album + [
            'mediaCount' => (int) $row['media_count'],
            'childCount' => (int) $row['child_count'],
            'changed' => ChangeGuard::fingerprint($album),
        ];
    }

    /**
     * Creates an album. A sub album gets the settings of its parent for everything that is not sent.
     *
     * @param array<string, mixed> $body
     *
     * @return AlbumDetail
     */
    public function create(array $body): array
    {
        $errors = [];
        $parentId = $this->parent($body['parentId'] ?? null, $errors);
        unset($body['parentId']);
        $input = self::input($body, true, $errors);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $values = $input + ($parentId !== null ? array_intersect_key($this->detail($parentId), self::DEFAULTS) : []) + self::DEFAULTS;

        $album = new Album();
        $album->setParent($parentId !== null ? $this->models->find(Album::class, $parentId) : null);
        $album->setPosition((int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), -1) + 1 FROM s_media_album WHERE COALESCE(parentID, 0) = ?', [$parentId ?? 0]));
        $this->fill($album, $values);
        $this->models->persist($album);
        $this->models->flush();
        $id = (int) $album->getId();
        $this->models->clear();

        return $this->detail($id);
    }

    /**
     * Fields that are not sent stay as they are.
     *
     * @param array<string, mixed> $body
     *
     * @return AlbumDetail
     */
    public function update(int $id, array $body): array
    {
        $stored = $this->detail($id);
        $body = ChangeGuard::check($stored['changed'], $body, 'The album was changed in the meantime.');
        $errors = [];
        $input = self::input($body, false, $errors);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $this->fill($this->album($id), $input + $stored);
        $this->models->flush();
        $this->models->clear();

        return $this->detail($id);
    }

    /**
     * Moves an album below another one and behind the sibling $previousId (null: to the front).
     *
     * @param array<string, mixed> $body
     */
    public function move(int $id, array $body): void
    {
        $album = $this->album($id);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['parentId', 'previousId'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $parentId = $this->parent($body['parentId'] ?? null, $errors);
        for ($above = $parentId, $seen = []; $above !== null && !isset($seen[$above]); $above = $parent !== 0 ? $parent : null) {
            if ($above === $id) {
                $errors[] = ['field' => 'parentId', 'code' => 'cycle'];
                break;
            }
            $seen[$above] = true;
            $parent = (int) $this->connection->fetchOne('SELECT parentID FROM s_media_album WHERE id = ?', [$above]);
        }
        $previousId = $body['previousId'] ?? null;
        $siblings = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_media_album WHERE COALESCE(parentID, 0) = ? AND id <> ? ORDER BY position, name, id', [$parentId ?? 0, $id]));
        if ($previousId !== null && !\in_array($previousId, $siblings, true)) {
            $errors[] = ['field' => 'previousId', 'code' => 'not_found'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $index = $previousId === null ? 0 : (int) array_search($previousId, $siblings, true) + 1;
        array_splice($siblings, $index, 0, [$id]);
        $album->setParent($parentId !== null ? $this->models->find(Album::class, $parentId) : null);
        foreach ($siblings as $position => $siblingId) {
            $this->models->find(Album::class, $siblingId)?->setPosition($position);
        }
        $this->models->flush();
        $this->models->clear();
    }

    /**
     * Deletes an album of the operator; its media go to "Unsortiert" (event of the model). 409 "system_album",
     * "has_children", and "has_media" with their number unless $force.
     */
    public function delete(int $id, bool $force): void
    {
        $detail = $this->detail($id);
        if ($detail['system']) {
            throw self::conflict('Albums of the system cannot be deleted.', 'system_album');
        }
        if ($detail['childCount'] > 0) {
            throw self::conflict('Move or delete the albums below it first.', 'has_children');
        }
        if ($detail['mediaCount'] > 0 && !$force) {
            throw self::conflict('The media of the album are moved to the unsorted ones.', 'has_media');
        }
        $album = $this->album($id);
        $settings = $album->getSettings();
        if ($settings !== null) {
            $this->models->remove($settings);
        }
        $this->models->remove($album);
        $this->models->flush();
        $this->models->clear();
    }

    /**
     * @param array<string, mixed>                     $body
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, mixed>
     */
    private static function input(array $body, bool $new, array &$errors): array
    {
        $values = [];
        foreach ($body as $name => $value) {
            $error = match ($name) {
                'name' => !\is_string($value) || trim($value) === '' ? 'required' : (mb_strlen(trim($value)) > 255 ? 'length' : null),
                'garbageCollectable', 'createThumbnails', 'thumbnailHighDpi' => \is_bool($value) ? null : 'type',
                'thumbnailQuality', 'thumbnailHighDpiQuality' => !\is_int($value) ? 'type' : ($value < 1 ? 'min' : ($value > 100 ? 'max' : null)),
                // An icon of a plugin that is stored already is accepted, too
                'icon' => \is_string($value) && preg_match('/^sprite-[a-z0-9-]{1,43}$/D', $value) === 1 ? null : 'option',
                'thumbnailSizes' => self::sizesError($value),
                default => 'unknown',
            };
            if ($error !== null) {
                $errors[] = ['field' => (string) $name, 'code' => $error];
            } else {
                $values[$name] = \is_string($value) ? trim($value) : $value;
            }
        }
        if ($new && !\array_key_exists('name', $body)) {
            $errors[] = ['field' => 'name', 'code' => 'required'];
        }

        return $values;
    }

    private static function sizesError(mixed $sizes): ?string
    {
        if (!\is_array($sizes) || !array_is_list($sizes)) {
            return 'type';
        }
        if (\count($sizes) > self::MAX_SIZES) {
            return 'too_many';
        }
        $seen = [];
        foreach ($sizes as $size) {
            $width = \is_array($size) ? ($size['width'] ?? null) : null;
            $height = \is_array($size) ? ($size['height'] ?? null) : null;
            if (!\is_int($width) || !\is_int($height) || $width < 1 || $height < 1 || $width > self::MAX_PIXELS || $height > self::MAX_PIXELS) {
                return 'invalid';
            }
            if (isset($seen[$width . 'x' . $height])) {
                return 'duplicate';
            }
            $seen[$width . 'x' . $height] = true;
        }

        return null;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private function parent(mixed $parentId, array &$errors): ?int
    {
        if ($parentId === null) {
            return null;
        }
        if (!\is_int($parentId) || $parentId === MediaLibrary::TRASH_ALBUM_ID) {
            $errors[] = ['field' => 'parentId', 'code' => 'invalid'];
        } elseif ($this->connection->fetchOne('SELECT 1 FROM s_media_album WHERE id = ?', [$parentId]) === false) {
            $errors[] = ['field' => 'parentId', 'code' => 'not_found'];
        } else {
            return $parentId;
        }

        return null;
    }

    private function album(int $id): Album
    {
        $album = $this->models->find(Album::class, $id);
        if (!$album instanceof Album) {
            throw ProblemException::notFound('Unknown album.');
        }

        return $album;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function fill(Album $album, array $values): void
    {
        $settings = $album->getSettings();
        if ($settings === null) {
            // Albums of plugins can be without settings
            $settings = new Settings();
            $settings->setAlbum($album);
            $album->setSettings($settings);
        }
        $album->setName((string) $values['name']);
        $album->setGarbageCollectable((bool) $values['garbageCollectable']);
        $settings->setCreateThumbnails($values['createThumbnails'] === true ? 1 : 0);
        $settings->setThumbnailSize(implode(';', array_map(static fn (array $size): string => $size['width'] . 'x' . $size['height'], $values['thumbnailSizes'])));
        $settings->setThumbnailHighDpi((bool) $values['thumbnailHighDpi']);
        $settings->setThumbnailQuality((int) $values['thumbnailQuality']);
        $settings->setThumbnailHighDpiQuality((int) $values['thumbnailHighDpiQuality']);
        $settings->setIcon((string) $values['icon']);
        $this->models->persist($settings);
    }

    private static function conflict(string $detail, string $code): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }
}
