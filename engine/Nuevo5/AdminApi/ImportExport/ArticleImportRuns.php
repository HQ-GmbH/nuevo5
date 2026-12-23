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

namespace Nuevo5\AdminApi\ImportExport;

use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRunHandler;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\PluginSdk\Internal\RunOrigin;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * Runs of the article import (docs/ROADMAP.md, "Import und Export von Artikeln"):
 *
 * 1. Upload ({@see self::upload()}): the file is kept outside the web root; the answer names the columns, shows the
 *    first rows and proposes an assignment (columns named like the fields, e.g. from an export).
 * 2. Run ({@see self::create()}): assignment and options are checked, the rows of the file are taken into the run
 *    (cells of the assigned columns only) and the file is deleted. Status "checking".
 * 3. Test run ({@see self::check()}): in steps, every row is checked without saving: new, changed (with the changes),
 *    unchanged, error (field and reason), skipped. Then status "checked".
 * 4. Import after confirmation ({@see self::execute()}): in steps; rows with errors fail again, nothing of them is
 *    saved. With the option "backup" the values before the change are kept per row. Status "open", then "done".
 * 5. Restore ({@see self::restore()}): writes the backups back, the last row first, like the mass editing. New
 *    articles stay (delete them in the article overview).
 *
 * Each of the steps 3 to 5 runs in the background if the run is handed to the worker ({@see self::background()},
 * {@see BackgroundRuns}); the test run starts in the background when the run is created with $background.
 *
 * Row states (column "state"): those of the mass editing ({@see ArticleMassEditController}) and 6 created,
 * 7 skipped. Test run (column "plan"): {@see ArticleImporter::PLAN_NEW} … PLAN_SKIP.
 */
final class ArticleImportRuns implements BackgroundRunHandler, RunProgressProvider
{
    public const STATE_CREATED = 6;

    public const STATE_SKIPPED = 7;

    public const DEFAULT_STEP = 25;

    public const MAX_STEP = 200;

    public const SAMPLE_ROWS = 5;

    public const ROW_PAGE = 50;

    /**
     * Default options of a file: CSV separator, character set and decimal separator; "emptyCells" keep or clear;
     * create new articles; update existing ones; keep a backup for restoring.
     */
    public const DEFAULT_OPTIONS = [
        'delimiter' => ';',
        'encoding' => 'UTF-8',
        'decimal' => ',',
        'emptyCells' => 'keep',
        'create' => true,
        'update' => true,
        'backup' => true,
    ];

    private const PLANS = [
        ArticleImporter::PLAN_NEW => 'new',
        ArticleImporter::PLAN_CHANGE => 'change',
        ArticleImporter::PLAN_UNCHANGED => 'unchanged',
        ArticleImporter::PLAN_ERROR => 'error',
        ArticleImporter::PLAN_SKIP => 'skip',
    ];

    private const STATES = [
        ArticleMassEditController::STATE_OPEN => 'open',
        ArticleMassEditController::STATE_DONE => 'changed',
        ArticleMassEditController::STATE_FAILED => 'failed',
        ArticleMassEditController::STATE_RESTORED => 'restored',
        ArticleMassEditController::STATE_UNCHANGED => 'unchanged',
        ArticleMassEditController::STATE_RESTORE_FAILED => 'restoreFailed',
        self::STATE_CREATED => 'created',
        self::STATE_SKIPPED => 'skipped',
    ];

    private const INSERT_CHUNK = 200;

    public function __construct(
        private readonly RunStore $store,
        private readonly ModelManager $models,
        private readonly ArticleImporter $importer,
        private readonly ImportExportFiles $files,
        private readonly ImportExportSettings $settings,
        private readonly LoggerInterface $logger,
        private readonly RunOrigin $origin,
    ) {
    }

    public function settings(): ImportExportSettings
    {
        return $this->settings;
    }

    /**
     * Keeps an uploaded file of $owner and reads its columns ({@see self::analyze()}).
     *
     * @return array<string, mixed>
     */
    public function upload(string $path, string $originalName, string $owner, bool $move): array
    {
        $format = TableReader::formatOf($originalName);
        if ($format === null) {
            throw new ProblemException(422, 'Unprocessable Content', 'Only CSV and XLSX files can be imported.', 'about:blank', [], null, ['code' => 'format']);
        }
        $size = @filesize($path);
        if ($size === false || $size > $this->settings->maxFileSize()) {
            throw new ProblemException(413, 'Content Too Large', 'The file is larger than the limit of the basic settings.', 'about:blank', [], null, ['code' => 'size', 'limit' => $this->settings->maxFileSize()]);
        }
        $options = $format === 'csv' ? TableReader::detect($path) : [];
        $id = $this->files->storeUpload($path, $originalName, $format, $owner, $move);

        try {
            return $this->analyze($id, $owner, $options);
        } catch (ProblemException $exception) {
            $this->files->deleteUpload($id);
            throw $exception;
        }
    }

