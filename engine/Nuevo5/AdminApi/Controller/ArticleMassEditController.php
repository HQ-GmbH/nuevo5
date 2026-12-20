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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use JsonException;
use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Article\ArticleMassEditor;
use Nuevo5\AdminApi\Article\MassEditOperation;
use Nuevo5\AdminApi\Article\MassEditOperations;
use Nuevo5\AdminApi\Article\MassEditRunCleaner;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Filter\ConditionGroup;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Mass editing of the article overview (step C3c12, docs/BACKEND-ARCHITEKTUR.md), in place of "Mehrfachänderung"
 * of the Ext JS module (Shopware_Controllers_Backend_ArticleList::batchAction, BatchProcess, backups in
 * s_multi_edit_backup).
 *
 * Rows are the variants of a filter of the filter builder (with "mainVariantsOnly" only main variants, as the list
 * without "Varianten anzeigen") or chosen variants of the list. A run fixes its rows when it is created; its steps
 * (POST …/runs/{id}/step) then change "limit" rows each, so that the browser can show the progress and pause (as the
 * generation of variants, C3c6; the queue of the core follows with C4). Every row is saved through the REST resources
 * ({@see ArticleMassEditor}), and the values before the change are kept per row. Restoring writes them back, also in
 * steps, the last changed row first.
 *
 * Privileges of the resource "articlelist" as in the Ext JS module: fields, preview and runs "read"; running
 * "doMultiEdit" and, as saving articles, "article"/"save"; restoring "doBackup" and "article"/"save"; deleting a
 * run with its backup "doBackup". A run can only be worked on by one request at a time (409, "busy"). Old runs are
 * deleted after the retention period of the basic settings ({@see MassEditRunCleaner}).
 *
 * Row states: 0 open, 1 changed, 2 failed, 3 restored, 4 unchanged (nothing to change), 5 restoring failed.
 */
final class ArticleMassEditController
{
    public const RUNS = 's_nuevo5_article_mass_edit_runs';

    public const ITEMS = 's_nuevo5_article_mass_edit_items';

    /**
     * Name of the lock of a run (with its ID), also taken by {@see MassEditRunCleaner}.
     */
    public const LOCK_PREFIX = 'nuevo5_article_mass_edit_';

    /**
     * Rows of one run (the Ext JS module had no limit).
     */
    public const MAX_ROWS = 50000;

    /**
     * Variants chosen in the list (the list shows at most 500 per page).
     */
    public const MAX_SELECTION = 1000;

    public const DEFAULT_STEP = 20;

    public const MAX_STEP = 100;

    public const SAMPLE = 10;

    public const STATE_OPEN = 0;
    public const STATE_DONE = 1;
    public const STATE_FAILED = 2;
    public const STATE_RESTORED = 3;
    public const STATE_UNCHANGED = 4;
    public const STATE_RESTORE_FAILED = 5;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const RUN_LIST = 50;

