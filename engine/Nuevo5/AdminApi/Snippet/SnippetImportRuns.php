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

namespace Nuevo5\AdminApi\Snippet;

use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ImportExport\RunStore;
use Nuevo5\AdminApi\ImportExport\TableException;
use Nuevo5\AdminApi\ImportExport\TableReader;
use Nuevo5\AdminApi\ImportExport\XlsxStreamWriter;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\Runs\BackgroundRunHandler;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Throwable;

/**
 * Import of text snippets from a table ({@see SnippetTable}) in the tables of the article import ({@see RunStore}):
 *
 * 1. {@see self::create()} takes the texts of the file into a run, one row per text and set. Status "checking".
 * 2. {@see self::check()} compares them with the shop without saving: new, change, unchanged or rejected. Then "checked".
 * 3. {@see self::start()} after confirmation: {@see self::execute()} saves new and changed texts. Status "open", then "done".
 *
 * The request itself works for some seconds ({@see self::work()}), which is enough for most files; the background worker
 * does the rest. Empty cells and texts missing in the file change nothing.
 *
 * @phpstan-type ImportText array{line: int, namespace: string, name: string, shopId: int, localeId: int, text: string|null, duplicate: bool}
 */
class SnippetImportRuns implements BackgroundRunHandler, RunProgressProvider
{
    public const TYPE = 'snippet_import';

    public const MAX_FILE_SIZE = 20 * 1024 * 1024;

    public const MAX_TEXTS = 200000;

    public const ROW_PAGE = 50;

    private const STEP = 500;

    /**
     * Working time within the request
     */
    private const DIRECT_SECONDS = 8.0;

    private const INSERT_CHUNK = 500;

    private const PLANS = [1 => 'new', 2 => 'change', 3 => 'unchanged', 4 => 'rejected'];

    public function __construct(
        private readonly RunStore $store,
        private readonly SnippetSets $sets,
        private readonly SnippetWriter $writer,
        private readonly SnippetCaches $caches,
    ) {
    }

    /**
     * Reads the file into a new run and answers its id.
     */
    public function create(string $path, string $fileName, ?int $userId, string $userName): int
    {
        $format = TableReader::formatOf($fileName) ?? throw self::problem('format', 'Only CSV, TXT and XLSX files can be imported.');
        $options = $format === 'csv' ? TableReader::detect($path) : ['delimiter' => ';', 'encoding' => 'UTF-8'];
        if ($options['encoding'] === 'Windows-1252' && self::isLatin9($path)) {
            $options['encoding'] = 'ISO-8859-15';
        }

        try {
            return $this->store->connection()->transactional(
                fn (): int => $this->read(TableReader::rows($path, $format, $options['delimiter'], $options['encoding'], self::MAX_TEXTS, self::MAX_FILE_SIZE), $fileName, $userId, $userName)
            );
        } catch (TableException $exception) {
            throw self::problem($exception->reason, $exception->getMessage());
        }
    }

    /**
     * Works on the run for some seconds and leaves the rest to the background worker.
     */
    public function work(int $runId): void
    {
        $deadline = microtime(true) + self::DIRECT_SECONDS;
        $status = $this->store->run($runId, self::TYPE)['status'];
        while (\in_array($status, $this->workingStatuses(), true)) {
            if (microtime(true) >= $deadline) {
                BackgroundRuns::hand($this->store->connection(), $runId, true);
                // The worker may come much later
                $this->refreshSaved($runId);

                return;
            }
            $status === 'checking' ? $this->check($runId) : $this->execute($runId);
            $status = $this->store->run($runId, self::TYPE)['status'];
        }
    }

    /**
     * Compares the next texts with the shop, without saving them.
     */
    public function check(int $runId): int
    {
        return $this->store->locked($runId, function () use ($runId): int {
            $this->assertStatus($runId, 'checking');
            $connection = $this->store->connection();
            $items = $connection->fetchAllAssociative('SELECT position, data FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND plan IS NULL ORDER BY position LIMIT ' . self::STEP, [$runId]);
            $connection->transactional(function () use ($connection, $runId, $items): void {
                foreach ($items as $item) {
                    $connection->update(ArticleMassEditController::ITEMS, $this->plan(self::item($item['data'])), ['run_id' => $runId, 'position' => (int) $item['position']]);
                }
            });
            if (\count($items) < self::STEP) {
                $this->store->status($runId, 'checked');
            }

            return \count($items);
        });
    }

