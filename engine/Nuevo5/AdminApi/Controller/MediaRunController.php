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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Media\MediaRuns;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs of the media manager (docs/admin-api/media.md): clean-up of unused media, deleting the media of the trash,
 * thumbnails. The background worker does the work ({@see \Nuevo5\AdminApi\Media\MediaBackgroundRunHandler}).
 *
 * A clean-up or an emptying of the trash changes nothing before somebody has seen the result of the search and
 * confirmed it with /apply.
 */
final class MediaRunController
{
    private const MAX_IDS = 1000;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const REMOVING = [MediaRuns::CLEANUP, MediaRuns::TRASH];

    public function __construct(private readonly Connection $connection, private readonly MediaRuns $runs, private readonly MediaLibrary $library, private readonly UsageCheck $usages)
    {
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/media/cleanup-runs', methods: ['GET'], name: 'media.cleanup.list', acl: 'mediamanager:read', query: ['limit'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => array_map($this->present(...), $this->runs->latest(self::REMOVING, QueryValue::int($request, 'limit', 10, 1, 50)))];
    }

    /**
     * Starts the search: {"type": "cleanup", "albumIds": null} or {"type": "trash", "mediaIds": null}; null: all.
     */
    #[AdminRoute(path: '/media/cleanup-runs', methods: ['POST'], name: 'media.cleanup.create', acl: 'mediamanager:delete')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $type = $body['type'] ?? null;
        $errors = MediaDetailController::unknown($body, ['type', $type === MediaRuns::TRASH ? 'mediaIds' : 'albumIds']);
        if (!\in_array($type, self::REMOVING, true)) {
            $errors[] = ['field' => 'type', 'code' => $type === null ? 'required' : 'option'];
        }
        $mediaIds = ($body['mediaIds'] ?? null) !== null && $type === MediaRuns::TRASH ? MediaDetailController::ids($body, self::MAX_IDS, $errors) : null;
        $albumIds = $type === MediaRuns::CLEANUP ? $this->albumIds($body['albumIds'] ?? null, $errors) : null;
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if ($type === MediaRuns::TRASH) {
            // The search of the run finds what the core and the tables of plugins need, but not what a plugin would answer
            $this->usages->assertComplete('media', $context);
        }
        $user = RunUsers::of($context);
        $runId = $type === MediaRuns::TRASH ? $this->runs->createTrash($mediaIds, $user) : $this->runs->createCleanup($albumIds, $user);

        return ResponseFactory::json($this->one($runId), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/cleanup-runs/{id}', methods: ['GET'], name: 'media.cleanup.detail', acl: 'mediamanager:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->one($this->id($request, self::REMOVING));
    }

