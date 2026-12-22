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

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\UploadContentType;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionNotAllowedException;
use Shopware\Bundle\MediaBundle\Exception\WrongMediaTypeForReplaceException;
use Shopware\Bundle\MediaBundle\MediaExtensionMappingServiceInterface;
use Shopware\Bundle\MediaBundle\MediaReplaceServiceInterface;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Thumbnail\Manager as ThumbnailManager;
use Shopware\Models\Media\Album;
use Shopware\Models\Media\Media;
use Shopware_Controllers_Backend_MediaManager;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * Changes single media of the media manager: name, description, free text fields, file, album, trash.
 *
 * The name of a medium is the name of its file. A new name (or a file with another extension) changes the address: texts
 * that contain the old one do not find the file any more. So the caller has to confirm it ("acceptUsages") if the medium
 * is used.
 *
 * @phpstan-import-type Medium from MediaLibrary
 *
 * @phpstan-type MediumDetail array{media: Medium, thumbnails: list<array{width: int, height: int, url: string}>, attributes: object, changed: string}
 */
final class MediaEditor
{
    public const ATTRIBUTE_TABLE = 's_media_attributes';

    public const MAX_NAME = 180;

    public const MAX_DESCRIPTION = 5000;

    /**
     * @param Closure(): MediaServiceInterface                 $mediaService
     * @param Closure(): MediaReplaceServiceInterface          $replacer
     * @param Closure(): MediaExtensionMappingServiceInterface $extensions
     * @param Closure(): ThumbnailManager                      $thumbnails
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly MediaLibrary $library,
        private readonly AttributeForm $attributeForm,
        private readonly UsageCheck $usages,
        private readonly ContentRefresh $refresh,
        private readonly Closure $mediaService,
        private readonly Closure $replacer,
        private readonly Closure $extensions,
        private readonly Closure $thumbnails,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return MediumDetail
     */
    public function detail(int $id, mixed $locale): array
    {
        $media = $this->library->byIds([$id])[$id] ?? throw ProblemException::notFound('Unknown medium.');
        $attributes = $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale)['fields']);

        return [
            'media' => $media,
            'thumbnails' => $this->thumbnailList($media),
            'attributes' => (object) $attributes,
            'changed' => ChangeGuard::fingerprint([$media['name'], $media['description'], $media['albumId'], $media['file'], $media['fileSize'], $media['created'], $attributes]),
        ];
    }

    /**
     * @param array<string, mixed> $body changed, force, name, description, attributes, acceptUsages
     *
     * @return MediumDetail
     */
    public function update(int $id, array $body, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;
        $stored = $this->detail($id, $locale);
        $body = ChangeGuard::check($stored['changed'], $body, 'The medium was changed in the meantime.');
        $accepted = self::flag($body, 'acceptUsages');
        unset($body['acceptUsages']);

        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['name', 'description', 'attributes'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $name = $stored['media']['name'];
        if (\array_key_exists('name', $body) && $body['name'] !== $name) {
            $name = self::name($body['name'], $errors);
            if ($name !== null && $name !== $stored['media']['name'] && $this->fileExists('media/' . strtolower($stored['media']['type']) . '/' . $name . '.' . $stored['media']['extension'], $id)) {
                $errors[] = ['field' => 'name', 'code' => 'duplicate'];
            }
        }
        $description = $body['description'] ?? $stored['media']['description'];
        if (!\is_string($description)) {
            $errors[] = ['field' => 'description', 'code' => 'type'];
        } elseif (mb_strlen($description) > self::MAX_DESCRIPTION) {
            $errors[] = ['field' => 'description', 'code' => 'length'];
        }
        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale)['fields'];
            $checked = $this->attributeForm->validate($fields, $body['attributes'], table: self::ATTRIBUTE_TABLE, foreignKey: $id, context: $context);
            $attributes = $checked['values'];
            array_push($errors, ...$checked['errors']);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $renamed = $name !== $stored['media']['name'];
        if ($renamed && !($this->mediaService)()->has((string) $stored['media']['file'])) {
            throw new ProblemException(409, 'Conflict', 'The file of the medium is missing, so it cannot be renamed.', extensions: ['code' => 'file_missing']);
        }
        // Pages of the shop contain the address, the description (alternative text) and the free text fields
        $used = $renamed
            ? $this->confirmUsages($id, $accepted, $context)
            : ($description !== $stored['media']['description'] || $attributes !== []) && $this->used([$id]) !== [];
        $medium = $this->medium($id);
        $medium->setDescription(\is_string($description) ? $description : '');
        if ($renamed) {
            $medium->setName((string) $name);
        }
        $this->save($id, 'The medium could not be saved.');
        if ($attributes !== []) {
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $attributes);
        }
        if ($used) {
            $this->refresh->everything();
        }

        return $this->detail($id, $locale);
    }

    /**
     * Puts another file of the same kind (image for image, ...) in the place of the stored one. With the same extension
     * the address stays.
     *
     * @return MediumDetail
     */
    public function replace(int $id, UploadedFile $file, ?string $changed, bool $accepted, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;
        $stored = $this->detail($id, $locale);
        ChangeGuard::check($stored['changed'], ['changed' => $changed], 'The medium was changed in the meantime.');
        MediaLibrary::assertUploaded($file);

        $extension = strtolower($file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $error = match (true) {
            \in_array($extension, Shopware_Controllers_Backend_MediaManager::$fileUploadBlacklist, true) || !($this->extensions)()->isAllowed($extension) => 'extension',
            ($this->extensions)()->getType($extension) !== $stored['media']['type'] => 'media_type',
            UploadContentType::check($file->getPathname(), $extension, false) !== null => UploadContentType::CODE,
            $extension === 'svg' && !SvgCheck::isSafe((string) file_get_contents($file->getPathname())) => SvgCheck::CODE,
            // The new file would take the place of another medium
            $extension !== strtolower($stored['media']['extension']) && $this->fileExists(\dirname((string) $stored['media']['file']) . '/' . pathinfo((string) $stored['media']['file'], \PATHINFO_FILENAME) . '.' . $extension, $id) => 'duplicate',
            default => null,
        };
        if ($error !== null) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => $error]]);
        }
        $used = $extension !== strtolower($stored['media']['extension']) && $this->confirmUsages($id, $accepted, $context);

        try {
            ($this->replacer)()->replace($id, $file);
        } catch (WrongMediaTypeForReplaceException) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'media_type']]);
        } catch (MediaFileExtensionNotAllowedException) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'extension']]);
        } catch (Throwable $exception) {
            $this->logger->error('Admin API: a medium could not be replaced', ['mediaId' => $id, 'exception' => $exception]);
            throw new ProblemException(500, 'Internal Server Error', 'The file could not be replaced.');
        } finally {
            if ($this->models->isOpen()) {
                $this->models->clear();
            }
        }
        if ($used) {
            $this->refresh->everything();
        }

        return $this->detail($id, $locale);
    }

    /**
     * Moves media to another album with the models of the core: the thumbnails are created in the sizes of the album and
     * those of the old one are deleted, so stored pages of the shop that contain them are renewed.
     *
     * @param list<int> $ids
     *
     * @return array{moved: list<int>, failed: list<array{mediaId: int, code: string}>} "not_tried": send them again
     */
    public function move(array $ids, int $albumId): array
    {
        $before = $this->library->byIds($ids);
        $outcome = $this->moveEach($ids, $albumId);
        $changed = array_values(array_filter($outcome['moved'], static fn (int $id): bool => ($before[$id]['type'] ?? null) === Media::TYPE_IMAGE && $before[$id]['albumId'] !== $albumId));
        if ($changed !== [] && $this->used($changed) !== []) {
            $this->refresh->everything();
        }

        return $outcome;
    }

    /**
     * Moves media to the trash, directly in the table like the clean-up of the core: files and thumbnails stay, so that
     * places that use them keep working until the trash is emptied.
     *
     * Media in use: $used "ask" answers which ones are used and moves nothing, "skip" leaves them, "include" moves them.
     *
     * @param list<int> $ids
     *
     * @return array{moved: list<int>, used: list<array{mediaId: int, name: string, usages: list<array<string, mixed>>}>}
     */
    public function trash(array $ids, string $used, AdminApiContext $context): array
    {
        $media = $this->library->byIds($ids);
        $ids = array_values(array_filter($ids, static fn (int $id): bool => isset($media[$id])));
        $inUse = [];
        if ($used !== 'include') {
            foreach ($this->usages->describe('media', $ids, $context) as $id => $described) {
                if ($described['usages'] !== []) {
                    $inUse[$id] = ['mediaId' => $id, 'name' => $media[$id]['name'], 'usages' => $described['usages']];
                }
            }
        }
        $moving = $used === 'ask' && $inUse !== [] ? [] : array_values(array_filter($ids, static fn (int $id): bool => !isset($inUse[$id])));
        if ($moving !== []) {
            $this->connection->executeStatement(
                'UPDATE s_media SET albumID = ? WHERE id IN (?)',
                [MediaLibrary::TRASH_ALBUM_ID, $moving],
                [1 => ArrayParameterType::INTEGER]
            );
        }

        return ['moved' => $moving, 'used' => array_values($inUse)];
    }

    /**
     * The file of a medium for a download.
     *
     * @return array{stream: resource, name: string, size: int|null}
     */
    public function file(int $id): array
    {
        $media = $this->library->byIds([$id])[$id] ?? throw ProblemException::notFound('Unknown medium.');
        $path = (string) $media['file'];
        $service = ($this->mediaService)();
        if ($path === '' || !$service->has($path)) {
            throw ProblemException::notFound('The file of the medium is missing.');
        }
        $stream = $service->readStream($path);
        if (!\is_resource($stream)) {
            throw new ProblemException(500, 'Internal Server Error', 'The file could not be read.');
        }
        $size = $service->getSize($path);

        return ['stream' => $stream, 'name' => basename($path), 'size' => is_numeric($size) ? (int) $size : null];
    }

    /**
     * @param list<int> $ids
     *
     * @return array{moved: list<int>, failed: list<array{mediaId: int, code: string}>}
     */
    private function moveEach(array $ids, int $albumId): array
    {
        $moved = [];
        $failed = [];
        foreach ($ids as $id) {
            $medium = $this->models->find(Media::class, $id);
            $album = $this->models->find(Album::class, $albumId);
            if (!$medium instanceof Media || !$album instanceof Album) {
                $failed[] = ['mediaId' => $id, 'code' => 'not_found'];
                continue;
            }
            if ($medium->getAlbumId() !== $albumId) {
                $medium->setAlbum($album);
                // The model compares this field to find out that the album changed
                $medium->setAlbumId($albumId);
                try {
                    $this->models->flush();
                } catch (Throwable $exception) {
                    $this->logger->error('Admin API: a medium could not be moved', ['mediaId' => $id, 'exception' => $exception]);
                    $failed[] = ['mediaId' => $id, 'code' => 'failed'];
                    if (!$this->models->isOpen()) {
                        // No further change is possible in this request
                        foreach (\array_slice($ids, (int) array_search($id, $ids, true) + 1) as $rest) {
                            $failed[] = ['mediaId' => $rest, 'code' => 'not_tried'];
                        }

                        return ['moved' => $moved, 'failed' => $failed];
                    }
                    $this->models->clear();
                    continue;
                }
            }
            $moved[] = $id;
            $this->models->clear();
        }

        return ['moved' => $moved, 'failed' => $failed];
    }

    /**
     * Thumbnails in the sizes of the album with their public addresses.
     *
     * @param Medium $media
     *
     * @return list<array{width: int, height: int, url: string}>
     */
    private function thumbnailList(array $media): array
    {
        if ($media['type'] !== Media::TYPE_IMAGE || $media['albumId'] === null) {
            return [];
        }
        $sizes = $this->connection->fetchOne('SELECT thumbnail_size FROM s_media_album_settings WHERE albumID = ? AND create_thumbnails = 1 ORDER BY id LIMIT 1', [$media['albumId']]);
        $sizes = array_values(array_filter(explode(';', (string) $sizes), static fn (string $size): bool => preg_match('/^\d+(x\d+)?$/D', $size) === 1));
        $list = [];
        foreach (($this->thumbnails)()->getMediaThumbnails($media['name'], $media['type'], $media['extension'], $sizes) as $thumbnail) {
            $list[] = [
                'width' => (int) $thumbnail['maxWidth'],
                'height' => (int) $thumbnail['maxHeight'],
                'url' => (string) ($this->mediaService)()->getUrl($thumbnail['source']),
            ];
        }

        return $list;
    }

    /**
     * True if the medium is used; 409 "in_use" with the places unless the user accepted that.
     */
    private function confirmUsages(int $id, bool $accepted, AdminApiContext $context): bool
    {
        $described = $this->usages->describe('media', [$id], $context)[$id];
        if ($described['usages'] === []) {
            return false;
        }
        if (!$accepted) {
            throw new ProblemException(409, 'Conflict', 'The address of the file changes, but the medium is in use.', extensions: ['code' => 'in_use'] + $described);
        }

        return true;
    }

    /**
     * Those of the media that are used somewhere.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function used(array $ids): array
    {
        return array_keys(array_filter($this->usages->describe('media', $ids, null), static fn (array $described): bool => $described['usages'] !== []));
    }

    /**
     * Name as the model stores it: letters without accents, digits, "-" and "_".
     *
     * @param list<array{field: string, code: string}> $errors
     */
    private static function name(mixed $value, array &$errors): ?string
    {
        if (!\is_string($value)) {
            $errors[] = ['field' => 'name', 'code' => 'type'];

            return null;
        }
        if (mb_strlen(trim($value)) > self::MAX_NAME) {
            $errors[] = ['field' => 'name', 'code' => 'length'];

            return null;
        }
        $probe = new Media();
        $probe->setName(trim($value));
        $name = (string) $probe->getName();
        if ($name === '') {
            $errors[] = ['field' => 'name', 'code' => 'required'];

            return null;
        }

        return $name;
    }

    /**
     * The database ignores case, so a medium that only changes the case of its name would be in its own way.
     */
    private function fileExists(string $path, int $id): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_media WHERE path = ? AND id <> ?', [$path, $id]) !== false || ($this->mediaService)()->has($path);
    }

    private function medium(int $id): Media
    {
        $medium = $this->models->find(Media::class, $id);
        if (!$medium instanceof Media) {
            throw ProblemException::notFound('Unknown medium.');
        }

        return $medium;
    }

    private function save(int $id, string $detail): void
    {
        try {
            $this->models->flush();
            // The model sets the new path while it is saved the first time
            $this->models->flush();
        } catch (Throwable $exception) {
            $this->logger->error('Admin API: a medium could not be saved', ['mediaId' => $id, 'exception' => $exception]);
            throw new ProblemException(500, 'Internal Server Error', $detail);
        } finally {
            if ($this->models->isOpen()) {
                $this->models->clear();
            }
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function flag(array $body, string $name): bool
    {
        $value = $body[$name] ?? false;
        if (!\is_bool($value)) {
            throw ProblemException::badRequest(sprintf('"%s" must be true or false.', $name));
        }

        return $value;
    }
}