    /**
     * Columns, first rows and a proposed assignment of an upload, read with the given CSV options.
     *
     * @return array{fileId: string, name: string, format: string, options: array{delimiter: string, encoding: string}, headers: list<string>, sample: list<list<string|null>>, mapping: array<string, string>}
     */
    public function analyze(string $fileId, string $owner, mixed $input): array
    {
        $upload = $this->files->upload($fileId, $owner) ?? throw ProblemException::notFound('Unknown file.');
        $options = self::options(\is_array($input) ? $input : [], $upload['format'], ['delimiter', 'encoding']);
        $headers = [];
        $sample = [];
        try {
            foreach (TableReader::rows($upload['path'], $upload['format'], $options['delimiter'], $options['encoding'], PHP_INT_MAX, $this->settings->maxFileSize()) as $cells) {
                if ($headers === []) {
                    $headers = array_map(static fn (mixed $cell): string => trim(self::display($cell) ?? ''), $cells);
                    continue;
                }
                $sample[] = array_map(self::display(...), $cells);
                if (\count($sample) >= self::SAMPLE_ROWS) {
                    break;
                }
            }
        } catch (TableException $exception) {
            throw self::fileProblem($exception);
        }

        $fields = $this->importer->fields();
        $mapping = [];
        foreach ($headers as $header) {
            foreach (array_keys($fields) as $name) {
                if ($header !== '' && strcasecmp($header, $name) === 0 && !isset($mapping[$name]) && \count(array_keys($headers, $header, true)) === 1) {
                    $mapping[$name] = $header;
                }
            }
        }

        return [
            'fileId' => $fileId,
            'name' => $upload['name'],
            'format' => $upload['format'],
            'options' => ['delimiter' => $options['delimiter'], 'encoding' => $options['encoding']],
            'headers' => $headers,
            'sample' => $sample,
            'mapping' => $mapping,
        ];
    }