    /**
     * Media of the run with what the search found and what happened to them.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/cleanup-runs/{id}/items', methods: ['GET'], name: 'media.cleanup.items', acl: 'mediamanager:read', requirements: self::ID, query: ['limit', 'page', 'q', 'result', 'state'])]
    public function items(Request $request, AdminApiContext $context): array
    {
        $runId = $this->id($request, self::REMOVING);
        $state = self::option($request, 'state', MediaRuns::STATES);
        $result = self::option($request, 'result', MediaRuns::RESULTS);
        $page = QueryValue::int($request, 'page', 1, 1, 100000);
        $limit = QueryValue::int($request, 'limit', 24, 1, 200);
        $found = $this->runs->items($runId, $state, $result, QueryValue::text($request, 'q', 100), $page, $limit);

        return [
            'data' => array_map(fn (array $row): array => [
                'mediaId' => (int) $row['media_id'],
                'name' => (string) $row['item_name'],
                'album' => $row['item_album'] !== null ? (string) $row['item_album'] : null,
                'fileSize' => (int) $row['item_size'],
                'state' => (string) $row['state'],
                'source' => $row['source'] !== null ? (string) $row['source'] : null,
                'selected' => (int) $row['selected'] === 1,
                'result' => \in_array($row['result'], MediaRuns::RESULTS, true) ? (string) $row['result'] : null,
                // Null if the medium was deleted
                'media' => $row['id'] !== null ? $this->library->present($row) : null,
            ], $found['items']),
            'meta' => ['total' => $found['total'], 'page' => $page, 'limit' => $limit],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/cleanup-runs/{id}/selection', methods: ['PUT'], name: 'media.cleanup.select', acl: 'mediamanager:delete', requirements: self::ID)]
    public function select(Request $request, AdminApiContext $context): array
    {
        $runId = $this->id($request, self::REMOVING);
        $body = JsonBody::decode($request);
        $errors = MediaDetailController::unknown($body, ['mediaIds', 'selected']);
        $ids = MediaDetailController::ids($body, self::MAX_IDS, $errors);
        $selected = $body['selected'] ?? null;
        if (!\is_bool($selected)) {
            $errors[] = ['field' => 'selected', 'code' => $selected === null ? 'required' : 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $this->runs->select($runId, $ids, $selected === true);

        return $this->one($runId);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/cleanup-runs/{id}/apply', methods: ['POST'], name: 'media.cleanup.apply', acl: 'mediamanager:delete', requirements: self::ID)]
    public function apply(Request $request, AdminApiContext $context): array
    {
        $runId = $this->id($request, self::REMOVING);
        if (($this->runs->find($runId)['type'] ?? null) === MediaRuns::TRASH) {
            $this->usages->assertComplete('media', $context);
        }
        $this->runs->confirm($runId, RunUsers::of($context));

        return $this->one($runId);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/cleanup-runs/{id}/undo', methods: ['POST'], name: 'media.cleanup.undo', acl: 'mediamanager:delete', requirements: self::ID)]
    public function undo(Request $request, AdminApiContext $context): array
    {
        $runId = $this->id($request, self::REMOVING);
        $this->runs->undo($runId, RunUsers::of($context));

        return $this->one($runId);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/cleanup-runs/{id}/cancel', methods: ['POST'], name: 'media.cleanup.cancel', acl: 'mediamanager:delete', requirements: self::ID)]
    public function cancel(Request $request, AdminApiContext $context): array
    {
        $runId = $this->id($request, self::REMOVING);
        $this->runs->cancel($runId);

        return $this->one($runId);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/cleanup-runs/{id}/resume', methods: ['POST'], name: 'media.cleanup.resume', acl: 'mediamanager:delete', requirements: self::ID)]
    public function resume(Request $request, AdminApiContext $context): array
    {
        $runId = $this->id($request, self::REMOVING);
        $this->runs->resume($runId, RunUsers::of($context));

        return $this->one($runId);
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/media/thumbnail-runs', methods: ['GET'], name: 'media.thumbnails.list', acl: 'mediamanager:read', query: ['limit'])]
    public function thumbnailRuns(Request $request, AdminApiContext $context): array
    {
        return ['data' => array_map($this->present(...), $this->runs->latest([MediaRuns::THUMBNAILS], QueryValue::int($request, 'limit', 10, 1, 50)))];
    }

    /**
     * Creates the thumbnails of an album again: {"albumId": 5}.
     */
    #[AdminRoute(path: '/media/thumbnail-runs', methods: ['POST'], name: 'media.thumbnails.create', acl: 'mediamanager:update')]
    public function createThumbnails(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $errors = MediaDetailController::unknown($body, ['albumId']);
        $albumId = $body['albumId'] ?? null;
        if (!\is_int($albumId)) {
            $errors[] = ['field' => 'albumId', 'code' => $albumId === null ? 'required' : 'type'];
        } elseif ($this->connection->fetchOne('SELECT 1 FROM s_media_album WHERE id = ?', [$albumId]) === false) {
            $errors[] = ['field' => 'albumId', 'code' => 'not_found'];
        } elseif ((string) $this->connection->fetchOne('SELECT thumbnail_size FROM s_media_album_settings WHERE albumID = ? ORDER BY id LIMIT 1', [$albumId]) === '') {
            $errors[] = ['field' => 'albumId', 'code' => 'no_sizes'];
        }
        if ($errors !== [] || !\is_int($albumId)) {
            throw ProblemException::invalidFields($errors);
        }

        return ResponseFactory::json($this->one($this->runs->createThumbnails($albumId, RunUsers::of($context))), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/thumbnail-runs/{id}/cancel', methods: ['POST'], name: 'media.thumbnails.cancel', acl: 'mediamanager:update', requirements: self::ID)]
    public function cancelThumbnails(Request $request, AdminApiContext $context): array
    {
        $runId = $this->id($request, [MediaRuns::THUMBNAILS]);
        $this->runs->cancel($runId);

        return $this->one($runId);
    }

    /**
     * @param list<string> $types
     */
    private function id(Request $request, array $types): int
    {
        $runId = (int) $request->attributes->get('id');
        if (!\in_array($this->runs->find($runId)['type'] ?? null, $types, true)) {
            throw ProblemException::notFound('Unknown run.');
        }

        return $runId;
    }

    /**
     * @return array<string, mixed>
     */
    private function one(int $runId): array
    {
        return $this->present($this->runs->find($runId) ?? throw ProblemException::notFound('Unknown run.'));
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    private function present(array $run): array
    {
        $counts = $this->runs->counts((int) $run['id']);

        return [
            'id' => (int) $run['id'],
            'type' => (string) $run['type'],
            'status' => (string) $run['status'],
            'userName' => (string) $run['user_name'],
            'createdAt' => (string) $run['created_at'],
            'finishedAt' => $run['finished_at'] !== null ? (string) $run['finished_at'] : null,
            'albumId' => $run['album_id'] !== null ? (int) $run['album_id'] : null,
            'done' => (int) $run['position'],
            'total' => (int) $run['total'],
            'counts' => $counts,
            'undoable' => $run['type'] === MediaRuns::CLEANUP && $counts['results']['done'] > 0 && \in_array($run['status'], [MediaRuns::DONE, MediaRuns::CANCELLED], true),
        ] + BackgroundRuns::present($run);
    }

    /**
     * Albums that take part in the clean-up; null: all of them.
     *
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<int>|null
     */
    private function albumIds(mixed $input, array &$errors): ?array
    {
        if ($input === null) {
            return null;
        }
        if (!\is_array($input) || !array_is_list($input) || $input === [] || \count($input) > self::MAX_IDS || array_filter($input, static fn (mixed $id): bool => !\is_int($id)) !== []) {
            $errors[] = ['field' => 'albumIds', 'code' => 'invalid'];

            return null;
        }
        $ids = array_values(array_unique($input));
        $found = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_media_album WHERE id IN (?) AND garbage_collectable = 1 AND id <> ' . MediaLibrary::TRASH_ALBUM_ID,
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        if ((int) $found !== \count($ids)) {
            $errors[] = ['field' => 'albumIds', 'code' => 'not_collectable'];
        }

        return $ids;
    }

    /**
     * @param list<string> $options
     */
    private static function option(Request $request, string $name, array $options): ?string
    {
        $value = QueryValue::text($request, $name, 20);
        if ($value !== null && !\in_array($value, $options, true)) {
            throw ProblemException::badRequest(sprintf('"%s" must be one of: %s.', $name, implode(', ', $options)));
        }

        return $value;
    }
}
