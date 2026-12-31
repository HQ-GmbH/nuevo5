<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\MediaBundle;

use DateTime;
use Exception;
use InvalidArgumentException;
use Nuevo5\AdminApi\Media\SvgCheck;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionNotAllowedException;
use Shopware\Bundle\MediaBundle\Exception\WrongMediaTypeForReplaceException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Random;
use Shopware\Components\Thumbnail\Manager;
use Shopware\Models\Media\Media;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use UnexpectedValueException;

class MediaReplaceService implements MediaReplaceServiceInterface
{
    /**
     * @var MediaServiceInterface
     */
    private $mediaService;

    /**
     * @var ModelManager
     */
    private $modelManager;

    /**
     * @var Manager
     */
    private $thumbnailManager;

    /**
     * @var MediaExtensionMappingServiceInterface
     */
    private $mappingService;

    private ?LoggerInterface $logger;

    public function __construct(MediaServiceInterface $mediaService, Manager $thumbnailManager, ModelManager $modelManager, MediaExtensionMappingServiceInterface $mappingService, ?LoggerInterface $logger = null)
    {
        $this->logger = $logger;
        $this->mediaService = $mediaService;
        $this->thumbnailManager = $thumbnailManager;
        $this->modelManager = $modelManager;
        $this->mappingService = $mappingService;
    }

    /**
     * {@inheritdoc}
     *
     * @throws Exception
     */
    public function replace($mediaId, UploadedFile $file)
    {
        /** @var Media|null $media */
        $media = $this->modelManager->find(Media::class, $mediaId);

        if ($media === null) {
            throw new InvalidArgumentException(sprintf('Media with id %s not found', $mediaId));
        }

        // Files the shop or a plugin created itself are no uploads, but have no error
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new UnexpectedValueException('The file was not transferred completely.');
        }

        $filePath = $file->getRealPath();
        if (!\is_string($filePath)) {
            throw new UnexpectedValueException(sprintf('Could not get path of file "%s"', $file->getFilename()));
        }

        $uploadedFileExtension = $this->getExtension($file);

        if ($media->getType() !== $this->mappingService->getType($uploadedFileExtension)) {
            throw new WrongMediaTypeForReplaceException($media->getType());
        }

        if ($this->mappingService->isAllowed($uploadedFileExtension) === false) {
            throw new MediaFileExtensionNotAllowedException($uploadedFileExtension);
        }

        if (!SvgCheck::accepts($file)) {
            throw new InvalidArgumentException('The SVG file is invalid or contains more than a drawing.');
        }

        $fileContent = file_get_contents($filePath);
        if ($fileContent === false) {
            throw new UnexpectedValueException(sprintf('Could not read file "%s"', $file->getFilename()));
        }
        $oldExtension = strtolower($media->getExtension());
        $newExtension = strtolower($this->getExtension($file));

        $newFileName = null;
        if ($oldExtension === $newExtension) {
            $this->overwrite((string) $media->getPath(), $fileContent);
        } else {
            $pathInfo = pathinfo($media->getPath());
            $newFileName = sprintf('%s/%s.%s', $pathInfo['dirname'] ?? '', $pathInfo['filename'], $newExtension);
            // The old file is deleted at the end: whatever fails before, the stored path still leads to a file
            $this->mediaService->write($newFileName, $fileContent);
        }
        $oldPath = $media->getPath();

        if ($media->getType() === Media::TYPE_IMAGE) {
            // Their names contain the old extension
            $media->removeThumbnails();
        }

        $media->setExtension($this->getExtension($file));
        $media->setFileSize(filesize($filePath));
        $media->setCreated(new DateTime());

        if ($media->getType() === Media::TYPE_IMAGE) {
            $imageSize = getimagesize($filePath);

            if ($imageSize) {
                $media->setWidth($imageSize[0]);
                $media->setHeight($imageSize[1]);
            }
        }

        if ($newFileName !== null) {
            $media->setPath($newFileName);
        }
        try {
            $this->modelManager->flush();
        } catch (Throwable $exception) {
            if ($newFileName !== null) {
                $this->mediaService->delete($newFileName);
            }
            throw $exception;
        }

        if ($newFileName !== null) {
            $this->modelManager->getConnection()->update('s_articles_img', [
                'extension' => $newExtension,
            ], [
                'media_id' => $media->getId(),
            ]);
            if ($this->mediaService->has($oldPath)) {
                $this->mediaService->delete($oldPath);
            }
        }

        $this->createThumbnails($media);
    }

    /**
     * Writing deletes the old file first, so it is put aside until the new one is stored
     */
    private function overwrite(string $path, string $content): void
    {
        $backup = null;
        if ($this->mediaService->has($path)) {
            $pathInfo = pathinfo($path);
            $backup = sprintf('%s/%s-%s.%s', $pathInfo['dirname'] ?? '', $pathInfo['filename'], Random::getAlphanumericString(13), $pathInfo['extension'] ?? 'bak');
            $this->mediaService->rename($path, $backup);
        }
        try {
            $this->mediaService->write($path, $content);
        } catch (Throwable $exception) {
            if ($backup !== null) {
                $this->mediaService->rename($backup, $path);
            }
            throw $exception;
        }
        if ($backup !== null) {
            $this->mediaService->delete($backup);
        }
    }

    /**
     * As after an upload: the file is replaced also if its thumbnails cannot be created
     */
    private function createThumbnails(Media $media): void
    {
        // GD cannot read TIFF
        if ($media->getType() !== Media::TYPE_IMAGE || \in_array($media->getExtension(), ['tif', 'tiff'], true)) {
            return;
        }
        try {
            $this->thumbnailManager->createMediaThumbnail($media, $media->getDefaultThumbnails(), true);
            $media->createAlbumThumbnails($media->getAlbum());
        } catch (Throwable $exception) {
            $this->logger?->warning('Thumbnails of a replaced image could not be created', ['mediaId' => $media->getId(), 'exception' => $exception]);
        }
    }

    /**
     * @return string
     */
    private function getExtension(UploadedFile $file)
    {
        $extension = $file->getClientOriginalExtension();
        if (!$extension) {
            $extension = (string) $file->guessExtension();
        }

        $extension = strtolower($extension);

        switch ($extension) {
            case 'jpeg':
                $extension = 'jpg';
                break;
        }

        return (string) $extension;
    }
}