    /**
     * Creates a run from an upload: checks assignment (field => column header) and options, takes the rows into the
     * run and deletes the file. Answers the id of the run.
     */
    public function create(string $fileId, string $owner, mixed $mapping, mixed $input, ?int $userId, string $userName, bool $background = false): int
    {
        $upload = $this->files->upload($fileId, $owner) ?? throw ProblemException::notFound('Unknown file.');
        $options = self::options(\is_array($input) ? $input : [], $upload['format'], array_keys(self::DEFAULT_OPTIONS));
        $fields = $this->importer->fields();
        $connection = $this->store->connection();

        try {
            $rows = TableReader::rows($upload['path'], $upload['format'], $options['delimiter'], $options['encoding'], $this->settings->maxImportRows(), $this->settings->maxFileSize());
        } catch (TableException $exception) {
            throw self::fileProblem($exception);
        }
        $runId = null;
        $connection->beginTransaction();
        try {
            $columns = null;
            $numbers = [];
            $batch = [];
            $position = 0;
            foreach ($rows as $line => $cells) {
                if ($columns === null) {
                    $columns = self::columns($mapping, array_map(static fn (mixed $cell): string => trim(self::display($cell) ?? ''), $cells), $fields);
                    $runId = $this->store->insert(RunStore::TYPE_IMPORT, 'checking', [
                        'file' => $upload['name'],
                        'format' => $upload['format'],
                        'mapping' => array_map(static fn (array $column): string => $column['header'], $columns),
                        'options' => $options,
                    ], 0, $userId, $userName);
                    continue;
                }
                $data = ['line' => $line, 'cells' => []];
                foreach ($columns as $name => $column) {
                    $data['cells'][$name] = self::store($cells[$column['index']] ?? null);
                }
                $number = \is_scalar($data['cells'][ArticleTableFields::KEY] ?? null) ? mb_strtolower(trim((string) $data['cells'][ArticleTableFields::KEY])) : '';
                $duplicate = $number !== '' && isset($numbers[$number]);
                $numbers[$number] = true;
                $batch[] = [$position++, $data, $duplicate];
                if (\count($batch) >= self::INSERT_CHUNK) {
                    $this->insertItems((int) $runId, $batch);
                    $batch = [];
                }
            }
            if ($runId === null) {
                throw new TableException('empty', 'The file is empty.');
            }
            $this->insertItems($runId, $batch);
            if ($position === 0) {
                throw new TableException('empty', 'The file has no rows below the header.');
            }
            $connection->update(ArticleMassEditController::RUNS, ['total' => $position], ['id' => $runId]);
            $connection->commit();
        } catch (TableException $exception) {
            $connection->rollBack();
            throw self::fileProblem($exception);
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
        $this->files->deleteUpload($fileId);
        if ($background) {
            BackgroundRuns::hand($connection, $runId, true);
        }

        return $runId;
    }

    /**
     * One step of the test run: checks the next $limit rows without saving.
     *
     * @return int rows checked
     */
    public function check(int $runId, int $limit): int
    {
        return $this->store->locked($runId, function () use ($runId, $limit): int {
            $run = $this->store->run($runId, RunStore::TYPE_IMPORT);
            if ($run['status'] !== 'checking') {
                throw RunStore::conflict('The test run of this import is finished.', 'closed');
            }
            $source = RunStore::decode($run['source']);
            $options = self::storedOptions($source);
            $fields = $this->importer->fields();
            $connection = $this->store->connection();
            $items = $connection->fetchAllAssociative(
                'SELECT position, data FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND plan IS NULL ORDER BY position LIMIT ' . $limit,
                [$runId]
            );
            $this->importer->beginStep(self::numbers($items));
            // The results of the step are written in one transaction (the test run saves nothing else)
            $connection->beginTransaction();
            try {
                foreach ($items as $item) {
                    $this->checkItem($runId, $item, $options, $fields);
                }
                $connection->commit();
            } catch (Throwable $exception) {
                $connection->rollBack();
                throw $exception;
            }
            if ($connection->fetchOne('SELECT 1 FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND plan IS NULL LIMIT 1', [$runId]) === false) {
                $this->store->status($runId, 'checked');
            }

            return \count($items);
        });
    }

    /**
     * One step of the import after the test run: saves the next $limit open rows.
     *
     * @return int rows worked on
     */
    public function execute(int $runId, int $limit): int
    {
        return $this->store->locked($runId, function () use ($runId, $limit): int {
            $run = $this->store->run($runId, RunStore::TYPE_IMPORT);
            if ($run['status'] === 'checking') {
                throw RunStore::conflict('The test run must be finished first.', 'not_checked');
            }
            if ($run['status'] === 'checked') {
                $this->store->status($runId, 'open');
            } elseif ($run['status'] !== 'open') {
                throw RunStore::conflict('The import is finished or being restored.', 'closed');
            }
            $source = RunStore::decode($run['source']);
            $options = self::storedOptions($source);
            $backup = (bool) ($source['options']['backup'] ?? true);
            $fields = $this->importer->fields();
            $connection = $this->store->connection();
            $items = $connection->fetchAllAssociative(
                'SELECT position, data FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT ' . $limit,
                [$runId, ArticleMassEditController::STATE_OPEN]
            );
            $this->importer->beginStep(self::numbers($items));
            // Each row is marked right after it is saved (not in one transaction): a step that stops in between
            // does not save a row twice
            foreach ($items as $item) {
                $position = (int) $item['position'];
                try {
                    $result = $this->importer->apply(self::cells($item['data']), $options, $fields, $this->firstOfArticle($runId, $position), $backup);
                } catch (Throwable $exception) {
                    $this->logger->error('Article import: a row could not be saved.', ['run' => $runId, 'position' => $position, 'exception' => $exception]);
                    $result = ['state' => 'failed', 'variantId' => 0, 'articleId' => 0, 'backup' => null, 'errors' => [['field' => '', 'code' => 'error']], 'warnings' => []];
                }
                $update = [
                    'state' => match ($result['state']) {
                        'created' => self::STATE_CREATED,
                        'done' => ArticleMassEditController::STATE_DONE,
                        'unchanged' => ArticleMassEditController::STATE_UNCHANGED,
                        'skipped' => self::STATE_SKIPPED,
                        default => ArticleMassEditController::STATE_FAILED,
                    },
                    'backup' => $result['backup'] !== null ? RunStore::json($result['backup']) : null,
                    'errors' => $result['errors'] !== [] ? RunStore::json($result['errors']) : null,
                    'warnings' => $result['warnings'] !== [] ? RunStore::json($result['warnings']) : null,
                ];
                if ($result['variantId'] > 0) {
                    $update['variant_id'] = $result['variantId'];
                    $update['article_id'] = $result['articleId'];
                }
                $connection->update(ArticleMassEditController::ITEMS, $update, ['run_id' => $runId, 'position' => $position]);
                if (!$this->models->isOpen()) {
                    // The entity manager is closed after a database error; the next request continues
                    break;
                }
            }
            if ($connection->fetchOne('SELECT 1 FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? LIMIT 1', [$runId, ArticleMassEditController::STATE_OPEN]) === false) {
                $this->store->status($runId, 'done', true);
            }

            return \count($items);
        });
    }

    /**
     * One step of restoring: writes the backups of the next $limit changed rows back, the last row first.
     *
     * @return int rows worked on
     */
    public function restore(int $runId, int $limit): int
    {
        return $this->store->locked($runId, function () use ($runId, $limit): int {
            $run = $this->store->run($runId, RunStore::TYPE_IMPORT);
            if (!\in_array($run['status'], ['open', 'done', 'restoring'], true)) {
                throw RunStore::conflict('The import has not run or is restored already.', 'closed');
            }
            if ($run['status'] !== 'restoring') {
                $this->store->status($runId, 'restoring');
            }
            $connection = $this->store->connection();
            $items = $connection->fetchAllAssociative(
                'SELECT position, variant_id, backup FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? AND backup IS NOT NULL ORDER BY position DESC LIMIT ' . $limit,
                [$runId, ArticleMassEditController::STATE_DONE]
            );
            foreach ($items as $item) {
                try {
                    $errors = $this->importer->restore((int) $item['variant_id'], RunStore::decode($item['backup']));
                } catch (Throwable $exception) {
                    $this->logger->error('Article import: a row could not be restored.', ['run' => $runId, 'variant' => (int) $item['variant_id'], 'exception' => $exception]);
                    $errors = [['field' => '', 'code' => 'error']];
                }
                $connection->update(ArticleMassEditController::ITEMS, [
                    'state' => $errors === [] ? ArticleMassEditController::STATE_RESTORED : ArticleMassEditController::STATE_RESTORE_FAILED,
                    'errors' => $errors !== [] ? RunStore::json($errors) : null,
                ], ['run_id' => $runId, 'position' => (int) $item['position']]);
                if (!$this->models->isOpen()) {
                    break;
                }
            }
            if ($connection->fetchOne('SELECT 1 FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? AND backup IS NOT NULL LIMIT 1', [$runId, ArticleMassEditController::STATE_DONE]) === false) {
                $this->store->status($runId, 'restored', true);
            }

            return \count($items);
        });
    }

    public function runType(): string
    {
        return RunStore::TYPE_IMPORT;
    }

    public function workingStatuses(): array
    {
        return ['checking', 'open', 'restoring'];
    }

    public function workStep(int $runId, string $status): int
    {
        return $this->origin->during($runId, fn (): int => match ($status) {
            'checking' => $this->check($runId, self::DEFAULT_STEP),
            'restoring' => $this->restore($runId, self::DEFAULT_STEP),
            default => $this->execute($runId, self::DEFAULT_STEP),
        });
    }

    public function runRights(): array
    {
        return [['articlelist', 'import']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $connection = $this->store->connection();
        $run = $connection->fetchAssociative('SELECT * FROM ' . ArticleMassEditController::RUNS . ' WHERE id = ? AND type = ?', [$runId, RunStore::TYPE_IMPORT]);
        if ($run === false) {
            return null;
        }
        $counts = $this->store->countByState($runId);
        $result = [];
        foreach (self::STATES as $state => $name) {
            $result[$name] = $counts[$state] ?? 0;
        }
        $open = $result['open'];
        unset($result['open']);
        $items = 'SELECT COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ?';
        $total = (int) $run['total'];
        switch ($run['status']) {
            case 'checking':
                $done = $total - (int) $connection->fetchOne($items . ' AND plan IS NULL', [$runId]);
                break;
            case 'checked':
                $done = $total;
                break;
            case 'restoring':
                // Restoring goes over the changed rows with a backup only
                $done = $result['restored'] + $result['restoreFailed'];
                $total = $done + (int) $connection->fetchOne($items . ' AND state = ? AND backup IS NOT NULL', [$runId, ArticleMassEditController::STATE_DONE]);
                break;
            default:
                $done = $total - $open;
        }

        return RunProgress::ofRow($run, $done, $total, !\in_array($run['status'], $this->workingStatuses(), true), $result);
    }

    /**
     * Hands the run to the background worker: "check" continues the test run, "step" starts (after the test run,
     * as the confirmation) or continues the import, "restore" starts or continues restoring.
     */
    public function background(int $runId, string $kind): void
    {
        $this->store->locked($runId, function () use ($runId, $kind): bool {
            $run = $this->store->run($runId, RunStore::TYPE_IMPORT);
            $status = (string) $run['status'];
            $next = match ($kind) {
                'check' => $status === 'checking' ? 'checking' : throw RunStore::conflict('The test run of this import is finished.', 'closed'),
                'step' => match ($status) {
                    'checking' => throw RunStore::conflict('The test run must be finished first.', 'not_checked'),
                    'checked', 'open' => 'open',
                    default => throw RunStore::conflict('The import is finished or being restored.', 'closed'),
                },
                default => \in_array($status, ['open', 'done', 'restoring'], true) ? 'restoring' : throw RunStore::conflict('The import has not run or is restored already.', 'closed'),
            };
            // Status and "background" in one statement: the worker never sees "background" with the old status
            $this->store->connection()->update(ArticleMassEditController::RUNS, ['status' => $next, 'finished_at' => null, 'background' => 1, 'background_error' => null], ['id' => $runId]);

            return true;
        });
    }

    /**
     * Takes the run out of the background: the worker finishes its current step and leaves it.
     */
    public function pause(int $runId): void
    {
        $this->store->run($runId, RunStore::TYPE_IMPORT);
        BackgroundRuns::hand($this->store->connection(), $runId, false);
    }

    public function delete(int $runId): void
    {
        $this->store->locked($runId, function () use ($runId): bool {
            $this->store->run($runId, RunStore::TYPE_IMPORT);
            $this->store->delete($runId);

            return true;
        });
    }

    /**
     * A run with counts per test result and state. $privileges: may run the import (and restore).
     *
     * @return array<string, mixed>
     */
    public function present(int $runId, bool $mayImport): array
    {
        $run = $this->store->run($runId, RunStore::TYPE_IMPORT);

        return $this->presentRow($run, $mayImport);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(bool $mayImport): array
    {
        return array_map(fn (array $run): array => $this->presentRow($run, $mayImport), $this->store->runs(RunStore::TYPE_IMPORT));
    }

    /**
     * Rows of a run with their test result or state, 50 per page; $filter: a test result ("new", "change",
     * "unchanged", "error", "skip"), a state ("failed", "created", "changed", …) or "warning"; null for all.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    public function rows(int $runId, ?string $filter, int $page): array
    {
        $this->store->run($runId, RunStore::TYPE_IMPORT);
        $where = 'run_id = ?';
        $parameters = [$runId];
        if ($filter !== null) {
            $plan = array_search($filter, self::PLANS, true);
            $state = array_search($filter, self::STATES, true);
            if ($filter === 'warning') {
                $where .= ' AND warnings IS NOT NULL';
            } elseif ($plan !== false) {
                $where .= ' AND plan = ?';
                $parameters[] = $plan;
            } elseif ($state !== false) {
                $where .= ' AND state = ?';
                $parameters[] = $state;
            } else {
                throw ProblemException::invalidFields([['field' => 'filter', 'code' => 'option']]);
            }
        }
        $connection = $this->store->connection();
        $total = (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE ' . $where, $parameters);
        $rows = $connection->fetchAllAssociative(
            'SELECT position, variant_id, article_id, state, plan, data, result, errors, warnings FROM ' . ArticleMassEditController::ITEMS
            . ' WHERE ' . $where . ' ORDER BY position LIMIT ' . self::ROW_PAGE . ' OFFSET ' . (($page - 1) * self::ROW_PAGE),
            $parameters
        );
        $items = [];
        foreach ($rows as $row) {
            $data = RunStore::decode($row['data']);
            $result = RunStore::decode($row['result']);
            $number = $result['number'] ?? ($data['cells'][ArticleTableFields::KEY] ?? null);
            $items[] = [
                'line' => (int) ($data['line'] ?? 0),
                'number' => \is_scalar($number) ? (string) $number : null,
                'name' => \is_string($result['name'] ?? null) ? $result['name'] : null,
                'variantId' => (int) $row['variant_id'] > 0 ? (int) $row['variant_id'] : null,
                'articleId' => (int) $row['article_id'] > 0 ? (int) $row['article_id'] : (\is_int($result['articleId'] ?? null) && $result['articleId'] > 0 ? $result['articleId'] : null),
                'plan' => $row['plan'] !== null ? (self::PLANS[(int) $row['plan']] ?? null) : null,
                'state' => self::STATES[(int) $row['state']] ?? 'open',
                'changes' => \is_array($result['changes'] ?? null) ? $result['changes'] : [],
                'errors' => RunStore::decode($row['errors']),
                'warnings' => RunStore::decode($row['warnings']),
            ];
        }

        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => self::ROW_PAGE];
    }

    /**
     * Checked options of a file; $allowed: the keys a request may send.
     *
     * @param array<mixed> $input
     * @param list<string> $allowed
     *
     * @return array{format: string, delimiter: string, encoding: string, decimal: string, emptyCells: string, create: bool, update: bool, backup: bool}
     */
    public static function options(array $input, string $format, array $allowed): array
    {
        $options = self::DEFAULT_OPTIONS;
        $errors = [];
        foreach ($input as $key => $value) {
            $key = (string) $key;
            if (!\in_array($key, $allowed, true)) {
                $errors[] = ['field' => 'options.' . $key, 'code' => 'unknown'];
                continue;
            }
            $valid = match ($key) {
                'delimiter' => \in_array($value, TableReader::DELIMITERS, true),
                'encoding' => \in_array($value, TableReader::ENCODINGS, true),
                'decimal' => \in_array($value, [',', '.'], true),
                'emptyCells' => \in_array($value, ['keep', 'clear'], true),
                default => \is_bool($value),
            };
            if (!$valid) {
                $errors[] = ['field' => 'options.' . $key, 'code' => 'option'];
                continue;
            }
            $options[$key] = $value;
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return [
            'format' => $format,
            'delimiter' => (string) $options['delimiter'],
            'encoding' => (string) $options['encoding'],
            'decimal' => (string) $options['decimal'],
            'emptyCells' => (string) $options['emptyCells'],
            'create' => (bool) $options['create'],
            'update' => (bool) $options['update'],
            'backup' => (bool) $options['backup'],
        ];
    }

    /**
     * Assignment of a request (field => column header) as column indexes.
     *
     * @param list<string>                        $headers
     * @param array<string, array<string, mixed>> $fields
     *
     * @return array<string, array{index: int, header: string}>
     */
    public static function columns(mixed $mapping, array $headers, array $fields): array
    {
        if (!\is_array($mapping) || $mapping === [] || array_is_list($mapping)) {
            throw ProblemException::invalidFields([['field' => 'mapping', 'code' => \is_array($mapping) && $mapping === [] ? 'required' : 'type']]);
        }
        $errors = [];
        $columns = [];
        foreach ($mapping as $name => $header) {
            $name = (string) $name;
            if (!isset($fields[$name])) {
                $errors[] = ['field' => 'mapping.' . $name, 'code' => 'unknown'];
                continue;
            }
            if (!\is_string($header) || trim($header) === '') {
                $errors[] = ['field' => 'mapping.' . $name, 'code' => 'type'];
                continue;
            }
            $indexes = array_keys($headers, trim($header), true);
            if (\count($indexes) !== 1) {
                $errors[] = ['field' => 'mapping.' . $name, 'code' => $indexes === [] ? 'column' : 'column_duplicate'];
                continue;
            }
            $columns[$name] = ['index' => (int) $indexes[0], 'header' => trim($header)];
        }
        if (!isset($mapping[ArticleTableFields::KEY]) && !\in_array('mapping.' . ArticleTableFields::KEY, array_column($errors, 'field'), true)) {
            $errors[] = ['field' => 'mapping.' . ArticleTableFields::KEY, 'code' => 'required'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $columns;
    }

    /**
     * A cell for display (first rows, column names).
     */
    public static function display(mixed $cell): ?string
    {
        if ($cell instanceof TableFormula) {
            return $cell->formula;
        }
        if (\is_bool($cell)) {
            return $cell ? '1' : '0';
        }
        if (\is_float($cell) && floor($cell) === $cell && abs($cell) < 1e15) {
            return \sprintf('%.0f', $cell);
        }

        return \is_scalar($cell) ? mb_substr((string) $cell, 0, 500) : null;
    }

    /**
     * Checks one row of the test run and stores its result.
     *
     * @param array<string, mixed>                                                   $item
     * @param array{decimal: string, emptyCells: string, create: bool, update: bool} $options
     * @param array<string, array<string, mixed>>                                    $fields
     */
    private function checkItem(int $runId, array $item, array $options, array $fields): void
    {
        $connection = $this->store->connection();
        $position = (int) $item['position'];
        $articleFirst = $this->firstOfArticle($runId, $position);
        try {
            $result = $this->importer->check(self::cells($item['data']), $options, $fields, $articleFirst, $this->planned($runId, $position));
        } catch (Throwable $exception) {
            $this->logger->error('Article import: a row could not be checked.', ['run' => $runId, 'position' => $position, 'exception' => $exception]);
            $result = ['plan' => ArticleImporter::PLAN_ERROR, 'variantId' => 0, 'articleId' => 0, 'number' => '', 'name' => null, 'changes' => [], 'errors' => [['field' => '', 'code' => 'error']], 'warnings' => [], 'mainNumber' => null, 'groups' => null, 'combination' => null, 'newVariant' => false];
        }
        $new = $result['plan'] === ArticleImporter::PLAN_NEW;
        $stored = ['number' => $result['number'], 'name' => $result['name'], 'changes' => $result['changes']];
        if ($new) {
            // For later rows of the file that create variants of this article ({@see self::planned()})
            $stored += array_filter(['groups' => $result['groups'], 'combination' => $result['combination'], 'articleId' => $result['newVariant'] ? $result['articleId'] : null], static fn (mixed $value): bool => $value !== null);
        }
        // The article of a new variant is not stored with the row: its article fields are not taken from it
        $articleId = $result['newVariant'] ? 0 : $result['articleId'];
        $connection->update(ArticleMassEditController::ITEMS, [
            'plan' => $result['plan'],
            'variant_id' => $result['variantId'],
            'article_id' => $articleId,
            'article_first' => $articleId > 0 && $articleFirst($articleId) ? 1 : 0,
            'main_number' => $new ? $result['mainNumber'] : null,
            'result' => RunStore::json($stored),
            'errors' => $result['errors'] !== [] ? RunStore::json($result['errors']) : null,
            'warnings' => $result['warnings'] !== [] ? RunStore::json($result['warnings']) : null,
        ], ['run_id' => $runId, 'position' => $position]);
    }

    /**
     * @param list<array{0: int, 1: array<string, mixed>, 2: bool}> $batch
     */
    private function insertItems(int $runId, array $batch): void
    {
        if ($batch === []) {
            return;
        }
        $values = [];
        $parameters = [];
        foreach ($batch as [$position, $data, $duplicate]) {
            $values[] = '(?, ?, 0, 0, 0, ?, ?, ?, ?)';
            array_push(
                $parameters,
                $runId,
                $position,
                $duplicate ? ArticleMassEditController::STATE_FAILED : ArticleMassEditController::STATE_OPEN,
                RunStore::json($data),
                $duplicate ? ArticleImporter::PLAN_ERROR : null,
                $duplicate ? RunStore::json([['field' => ArticleTableFields::KEY, 'code' => 'duplicate']]) : null
            );
        }
        $this->store->connection()->executeStatement(
            'INSERT INTO ' . ArticleMassEditController::ITEMS . ' (run_id, position, variant_id, article_id, article_first, state, data, plan, errors) VALUES ' . implode(', ', $values),
            $parameters
        );
    }

    /**
     * Earlier rows of the run whose test run plans to create the main variant of a number (a new article: "main",
     * with the groups of its configurator in lower case) or further variants of it, with their combinations.
     *
     * @return callable(string): array{main: bool, groups: list<string>, combinations: list<string>}
     */
    private function planned(int $runId, int $position): callable
    {
        $connection = $this->store->connection();

        return static function (string $mainNumber) use ($connection, $runId, $position): array {
            $planned = ['main' => false, 'groups' => [], 'combinations' => []];
            foreach ($connection->fetchFirstColumn(
                'SELECT result FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND main_number = ? AND position < ? AND plan = ?',
                [$runId, $mainNumber, $position, ArticleImporter::PLAN_NEW]
            ) as $json) {
                $result = RunStore::decode($json);
                if (\is_array($result['groups'] ?? null)) {
                    $planned['main'] = true;
                    $planned['groups'] = array_values(array_map(static fn (mixed $group): string => \is_scalar($group) ? (string) $group : '', $result['groups']));
                }
                if (\is_string($result['combination'] ?? null)) {
                    $planned['combinations'][] = $result['combination'];
                }
            }

            return $planned;
        };
    }

    /**
     * Whether a row is the first row of its article in the run (article fields are taken from that row); asked once
     * per article and row.
     *
     * @return callable(int): bool
     */
    private function firstOfArticle(int $runId, int $position): callable
    {
        $connection = $this->store->connection();
        $known = [];

        return static function (int $articleId) use ($connection, $runId, $position, &$known): bool {
            return $known[$articleId] ??= $connection->fetchOne(
                'SELECT 1 FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND article_id = ? AND position < ? LIMIT 1',
                [$runId, $articleId, $position]
            ) === false;
        };
    }

    /**
     * Article numbers and main variant numbers of the rows of a step, for {@see ArticleImporter::beginStep()}.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<string>
     */
    private static function numbers(array $items): array
    {
        $numbers = [];
        foreach ($items as $item) {
            $cells = self::cells($item['data']);
            foreach ([ArticleTableFields::KEY, 'mainNumber'] as $name) {
                $cell = $cells[$name] ?? null;
                if (\is_string($cell) || \is_int($cell)) {
                    $numbers[] = (string) $cell;
                }
            }
        }

        return $numbers;
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    private function presentRow(array $run, bool $mayImport): array
    {
        $runId = (int) $run['id'];
        $source = RunStore::decode($run['source']);
        $connection = $this->store->connection();
        $plans = array_fill_keys(array_values(self::PLANS), 0);
        $plans['pending'] = 0;
        foreach ($connection->fetchAllKeyValue('SELECT COALESCE(plan, 0), COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? GROUP BY COALESCE(plan, 0)', [$runId]) as $plan => $count) {
            $plans[self::PLANS[(int) $plan] ?? 'pending'] += (int) $count;
        }
        $states = array_fill_keys(self::STATES, 0);
        foreach ($this->store->countByState($runId) as $state => $count) {
            if (isset(self::STATES[$state])) {
                $states[self::STATES[$state]] = $count;
            }
        }
        $warnings = (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND warnings IS NOT NULL', [$runId]);
        $status = (string) $run['status'];
        $backup = (bool) ($source['options']['backup'] ?? true);
        $restorable = (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? AND backup IS NOT NULL', [$runId, ArticleMassEditController::STATE_DONE]);

        return [
            'id' => $runId,
            'status' => $status,
            'createdAt' => RunStore::dateTime($run['created_at']),
            'finishedAt' => RunStore::dateTime($run['finished_at']),
            'userName' => (string) $run['user_name'],
            'file' => \is_string($source['file'] ?? null) ? $source['file'] : '',
            'format' => \is_string($source['format'] ?? null) ? $source['format'] : '',
            'mapping' => \is_array($source['mapping'] ?? null) ? $source['mapping'] : [],
            'options' => \is_array($source['options'] ?? null) ? $source['options'] : [],
            'total' => (int) $run['total'],
            'plans' => $plans,
            'counts' => $states,
            'warnings' => $warnings,
            ...BackgroundRuns::present($run),
            'canCheck' => $status === 'checking' && $mayImport,
            'canRun' => \in_array($status, ['checked', 'open'], true) && $states['open'] > 0 && $mayImport,
            'canRestore' => $backup && $mayImport && ($restorable > 0 || $status === 'restoring'),
        ];
    }

    /**
     * Options of a run as the importer needs them.
     *
     * @param array<mixed> $source
     *
     * @return array{decimal: string, emptyCells: string, create: bool, update: bool}
     */
    private static function storedOptions(array $source): array
    {
        $options = \is_array($source['options'] ?? null) ? $source['options'] : [];

        return [
            'decimal' => ($options['decimal'] ?? ',') === '.' ? '.' : ',',
            'emptyCells' => ($options['emptyCells'] ?? 'keep') === 'clear' ? 'clear' : 'keep',
            'create' => ($options['create'] ?? true) === true,
            'update' => ($options['update'] ?? true) === true,
        ];
    }

    /**
     * Cells of a row as stored ({@see self::store()}).
     *
     * @return array<string, mixed>
     */
    private static function cells(mixed $data): array
    {
        $cells = [];
        $decoded = RunStore::decode($data);
        foreach (\is_array($decoded['cells'] ?? null) ? $decoded['cells'] : [] as $name => $cell) {
            $cells[(string) $name] = \is_array($cell) && isset($cell['formula']) ? new TableFormula((string) $cell['formula']) : $cell;
        }

        return $cells;
    }

    /**
     * A cell for the JSON of a row.
     */
    private static function store(mixed $cell): mixed
    {
        return $cell instanceof TableFormula ? ['formula' => $cell->formula] : $cell;
    }

    private static function fileProblem(TableException $exception): ProblemException
    {
        $extra = ['code' => 'file_' . $exception->reason];
        if ($exception->limit !== null) {
            $extra['limit'] = $exception->limit;
        }

        return new ProblemException(422, 'Unprocessable Content', $exception->getMessage(), 'about:blank', [], null, $extra);
    }
}