    private const ITEM_LIST = 100;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ArticleMassEditor $editor,
        private readonly ArticleFilterFields $filterFields,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Fields that can be changed, the customer groups for prices and the limits.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/mass-edit/fields', methods: ['GET'], name: 'articles.mass_edit.fields', acl: 'articlelist:read')]
    public function fields(Request $request, AdminApiContext $context): array
    {
        $taxInputs = ArticlePriceRows::taxInputs($this->connection);

        return [
            'fields' => MassEditOperations::describe($this->editor->attributeFields($context->getIdentity()->locale ?? null)),
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description'], 'taxInput' => $taxInputs[(string) $row['groupkey']] ?? false],
                $this->connection->fetchAllAssociative('SELECT groupkey, description FROM s_core_customergroups ORDER BY id')
            ),
            'requiredCustomerGroups' => ArticlePriceRows::requiredGroups($this->connection),
            'maxOperations' => MassEditOperations::MAX_OPERATIONS,
            'maxRows' => self::MAX_ROWS,
            'maxSelection' => self::MAX_SELECTION,
            'maxStep' => self::MAX_STEP,
            'canRun' => $context->isAllowed('articlelist', 'doMultiEdit') && $context->isAllowed('article', 'save'),
            'canRestore' => $context->isAllowed('articlelist', 'doBackup') && $context->isAllowed('article', 'save'),
            'canDelete' => $context->isAllowed('articlelist', 'doBackup'),
        ];
    }

    /**
     * Number of rows and articles of a filter or choice and, with "operations", what changes in the first rows.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/mass-edit/preview', methods: ['POST'], name: 'articles.mass_edit.preview', acl: 'articlelist:read')]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        self::refuseUnknown($body, ['conditions', 'mainVariantsOnly', 'variantIds', 'operations']);
        $source = $this->source($body);
        $operations = \array_key_exists('operations', $body) ? $this->editor->checkOperations($body['operations']) : [];

        $count = $this->editor->count($source['conditions'], $source['mainVariantsOnly'], $source['variantIds']);
        $sample = [];
        $articles = [];
        foreach ($this->editor->targets($source['conditions'], $source['mainVariantsOnly'], $source['variantIds'], self::SAMPLE - 1) as $target) {
            $first = !isset($articles[$target['articleId']]);
            $articles[$target['articleId']] = true;
            $row = $this->editor->preview($target['variantId'], $first, $operations);
            if ($row !== null) {
                $sample[] = ['variantId' => $target['variantId'], 'articleId' => $target['articleId']] + $row;
            }
        }

        return [
            'variants' => $count['variants'],
            'articles' => $count['articles'],
            'tooMany' => $count['variants'] > self::MAX_ROWS,
            'sample' => $sample,
        ];
    }

    /**
     * Runs, newest first (at most 50).
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/articles/mass-edit/runs', methods: ['GET'], name: 'articles.mass_edit.runs', acl: 'articlelist:read')]
    public function runs(Request $request, AdminApiContext $context): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM ' . self::RUNS . " WHERE type = 'mass_edit' ORDER BY id DESC LIMIT " . self::RUN_LIST);

        return ['items' => array_map(fn (array $row): array => $this->present($row, $context), $rows)];
    }

    /**
     * Creates a run: checks the operations, fixes the rows of the filter or choice and answers 201 with the run.
     * The rows are changed by the steps.
     */
    #[AdminRoute(path: '/articles/mass-edit/runs', methods: ['POST'], name: 'articles.mass_edit.runs.create', acl: 'articlelist:doMultiEdit')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        self::requireSave($context);
        $body = JsonBody::decode($request);
        self::refuseUnknown($body, ['conditions', 'mainVariantsOnly', 'variantIds', 'operations']);
        $source = $this->source($body);
        $operations = $this->editor->checkOperations($body['operations'] ?? null);

        $targets = $this->editor->targets($source['conditions'], $source['mainVariantsOnly'], $source['variantIds'], self::MAX_ROWS);
        if ($targets === []) {
            throw self::conflict('No article matches.', 'no_rows');
        }
        if (\count($targets) > self::MAX_ROWS) {
            throw self::conflict(sprintf('A run changes at most %d rows; narrow the filter.', self::MAX_ROWS), 'too_many', ['maxRows' => self::MAX_ROWS]);
        }

        $identity = $context->getIdentity();
        $userId = (int) ($identity->id ?? 0);
        $this->connection->beginTransaction();
        try {
            $this->connection->insert(self::RUNS, [
                'user_id' => $context->getIntegrationTokenId() === null && $userId > 0 ? $userId : null,
                'user_name' => mb_substr((string) ($identity->name ?? $identity->username ?? ''), 0, 255),
                'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                'status' => 'open',
                'source' => self::json($source['stored']),
                'operations' => self::json(array_map(static fn (MassEditOperation $operation): array => $operation->toArray(), $operations)),
                'total' => \count($targets),
            ]);
            $runId = (int) $this->connection->lastInsertId();
            $articles = [];
            foreach (array_chunk($targets, 500, true) as $chunk) {
                $values = [];
                $parameters = [];
                foreach ($chunk as $position => $target) {
                    $values[] = '(?, ?, ?, ?, ?)';
                    array_push($parameters, $runId, $position, $target['variantId'], $target['articleId'], isset($articles[$target['articleId']]) ? 0 : 1);
                    $articles[$target['articleId']] = true;
                }
                $this->connection->executeStatement(
                    'INSERT INTO ' . self::ITEMS . ' (run_id, position, variant_id, article_id, article_first) VALUES ' . implode(', ', $values),
                    $parameters
                );
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return ResponseFactory::json($this->present($this->run($runId), $context), Response::HTTP_CREATED);
    }

    /**
     * A run with its counts, the failed rows and the rows with hints (graduated prices not lower than the step before).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/mass-edit/runs/{id}', methods: ['GET'], name: 'articles.mass_edit.runs.detail', acl: 'articlelist:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        $run = $this->run((int) $request->attributes->get('id'));
        $items = $this->connection->fetchAllAssociative(
            'SELECT i.variant_id, i.state, i.errors, i.warnings, d.ordernumber, a.name
             FROM ' . self::ITEMS . ' i
             LEFT JOIN s_articles_details d ON d.id = i.variant_id
             LEFT JOIN s_articles a ON a.id = d.articleID
             WHERE i.run_id = ? AND (i.state IN (?, ?) OR i.warnings IS NOT NULL)
             ORDER BY i.position
             LIMIT ' . (2 * self::ITEM_LIST),
            [(int) $run['id'], self::STATE_FAILED, self::STATE_RESTORE_FAILED]
        );
        $failed = [];
        $warnings = [];
        foreach ($items as $item) {
            $entry = ['variantId' => (int) $item['variant_id'], 'number' => $item['ordernumber'] !== null ? (string) $item['ordernumber'] : null, 'name' => $item['name'] !== null ? (string) $item['name'] : null];
            if (\in_array((int) $item['state'], [self::STATE_FAILED, self::STATE_RESTORE_FAILED], true) && \count($failed) < self::ITEM_LIST) {
                $failed[] = $entry + ['restore' => (int) $item['state'] === self::STATE_RESTORE_FAILED, 'errors' => self::decode($item['errors'])];
            }
            if ($item['warnings'] !== null && \count($warnings) < self::ITEM_LIST) {
                $warnings[] = $entry + ['warnings' => self::decode($item['warnings'])];
            }
        }

        return $this->present($run, $context) + ['failedItems' => $failed, 'warningItems' => $warnings];
    }

    /**
     * One step of a run: changes the next "limit" open rows (default 20, at most 100) and answers with the run.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/mass-edit/runs/{id}/step', methods: ['POST'], name: 'articles.mass_edit.runs.step', acl: 'articlelist:doMultiEdit', requirements: self::ID)]
    public function step(Request $request, AdminApiContext $context): array
    {
        self::requireSave($context);
        $limit = self::limit(JsonBody::decode($request));
        $runId = (int) $request->attributes->get('id');

        return $this->locked($runId, function () use ($runId, $limit, $context): array {
            $run = $this->run($runId);
            if ($run['status'] !== 'open') {
                throw self::conflict('The run is finished or being restored.', 'closed');
            }
            try {
                $operations = $this->editor->checkOperations(json_decode((string) $run['operations'], true, 64, JSON_THROW_ON_ERROR));
            } catch (ProblemException|JsonException) {
                // e.g. a free text field or a manufacturer was deleted in the meantime
                throw self::conflict('The changes of the run are no longer valid.', 'operations_invalid');
            }

            $items = $this->connection->fetchAllAssociative(
                'SELECT position, variant_id, article_first FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT ' . $limit,
                [$runId, self::STATE_OPEN]
            );
            foreach ($items as $item) {
                try {
                    $result = $this->editor->apply((int) $item['variant_id'], (int) $item['article_first'] === 1, $operations);
                } catch (Throwable $exception) {
                    $this->logger->error('Mass editing of articles: a row could not be saved.', ['run' => $runId, 'variant' => (int) $item['variant_id'], 'exception' => $exception]);
                    $result = ['state' => 'failed', 'backup' => null, 'errors' => [['field' => '', 'code' => 'error']], 'warnings' => []];
                }
                $this->connection->update(self::ITEMS, [
                    'state' => match ($result['state']) {
                        'done' => self::STATE_DONE,
                        'unchanged' => self::STATE_UNCHANGED,
                        default => self::STATE_FAILED,
                    },
                    'backup' => $result['backup'] !== null ? self::json($result['backup']) : null,
                    'errors' => $result['errors'] !== [] ? self::json($result['errors']) : null,
                    'warnings' => $result['warnings'] !== [] ? self::json($result['warnings']) : null,
                ], ['run_id' => $runId, 'position' => (int) $item['position']]);
                if (!$this->models->isOpen()) {
                    // The entity manager is closed after a database error; the next request continues
                    break;
                }
            }
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ?', [$runId, self::STATE_OPEN]) === 0) {
                $this->finish($runId, 'done');
            }

            return $this->present($this->run($runId), $context) + ['processed' => \count($items)];
        });
    }

    /**
     * One step of restoring: writes back the values before the change of the next "limit" changed rows, the last
     * changed row first. The run cannot be continued afterwards.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/mass-edit/runs/{id}/restore', methods: ['POST'], name: 'articles.mass_edit.runs.restore', acl: 'articlelist:doBackup', requirements: self::ID)]
    public function restore(Request $request, AdminApiContext $context): array
    {
        self::requireSave($context);
        $limit = self::limit(JsonBody::decode($request));
        $runId = (int) $request->attributes->get('id');

        return $this->locked($runId, function () use ($runId, $limit, $context): array {
            $run = $this->run($runId);
            if ($run['status'] === 'restored') {
                throw self::conflict('The run is restored already.', 'restored');
            }
            if ($run['status'] !== 'restoring') {
                $this->connection->update(self::RUNS, ['status' => 'restoring', 'finished_at' => null], ['id' => $runId]);
            }
            $items = $this->connection->fetchAllAssociative(
                'SELECT position, variant_id, backup FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position DESC LIMIT ' . $limit,
                [$runId, self::STATE_DONE]
            );
            foreach ($items as $item) {
                $backup = self::decode($item['backup']);
                try {
                    $errors = $this->editor->restore((int) $item['variant_id'], $backup);
                } catch (Throwable $exception) {
                    $this->logger->error('Mass editing of articles: a row could not be restored.', ['run' => $runId, 'variant' => (int) $item['variant_id'], 'exception' => $exception]);
                    $errors = [['field' => '', 'code' => 'error']];
                }
                $this->connection->update(self::ITEMS, [
                    'state' => $errors === [] ? self::STATE_RESTORED : self::STATE_RESTORE_FAILED,
                    'errors' => $errors !== [] ? self::json($errors) : null,
                ], ['run_id' => $runId, 'position' => (int) $item['position']]);
                if (!$this->models->isOpen()) {
                    break;
                }
            }
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ?', [$runId, self::STATE_DONE]) === 0) {
                $this->finish($runId, 'restored');
            }

            return $this->present($this->run($runId), $context) + ['processed' => \count($items)];
        });
    }

    /**
     * Deletes a run with its backup (as deleting a backup in the Ext JS module).
     */
    #[AdminRoute(path: '/articles/mass-edit/runs/{id}', methods: ['DELETE'], name: 'articles.mass_edit.runs.delete', acl: 'articlelist:doBackup', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $runId = (int) $request->attributes->get('id');
        $this->locked($runId, function () use ($runId): array {
            $this->run($runId);
            $this->connection->delete(self::ITEMS, ['run_id' => $runId]);
            $this->connection->delete(self::RUNS, ['id' => $runId]);

            return [];
        });

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Filter or choice of a request body; "stored" is kept with the run for display.
     *
     * @param array<string, mixed> $body
     *
     * @return array{conditions: ConditionGroup|null, mainVariantsOnly: bool, variantIds: list<int>|null, stored: array<string, mixed>}
     */
    private function source(array $body): array
    {
        if (\array_key_exists('variantIds', $body)) {
            $ids = $body['variantIds'];
            if (\array_key_exists('conditions', $body)) {
                throw ProblemException::invalidFields([['field' => 'conditions', 'code' => 'unknown']]);
            }
            if (!\is_array($ids) || !array_is_list($ids) || $ids === [] || \count($ids) > self::MAX_SELECTION) {
                throw ProblemException::invalidFields([['field' => 'variantIds', 'code' => \is_array($ids) && \count($ids) > self::MAX_SELECTION ? 'length' : 'type']]);
            }
            $checked = [];
            foreach ($ids as $index => $id) {
                if (!\is_int($id) || $id < 1) {
                    throw ProblemException::invalidFields([['field' => 'variantIds.' . $index, 'code' => 'type']]);
                }
                $checked[$id] = $id;
            }

            return ['conditions' => null, 'mainVariantsOnly' => false, 'variantIds' => array_values($checked), 'stored' => ['variants' => \count($checked)]];
        }

        $mainVariantsOnly = $body['mainVariantsOnly'] ?? false;
        if (!\is_bool($mainVariantsOnly)) {
            throw ProblemException::invalidFields([['field' => 'mainVariantsOnly', 'code' => 'type']]);
        }
        if (!\array_key_exists('conditions', $body)) {
            throw ProblemException::invalidFields([['field' => 'conditions', 'code' => 'required']]);
        }
        $conditions = $this->filterFields->check($body['conditions']);

        return ['conditions' => $conditions, 'mainVariantsOnly' => $mainVariantsOnly, 'variantIds' => null, 'stored' => ['conditions' => $conditions->toArray(), 'mainVariantsOnly' => $mainVariantsOnly]];
    }

    /**
     * Runs $work while holding the lock of the run (one request at a time per run).
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function locked(int $runId, callable $work): mixed
    {
        $name = self::LOCK_PREFIX . $runId;
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 0)', [$name]) !== 1) {
            throw self::conflict('The run is being worked on by another request.', 'busy');
        }
        try {
            return $work();
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function run(int $id): array
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::RUNS . " WHERE id = ? AND type = 'mass_edit'", [$id]);
        if ($run === false) {
            throw ProblemException::notFound('Unknown run.');
        }

        return $run;
    }

    private function finish(int $runId, string $status): void
    {
        $this->connection->update(self::RUNS, ['status' => $status, 'finished_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s')], ['id' => $runId]);
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    private function present(array $run, AdminApiContext $context): array
    {
        $counts = array_fill_keys(['open', 'done', 'failed', 'restored', 'unchanged', 'restoreFailed'], 0);
        $names = [self::STATE_OPEN => 'open', self::STATE_DONE => 'done', self::STATE_FAILED => 'failed', self::STATE_RESTORED => 'restored', self::STATE_UNCHANGED => 'unchanged', self::STATE_RESTORE_FAILED => 'restoreFailed'];
        foreach ($this->connection->fetchAllKeyValue('SELECT state, COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? GROUP BY state', [(int) $run['id']]) as $state => $count) {
            $name = $names[(int) $state] ?? null;
            if ($name !== null) {
                $counts[$name] = (int) $count;
            }
        }
        $warnings = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? AND warnings IS NOT NULL', [(int) $run['id']]);
        $status = (string) $run['status'];

        return [
            'id' => (int) $run['id'],
            'status' => $status,
            'createdAt' => self::dateTime($run['created_at']),
            'finishedAt' => self::dateTime($run['finished_at']),
            'userName' => (string) $run['user_name'],
            'source' => self::decode($run['source']),
            'operations' => self::decode($run['operations']),
            'total' => (int) $run['total'],
            'counts' => $counts,
            'warnings' => $warnings,
            'canContinue' => $status === 'open' && $counts['open'] > 0 && $context->isAllowed('articlelist', 'doMultiEdit') && $context->isAllowed('article', 'save'),
            'canRestore' => $status !== 'restored' && ($counts['done'] > 0 || $status === 'restoring') && $context->isAllowed('articlelist', 'doBackup') && $context->isAllowed('article', 'save'),
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function limit(array $body): int
    {
        self::refuseUnknown($body, ['limit']);
        $limit = $body['limit'] ?? self::DEFAULT_STEP;
        if (!\is_int($limit) || $limit < 1 || $limit > self::MAX_STEP) {
            throw ProblemException::invalidFields([['field' => 'limit', 'code' => 'type']]);
        }

        return $limit;
    }

    /**
     * Saving articles needs "article"/"save" in addition to the privilege of the article overview, as in the Ext JS
     * backend (privilege requirements of articlelist/doMultiEdit, migration 1632).
     */
    private static function requireSave(AdminApiContext $context): void
    {
        if (!$context->isAllowed('article', 'save')) {
            throw ProblemException::forbidden('Changing articles needs the privilege article/save.');
        }
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $allowed
     */
    private static function refuseUnknown(array $body, array $allowed): void
    {
        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, $allowed, true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    private static function conflict(string $detail, string $code, array $extra = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code] + $extra);
    }

    /**
     * @param array<mixed> $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(mixed $value): array
    {
        if (!\is_string($value) || $value === '') {
            return [];
        }
        $data = json_decode($value, true);

        return \is_array($data) ? $data : [];
    }

    private static function dateTime(mixed $value): ?string
    {
        $date = \is_string($value) ? date_create_immutable($value) : false;

        return $date === false ? null : $date->format(DATE_ATOM);
    }
}
