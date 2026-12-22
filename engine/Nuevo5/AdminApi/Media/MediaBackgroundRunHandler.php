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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\Components\Media\MediaReferenceScanner;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MediaBundle\GarbageCollectorFactory;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Thumbnail\Manager as ThumbnailManager;
use Shopware\Models\Media\Media;
use Throwable;

/**
 * Runs of the media manager in the common background processing ({@see \Nuevo5\AdminApi\Runs\BackgroundRuns}): search
 * for unused media, move them to the trash and back, delete the media of the trash, create thumbnails.
 *
 * Nothing is moved or deleted without a search right before it. The privileges of the user are read again in each step.
 */
final class MediaBackgroundRunHandler implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'media';

    /**
     * Working time per step in seconds; a table or an image that has begun is finished.
     */
    private const SECONDS = 3.0;

    private const MOVE = 500;

    /**
     * @param Closure(): ThumbnailManager $thumbnails
     */
    public function __construct(
        private readonly MediaRuns $runs,
        private readonly MediaReferenceScanner $scanner,
        private readonly GarbageCollectorFactory $positions,
        private readonly RunUsers $users,
        private readonly ModelManager $models,
        private readonly Closure $thumbnails,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return MediaRuns::WORKING;
    }

    public function pendingRuns(int $limit): array
    {
        return $this->runs->pending($limit);
    }

    public function pendingCount(): int
    {
        return $this->runs->pendingCount();
    }

    public function runStatus(int $runId): ?string
    {
        $run = $this->runs->find($runId);

        return $run === null ? null : (string) $run['status'];
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->runs->stop($runId, $reason);
    }

    public function runRights(): array
    {
        return [['mediamanager', 'read']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->runs->find($runId);
        if ($run === null) {
            return null;
        }

        return new RunProgress(
            (string) $run['status'],
            (int) $run['position'],
            (int) $run['total'] > 0 ? (int) $run['total'] : null,
            !\in_array($run['status'], MediaRuns::WORKING, true),
            (int) $run['background'] === 1,
            $run['background_error'] !== null ? (string) $run['background_error'] : null,
            null,
            (string) $run['created_at'],
            $run['finished_at'] !== null ? (string) $run['finished_at'] : null
        );
    }

    public function workStep(int $runId, string $status): int
    {
        return $this->runs->locked($runId, function () use ($runId): int {
            $run = $this->runs->find($runId);
            if ($run === null || (int) $run['background'] !== 1) {
                return 0;
            }
            $context = $this->users->context(
                $run['user_id'] === null ? null : (int) $run['user_id'],
                $run['token_id'] === null ? null : (int) $run['token_id']
            );
            if (!$context->isAllowed('mediamanager', $run['type'] === MediaRuns::THUMBNAILS ? 'update' : 'delete')) {
                throw new ProblemException(409, 'Conflict', 'The user of the run may no longer do this.', extensions: ['code' => 'privilege_missing']);
            }

            return $this->users->actAs($context, fn (): int => match ($run['status']) {
                MediaRuns::SEARCHING, MediaRuns::RECHECKING => $this->search($run),
                MediaRuns::APPLYING => $run['type'] === MediaRuns::TRASH ? $this->delete($runId) : $this->move($runId),
                MediaRuns::UNDOING => $this->undo($runId),
                MediaRuns::RUNNING => $this->createThumbnails($run),
                default => 0,
            });
        });
    }

    /**
     * Searches the next tables; the cursor is the table (and row) being searched.
     *
     * @param array<string, mixed> $run
     */
    private function search(array $run): int
    {
        $runId = (int) $run['id'];
        $tables = $this->scanner->tables();
        $positions = array_values($this->positions->positions());
        $table = $run['cursor_table'] === null ? null : (string) $run['cursor_table'];
        $row = $run['cursor_id'] === null ? null : (int) $run['cursor_id'];
        // The table may be gone meanwhile: go on with the one after it
        $remaining = array_values(array_filter($tables, static fn (string $name): bool => $table === null || strcmp($name, $table) >= 0));
        if ($remaining !== [] && $remaining[0] !== $table) {
            $row = null;
        }
        $end = microtime(true) + self::SECONDS;
        $work = 0;
        while ($remaining !== [] && microtime(true) < $end) {
            $found = $this->scanner->scan($remaining[0], $positions, $row);
            $this->runs->markUsed($runId, $found['stems'], $found['ids'], $remaining[0]);
            $row = $found['next'];
            if ($row === null) {
                array_shift($remaining);
            }
            $this->runs->saveSearch($runId, $remaining[0] ?? null, $row, \count($tables) - \count($remaining), \count($tables));
            ++$work;
        }
        if ($remaining !== []) {
            return $work;
        }
        if ($run['status'] === MediaRuns::SEARCHING) {
            $this->runs->searched($runId);
        } else {
            $this->runs->rechecked($runId);
        }

        return $work + 1;
    }

    private function move(int $runId): int
    {
        $moved = $this->runs->moveToTrash($runId, self::MOVE);
        if ($moved === 0) {
            $this->runs->advance($runId, MediaRuns::APPLYING, MediaRuns::DONE, false);
        }

        return $moved;
    }

    private function undo(int $runId): int
    {
        $moved = $this->runs->moveBack($runId, self::MOVE);
        if ($moved === 0) {
            $this->runs->advance($runId, MediaRuns::UNDOING, MediaRuns::UNDONE, false);
        }

        return $moved;
    }

    /**
     * Deletes the next media of the trash with the models, so that their files, thumbnails and free text fields go with
     * them and the events of plugins are fired.
     */
    private function delete(int $runId): int
    {
        $end = microtime(true) + self::SECONDS;
        $deleted = 0;
        while (microtime(true) < $end) {
            // Cancelled meanwhile: nothing more is deleted
            if ($this->runStatus($runId) !== MediaRuns::APPLYING) {
                return $deleted;
            }
            $mediaId = $this->runs->next($runId, 1)[0] ?? null;
            if ($mediaId === null) {
                $this->runs->advance($runId, MediaRuns::APPLYING, MediaRuns::DONE, false);

                return $deleted;
            }
            // First "failed": a file that ends the process must not be tried again and again
            $this->runs->result($runId, $mediaId, 'failed');
            $this->runs->progress($runId, 1);
            ++$deleted;
            try {
                $media = $this->models->find(Media::class, $mediaId);
                if (!$media instanceof Media || $media->getAlbumId() !== MediaLibrary::TRASH_ALBUM_ID) {
                    // Deleted or taken out of the trash
                    $this->runs->result($runId, $mediaId, 'changed');
                    continue;
                }
                $this->models->remove($media);
                $this->models->flush();
                $this->runs->result($runId, $mediaId, 'done');
            } catch (Throwable $exception) {
                $this->logger->error('Media manager: a medium of the trash could not be deleted.', ['run' => $runId, 'mediaId' => $mediaId, 'exception' => $exception]);
                if (!$this->models->isOpen()) {
                    return $deleted;
                }
            }
            $this->models->clear();
        }

        return $deleted;
    }

    /**
     * @param array<string, mixed> $run
     */
    private function createThumbnails(array $run): int
    {
        $runId = (int) $run['id'];
        $after = $run['cursor_id'] === null ? null : (int) $run['cursor_id'];
        $end = microtime(true) + self::SECONDS;
        $images = 0;
        while (microtime(true) < $end) {
            if ($this->runStatus($runId) !== MediaRuns::RUNNING) {
                return $images;
            }
            $after = $this->runs->nextImage($runId, (int) $run['album_id'], $after);
            if ($after === null) {
                $this->runs->advance($runId, MediaRuns::RUNNING, MediaRuns::DONE, false);

                return $images;
            }
            ++$images;
            try {
                $media = $this->models->find(Media::class, $after);
                // GD cannot read TIFF
                if ($media instanceof Media && !\in_array($media->getExtension(), ['tif', 'tiff'], true)) {
                    ($this->thumbnails)()->createMediaThumbnail($media, [], true);
                }
                $this->runs->imageDone($runId, $after);
            } catch (Throwable $exception) {
                $this->logger->warning('Media manager: thumbnails of an image could not be created.', ['run' => $runId, 'mediaId' => $after, 'exception' => $exception]);
                if (!$this->models->isOpen()) {
                    return $images;
                }
            }
            $this->models->clear();
        }

        return $images;
    }
}