    /**
     * Confirms the import after the check, or continues a run that was stopped.
     */
    public function start(int $runId): void
    {
        $this->store->locked($runId, function () use ($runId): bool {
            $status = $this->store->run($runId, self::TYPE)['status'];
            if ($status === 'checked') {
                $this->store->status($runId, 'open');
            } elseif (!\in_array($status, $this->workingStatuses(), true)) {
                throw RunStore::conflict('The import is finished.', 'closed');
            }

            return true;
        });
    }

    /**
     * Saves the next texts. A text somebody changed after the check is left alone.
     */
    public function execute(int $runId): int
    {
        return $this->store->locked($runId, function () use ($runId): int {
            $this->assertStatus($runId, 'open');
            $connection = $this->store->connection();
            $items = $connection->fetchAllAssociative(
                'SELECT position, data, result FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT ' . self::STEP,
                [$runId, ArticleMassEditController::STATE_OPEN]
            );
            $save = function () use ($connection, $runId, $items): void {
                foreach ($items as $item) {
                    $data = self::item($item['data']);
                    $stored = $this->writer->stored($data['namespace'], $data['name'], $data['shopId'], $data['localeId'], true);
                    $changed = SnippetWriter::fingerprint($stored['value'] ?? null) !== (RunStore::decode($item['result'])['changed'] ?? null);
                    if (!$changed) {
                        $this->writer->save($stored, $data['namespace'], $data['name'], $data['shopId'], $data['localeId'], $data['text']);
                    }
                    $connection->update(ArticleMassEditController::ITEMS, [
                        'state' => $changed ? ArticleMassEditController::STATE_FAILED : ArticleMassEditController::STATE_DONE,
                        'errors' => $changed ? RunStore::json(['code' => 'changed', 'line' => null, 'message' => null]) : null,
                    ], ['run_id' => $runId, 'position' => (int) $item['position']]);
                }
            };
            try {
                $connection->transactional($save);
            } catch (Throwable $exception) {
                // The texts of the steps before are saved
                $this->refreshSaved($runId);
                throw $exception;
            }
            if (\count($items) < self::STEP) {
                $this->finish($runId);
            }

            return \count($items);
        });
    }

    /**
     * The worker finishes its current step and leaves the run.
     */
    public function pause(int $runId): void
    {
        $this->store->run($runId, self::TYPE);
        BackgroundRuns::hand($this->store->connection(), $runId, false);
        $this->refreshSaved($runId);
    }

    public function delete(int $runId): void
    {
        $this->store->locked($runId, function () use ($runId): bool {
            $this->refreshSaved($runId);
            $this->store->delete($runId);

            return true;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return array_map($this->presentRow(...), $this->store->runs(self::TYPE));
    }

    /**
     * @return array<string, mixed>
     */
    public function present(int $runId): array
    {
        return $this->presentRow($this->store->run($runId, self::TYPE));
    }

    /**
     * Texts of a run, 50 per page; $filter: result of the check or "failed" (not saved
     * because somebody changed the text after the check).
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    public function rows(int $runId, ?string $filter, int $page): array
    {
        $this->store->run($runId, self::TYPE);
        $where = 'run_id = ?';
        $parameters = [$runId];
        if ($filter === 'failed') {
            $where .= ' AND state = ? AND plan <> 4';
            $parameters[] = ArticleMassEditController::STATE_FAILED;
        } elseif ($filter !== null) {
            $where .= ' AND plan = ?';
            $parameters[] = array_search($filter, self::PLANS, true) ?: throw ProblemException::badRequest('Unknown filter.');
        }
        $connection = $this->store->connection();
        $total = (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE ' . $where, $parameters);
        $rows = $connection->fetchAllAssociative(
            'SELECT plan, data, result, errors FROM ' . ArticleMassEditController::ITEMS . ' WHERE ' . $where . ' ORDER BY position LIMIT ' . self::ROW_PAGE . ' OFFSET ' . (($page - 1) * self::ROW_PAGE),
            $parameters
        );
        $items = [];
        foreach ($rows as $row) {
            $data = self::item($row['data']);
            $problem = RunStore::decode($row['errors']);
            $items[] = [
                'line' => $data['line'],
                'namespace' => $data['namespace'],
                'name' => $data['name'],
                'shopId' => $data['shopId'],
                'localeId' => $data['localeId'],
                'text' => $data['text'],
                'before' => RunStore::decode($row['result'])['before'] ?? null,
                'plan' => self::PLANS[(int) $row['plan']] ?? null,
                'problem' => $problem !== [] ? $problem : null,
            ];
        }

        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => self::ROW_PAGE];
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    /**
     * @return non-empty-list<string>
     */
    public function workingStatuses(): array
    {
        return ['checking', 'open'];
    }

    public function workStep(int $runId, string $status): int
    {
        if ($status === 'checking') {
            return $this->check($runId);
        }
        $rows = $this->execute($runId);
        // Stopped by the user during this step
        if ((int) $this->store->run($runId, self::TYPE)['background'] === 0) {
            $this->refreshSaved($runId);
        }

        return $rows;
    }

    public function runRights(): array
    {
        return [['snippet', 'create']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        try {
            $run = $this->store->run($runId, self::TYPE);
        } catch (ProblemException) {
            return null;
        }
        $counts = $this->counts($runId);
        $total = (int) $run['total'];
        $checked = $counts['new'] + $counts['change'] + $counts['unchanged'] + $counts['rejected'];
        $done = $run['status'] === 'checking' ? $checked : $total - $counts['open'];

        return RunProgress::ofRow($run, $run['status'] === 'checked' ? $total : $done, $total, !\in_array($run['status'], $this->workingStatuses(), true), $counts);
    }

    /**
     * @param iterable<int, list<mixed>> $rows
     *
     * @throws TableException
     */
    private function read(iterable $rows, string $fileName, ?int $userId, string $userName): int
    {
        $runId = 0;
        $columns = null;
        $seen = [];
        $batch = [];
        $position = 0;
        foreach ($rows as $line => $cells) {
            if ($columns === null) {
                $columns = $this->columns($cells);
                $runId = $this->store->insert(self::TYPE, 'checking', ['file' => mb_substr($fileName, 0, 255), 'sets' => array_values($columns['sets']), 'ignored' => $columns['ignored']], 0, $userId, $userName);
                continue;
            }
            $namespace = trim(SnippetTable::cell($cells[$columns['namespace']] ?? null) ?? '');
            $name = trim(SnippetTable::cell($cells[$columns['name']] ?? null) ?? '');
            foreach ($columns['sets'] as $index => $set) {
                $text = SnippetTable::cell($cells[$index] ?? null);
                if ($text !== null && trim($text) === '') {
                    continue;
                }
                $key = md5(mb_strtolower($namespace . "\n" . $name) . "\n" . $set['shopId'] . '-' . $set['localeId'], true);
                $batch[] = ['line' => $line, 'namespace' => $namespace, 'name' => $name, 'shopId' => $set['shopId'], 'localeId' => $set['localeId'], 'text' => $text, 'duplicate' => isset($seen[$key])];
                $seen[$key] = true;
                if (\count($batch) === self::INSERT_CHUNK) {
                    $position = $this->insertItems($runId, $position, $batch);
                    $batch = [];
                }
            }
            if ($position > self::MAX_TEXTS) {
                throw new TableException('rows', 'The file has too many texts.', self::MAX_TEXTS);
            }
        }
        $position = $this->insertItems($runId, $position, $batch);
        if ($position === 0) {
            throw new TableException('empty', 'The file has no texts.');
        }
        $this->store->connection()->update(ArticleMassEditController::RUNS, ['total' => $position], ['id' => $runId]);

        return $runId;
    }

    /**
     * @param list<mixed> $cells first row of the file
     *
     * @return array{namespace: int, name: int, sets: array<int, array{shopId: int, localeId: int}>, ignored: list<string>}
     */
    private function columns(array $cells): array
    {
        $header = array_map(static fn (mixed $cell): string => trim(SnippetTable::cell($cell) ?? ''), $cells);
        $namespace = array_search(SnippetTable::NAMESPACE, $header, true);
        $name = array_search(SnippetTable::NAME, $header, true);
        if ($namespace === false || $name === false) {
            throw self::problem('columns', 'The first row must name the columns "namespace" and "name".');
        }
        $sets = [];
        $ignored = [];
        foreach ($header as $index => $title) {
            $column = SnippetTable::column($title);
            $set = $column !== null ? $this->sets->byCode($column['locale'], $column['shopId']) : null;
            if ($set !== null) {
                $sets[$index] = $set;
            } elseif ($title !== '' && $index !== $namespace && $index !== $name && !str_starts_with($title, 'dirty-')) {
                $ignored[] = mb_substr($title, 0, 100);
            }
        }
        if ($sets === []) {
            throw self::problem('no_texts', 'No column holds texts for a language and shop that exist here.');
        }

        return ['namespace' => $namespace, 'name' => $name, 'sets' => $sets, 'ignored' => $ignored];
    }

    /**
     * @param list<ImportText> $items
     *
     * @return int next position
     */
    private function insertItems(int $runId, int $position, array $items): int
    {
        if ($items === []) {
            return $position;
        }
        $values = [];
        foreach ($items as $item) {
            array_push($values, $runId, $position++, RunStore::json($item));
        }
        $this->store->connection()->executeStatement(
            'INSERT INTO ' . ArticleMassEditController::ITEMS . ' (run_id, position, data, variant_id, article_id) VALUES ' . implode(', ', array_fill(0, \count($items), '(?, ?, ?, 0, 0)')),
            $values
        );

        return $position;
    }

    /**
     * Result of the check for one text, as columns of the run row.
     *
     * @param ImportText $item
     *
     * @return array{plan: int, state?: int, result?: string, errors?: string}
     */
    private function plan(array $item): array
    {
        $stored = $this->writer->stored($item['namespace'], $item['name'], $item['shopId'], $item['localeId']);
        $before = $stored['value'] ?? null;
        if ($before !== null && str_replace("\r\n", "\n", $before) === $item['text'] && !$item['duplicate']) {
            return ['plan' => 3, 'state' => ArticleMassEditController::STATE_UNCHANGED];
        }
        $problem = $this->rejection($item, $before);
        if ($problem !== null) {
            return [
                'plan' => 4,
                'state' => ArticleMassEditController::STATE_FAILED,
                'result' => RunStore::json(['before' => $before]),
                'errors' => RunStore::json($problem instanceof MailTemplateError
                    ? ['code' => $problem->reason === 'blocked' ? 'blocked' : 'template', 'line' => $problem->templateLine, 'message' => $problem->getMessage()]
                    : ['code' => $problem, 'line' => null, 'message' => null]),
            ];
        }

        return ['plan' => $stored === null ? 1 : 2, 'result' => RunStore::json(['before' => $before, 'changed' => SnippetWriter::fingerprint($before)])];
    }

    /**
     * @param ImportText $item
     */
    private function rejection(array $item, ?string $before): string|MailTemplateError|null
    {
        if ($item['text'] === null) {
            return 'formula';
        }
        if ($item['duplicate']) {
            return 'duplicate';
        }
        if ($before !== null && self::isCut($item['text'], $before)) {
            return 'truncated';
        }
        if ($before === null) {
            $problem = $this->writer->keyProblem($item['namespace'], true) ?? $this->writer->keyProblem($item['name'], false);
            if ($problem !== null) {
                return 'key_' . $problem;
            }
        }

        return $this->writer->problem('text', $item['namespace'], $item['name'], $item['text']);
    }

    /**
     * Spreadsheets hold at most 32,767 characters per cell, so the export as XLSX cuts longer texts: such a cell is no
     * change of the text.
     */
    private static function isCut(string $text, string $before): bool
    {
        return mb_strlen($before) >= XlsxStreamWriter::MAX_CELL_LENGTH
            && mb_strlen($text) > intdiv(XlsxStreamWriter::MAX_CELL_LENGTH, 2)
            && str_starts_with(str_replace("\r\n", "\n", $before), rtrim($text, "\r"));
    }

    /**
     * ISO-8859-15 (file "CSV for Excel" of the Ext JS backend) instead of Windows-1252: the euro sign is the byte A4
     * there, and the bytes 80 to 9F hold no characters.
     */
    private static function isLatin9(string $path): bool
    {
        $content = (string) @file_get_contents($path, false, null, 0, self::MAX_FILE_SIZE);

        return str_contains($content, "\xA4") && preg_match('/[\x80-\x9F]/', $content) !== 1;
    }

    /**
     * Shows the texts saved so far if a run stops before its end; {@see self::finish()} does it at the end.
     */
    private function refreshSaved(int $runId): void
    {
        if ($this->store->run($runId, self::TYPE)['status'] === 'open' && $this->hasSaved($runId)) {
            $this->caches->refresh(['']);
        }
    }

    private function hasSaved(int $runId): bool
    {
        return $this->store->connection()->fetchOne(
            'SELECT 1 FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? LIMIT 1',
            [$runId, ArticleMassEditController::STATE_DONE]
        ) !== false;
    }

    private function finish(int $runId): void
    {
        $run = $this->store->run($runId, self::TYPE);
        $connection = $this->store->connection();
        // Without looking which namespaces are in the file: '' clears the caches of all texts
        $source = ['cachesCleared' => !$this->hasSaved($runId) || $this->caches->refresh([''])] + RunStore::decode($run['source']);
        $connection->update(ArticleMassEditController::RUNS, ['source' => RunStore::json($source)], ['id' => $runId]);
        $this->store->status($runId, 'done', true);
    }

    private function assertStatus(int $runId, string $status): void
    {
        if ($this->store->run($runId, self::TYPE)['status'] !== $status) {
            throw RunStore::conflict('This step of the import is finished.', 'closed');
        }
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    private function presentRow(array $run): array
    {
        $source = RunStore::decode($run['source']);

        return [
            'id' => (int) $run['id'],
            'status' => (string) $run['status'],
            'file' => (string) ($source['file'] ?? ''),
            'sets' => $source['sets'] ?? [],
            'ignored' => $source['ignored'] ?? [],
            'cachesCleared' => $source['cachesCleared'] ?? null,
            'total' => (int) $run['total'],
            'counts' => $this->counts((int) $run['id']),
            'createdAt' => RunStore::dateTime($run['created_at']),
            'finishedAt' => RunStore::dateTime($run['finished_at']),
            'userName' => (string) $run['user_name'],
        ] + BackgroundRuns::present($run);
    }

    /**
     * @return array{new: int, change: int, unchanged: int, rejected: int, open: int, saved: int, failed: int}
     */
    private function counts(int $runId): array
    {
        $plans = $this->store->connection()->fetchAllKeyValue('SELECT plan, COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND plan IS NOT NULL GROUP BY plan', [$runId]);
        $states = $this->store->countByState($runId);
        $rejected = (int) ($plans[4] ?? 0);

        return [
            'new' => (int) ($plans[1] ?? 0),
            'change' => (int) ($plans[2] ?? 0),
            'unchanged' => (int) ($plans[3] ?? 0),
            'rejected' => $rejected,
            'open' => $states[ArticleMassEditController::STATE_OPEN] ?? 0,
            'saved' => $states[ArticleMassEditController::STATE_DONE] ?? 0,
            'failed' => ($states[ArticleMassEditController::STATE_FAILED] ?? 0) - $rejected,
        ];
    }

    /**
     * @return ImportText
     */
    private static function item(mixed $json): array
    {
        $data = RunStore::decode($json);

        return [
            'line' => (int) ($data['line'] ?? 0),
            'namespace' => (string) ($data['namespace'] ?? ''),
            'name' => (string) ($data['name'] ?? ''),
            'shopId' => (int) ($data['shopId'] ?? 0),
            'localeId' => (int) ($data['localeId'] ?? 0),
            'text' => \is_string($data['text'] ?? null) ? $data['text'] : null,
            'duplicate' => ($data['duplicate'] ?? false) === true,
        ];
    }

    private static function problem(string $code, string $detail): ProblemException
    {
        return $code === 'size'
            ? new ProblemException(413, 'Content Too Large', $detail, extensions: ['code' => $code])
            : new ProblemException(422, 'Unprocessable Content', $detail, extensions: ['code' => $code]);
    }
}
