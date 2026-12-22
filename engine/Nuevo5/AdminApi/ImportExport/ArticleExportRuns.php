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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Generator;
use JsonException;
use Nuevo5\AdminApi\Article\ArticleMassEditor;
use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\AdminApi\Filter\ConditionGroup;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRunHandler;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Throwable;

/**
 * Runs of the article export (docs/ROADMAP.md, "Import und Export von Artikeln"): the variants of a filter of the
 * article overview (filter builder, with "mainVariantsOnly" only main variants) or chosen variants are fixed when the
 * run is created; the steps collect their values ({@see ArticleExporter}) in "export-<id>.jsonl"; the last step
 * writes the CSV or XLSX file. The file can be downloaded until it is deleted after a day ({@see ImportExportFiles}).
 *
 * The fields are those of the import; the article number comes first, so that the file can be imported again.
 */
final class ArticleExportRuns implements BackgroundRunHandler, RunProgressProvider
{
    public const DEFAULT_STEP = 200;

    public const MAX_STEP = 500;

    public const MAX_FIELDS = 300;

    public const DEFAULT_OPTIONS = ['delimiter' => ';', 'encoding' => 'UTF-8', 'decimal' => ','];

    public function __construct(
        private readonly RunStore $store,
        private readonly ArticleExporter $exporter,
        private readonly ArticleImporter $importer,
        private readonly ArticleMassEditor $editor,
        private readonly ImportExportFiles $files,
        private readonly ImportExportSettings $settings,
    ) {
    }

    /**
     * Creates a run and answers its id. $fields: names of the fields (null: the default fields); $input: format and
     * CSV options.
     *
     * @param list<int>|null       $variantIds
     * @param array<string, mixed> $stored     source as kept with the run for display
     */
    public function create(?ConditionGroup $conditions, bool $mainVariantsOnly, ?array $variantIds, array $stored, mixed $fields, mixed $input, ?int $userId, string $userName, bool $background = false): int
    {
        $all = $this->importer->fields();
        $names = self::names($fields, $all);
        $options = self::options($input);
        $max = $this->settings->maxExportRows();
        $targets = $this->editor->targets($conditions, $mainVariantsOnly, $variantIds, $max);
        if ($targets === []) {
            throw RunStore::conflict('No article matches.', 'no_rows');
        }
        if (\count($targets) > $max) {
            throw RunStore::conflict(\sprintf('An export has at most %d rows; narrow the filter.', $max), 'too_many', ['maxRows' => $max]);
        }

        $connection = $this->store->connection();
        $connection->beginTransaction();
        try {
            $runId = $this->store->insert(RunStore::TYPE_EXPORT, 'open', ['source' => $stored, 'fields' => $names, 'options' => $options], \count($targets), $userId, $userName);
            foreach (array_chunk($targets, 500, true) as $chunk) {
                $values = [];
                $parameters = [];
                foreach ($chunk as $position => $target) {
                    $values[] = '(?, ?, ?, ?, 0)';
                    array_push($parameters, $runId, $position, $target['variantId'], $target['articleId']);
                }
                $connection->executeStatement(
                    'INSERT INTO ' . ArticleMassEditController::ITEMS . ' (run_id, position, variant_id, article_id, article_first) VALUES ' . implode(', ', $values),
                    $parameters
                );
            }
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
        if ($background) {
            BackgroundRuns::hand($connection, $runId, true);
        }

        return $runId;
    }

    /**
     * One step: collects the values of the next $limit rows; the last step writes the file.
     *
     * @return int rows collected
     */
    public function step(int $runId, int $limit): int
    {
        return $this->store->locked($runId, function () use ($runId, $limit): int {
            $run = $this->store->run($runId, RunStore::TYPE_EXPORT);
            if ($run['status'] !== 'open') {
                throw RunStore::conflict('The export is finished.', 'closed');
            }
            $source = RunStore::decode($run['source']);
            $names = array_values(array_filter(\is_array($source['fields'] ?? null) ? $source['fields'] : [], 'is_string'));
            $options = self::options($source['options'] ?? []);
            $fields = $this->importer->fields();
            // Fields deleted in the meantime (e.g. a free text field) stay empty
            $connection = $this->store->connection();
            $items = $connection->fetchAllAssociative(
                'SELECT position, variant_id FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT ' . $limit,
                [$runId, ArticleMassEditController::STATE_OPEN]
            );
            if ($items !== []) {
                $known = array_filter($names, static fn (string $name): bool => isset($fields[$name]));
                $rows = $this->exporter->rows(array_map(static fn (array $item): int => (int) $item['variant_id'], $items), array_values($known), $fields, $options['decimal']);
                $lines = '';
                foreach ($rows as $row) {
                    $full = [];
                    $values = array_combine(array_values($known), $row);
                    foreach ($names as $name) {
                        $full[] = $values[$name] ?? null;
                    }
                    $lines .= json_encode($full, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
                }
                if (file_put_contents($this->files->exportPath($runId, 'jsonl'), $lines, FILE_APPEND | LOCK_EX) === false) {
                    throw new ProblemException(500, 'Internal Server Error', 'The export file cannot be written.');
                }
                $connection->executeStatement(
                    'UPDATE ' . ArticleMassEditController::ITEMS . ' SET state = ? WHERE run_id = ? AND position IN (?)',
                    [ArticleMassEditController::STATE_DONE, $runId, array_map(static fn (array $item): int => (int) $item['position'], $items)],
                    [ParameterType::INTEGER, ParameterType::INTEGER, ArrayParameterType::INTEGER]
                );
            }
            if ($connection->fetchOne('SELECT 1 FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? AND state = ? LIMIT 1', [$runId, ArticleMassEditController::STATE_OPEN]) === false) {
                $this->finish($runId, $names, $options);
            }

            return \count($items);
        });
    }

    /**
     * Path and download name of the file of a finished export, or 404/409.
     *
     * @return array{path: string, name: string, format: string}
     */
    public function file(int $runId): array
    {
        $run = $this->store->run($runId, RunStore::TYPE_EXPORT);
        $options = self::options(RunStore::decode($run['source'])['options'] ?? []);
        $path = $this->files->exportPath($runId, $options['format']);
        if ($run['status'] !== 'done' || !is_file($path)) {
            throw RunStore::conflict('The file is not ready or was deleted after a day; start the export again.', 'no_file');
        }
        $date = substr((string) $run['created_at'], 0, 10);

        return ['path' => $path, 'name' => 'artikel-export-' . $runId . '-' . $date . '.' . $options['format'], 'format' => $options['format']];
    }

    public function runType(): string
    {
        return RunStore::TYPE_EXPORT;
    }

    public function workingStatuses(): array
    {
        return ['open'];
    }

    public function workStep(int $runId, string $status): int
    {
        return $this->step($runId, self::DEFAULT_STEP);
    }

    public function runRights(): array
    {
        return [['articlelist', 'export']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->store->connection()->fetchAssociative('SELECT * FROM ' . ArticleMassEditController::RUNS . ' WHERE id = ? AND type = ?', [$runId, RunStore::TYPE_EXPORT]);
        if ($run === false) {
            return null;
        }
        $done = $this->store->countByState($runId)[ArticleMassEditController::STATE_DONE] ?? 0;

        return RunProgress::ofRow($run, $done, (int) $run['total'], !\in_array($run['status'], $this->workingStatuses(), true));
    }

    /**
     * Hands an open export to the background worker.
     */
    public function background(int $runId): void
    {
        $this->store->locked($runId, function () use ($runId): bool {
            $run = $this->store->run($runId, RunStore::TYPE_EXPORT);
            if ($run['status'] !== 'open') {
                throw RunStore::conflict('The export is finished.', 'closed');
            }
            BackgroundRuns::hand($this->store->connection(), $runId, true);

            return true;
        });
    }

    /**
     * Takes the run out of the background: the worker finishes its current step and leaves it.
     */
    public function pause(int $runId): void
    {
        $this->store->run($runId, RunStore::TYPE_EXPORT);
        BackgroundRuns::hand($this->store->connection(), $runId, false);
    }

    public function delete(int $runId): void
    {
        $this->store->locked($runId, function () use ($runId): bool {
            $this->store->run($runId, RunStore::TYPE_EXPORT);
            $this->store->delete($runId);
            $this->files->deleteExport($runId);

            return true;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function present(int $runId): array
    {
        return $this->presentRow($this->store->run($runId, RunStore::TYPE_EXPORT));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return array_map($this->presentRow(...), $this->store->runs(RunStore::TYPE_EXPORT));
    }

    /**
     * Fields of a request: known names, the article number first, each once; null for the default fields.
     *
     * @param array<string, array<string, mixed>> $all
     *
     * @return list<string>
     */
    public static function names(mixed $fields, array $all): array
    {
        if ($fields === null) {
            return ArticleTableFields::defaultExport($all);
        }
        if (!\is_array($fields) || !array_is_list($fields) || $fields === [] || \count($fields) > self::MAX_FIELDS) {
            throw ProblemException::invalidFields([['field' => 'fields', 'code' => \is_array($fields) && \count($fields) > self::MAX_FIELDS ? 'length' : 'type']]);
        }
        $names = [ArticleTableFields::KEY];
        $errors = [];
        foreach ($fields as $index => $name) {
            if (!\is_string($name) || !isset($all[$name])) {
                $errors[] = ['field' => 'fields.' . $index, 'code' => 'unknown'];
                continue;
            }
            if (!\in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $names;
    }

    /**
     * @return array{format: string, delimiter: string, encoding: string, decimal: string}
     */
    public static function options(mixed $input): array
    {
        $input = \is_array($input) ? $input : [];
        $options = ['format' => 'csv'] + self::DEFAULT_OPTIONS;
        $errors = [];
        foreach ($input as $key => $value) {
            $key = (string) $key;
            $valid = match ($key) {
                'format' => \in_array($value, TableReader::FORMATS, true),
                'delimiter' => \in_array($value, TableReader::DELIMITERS, true),
                'encoding' => \in_array($value, TableReader::ENCODINGS, true),
                'decimal' => \in_array($value, [',', '.'], true),
                default => null,
            };
            if ($valid === null) {
                $errors[] = ['field' => 'options.' . $key, 'code' => 'unknown'];
            } elseif (!$valid || !\is_string($value)) {
                $errors[] = ['field' => 'options.' . $key, 'code' => 'option'];
            } else {
                $options[$key] = $value;
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $options;
    }

    /**
     * Writes the file from the collected rows and closes the run.
     *
     * @param list<string>                                                                $names
     * @param array{format: string, delimiter: string, encoding: string, decimal: string} $options
     */
    private function finish(int $runId, array $names, array $options): void
    {
        $collected = $this->files->exportPath($runId, 'jsonl');
        $target = $this->files->exportPath($runId, $options['format']);
        try {
            TableWriter::write($target, $options['format'], $names, self::collected($collected), $options['delimiter'], $options['encoding'], $options['decimal']);
        } catch (TableException $exception) {
            throw new ProblemException(500, 'Internal Server Error', $exception->getMessage());
        }
        @chmod($target, 0600);
        if (is_file($collected)) {
            @unlink($collected);
        }
        $this->store->status($runId, 'done', true);
    }

    /**
     * @return Generator<int, list<string|int|float|null>>
     */
    private static function collected(string $path): Generator
    {
        if (!is_file($path)) {
            return;
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return;
        }
        try {
            while (($line = fgets($handle)) !== false) {
                try {
                    $row = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    continue;
                }
                if (\is_array($row)) {
                    yield array_values(array_map(static fn (mixed $value): string|int|float|null => \is_string($value) || \is_int($value) || \is_float($value) ? $value : null, $row));
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    private function presentRow(array $run): array
    {
        $runId = (int) $run['id'];
        $source = RunStore::decode($run['source']);
        $counts = $this->store->countByState($runId);
        $options = self::options($source['options'] ?? []);
        $status = (string) $run['status'];

        return [
            'id' => $runId,
            'status' => $status,
            'createdAt' => RunStore::dateTime($run['created_at']),
            'finishedAt' => RunStore::dateTime($run['finished_at']),
            'userName' => (string) $run['user_name'],
            'source' => \is_array($source['source'] ?? null) ? $source['source'] : [],
            'fields' => \is_array($source['fields'] ?? null) ? $source['fields'] : [],
            'options' => $options,
            'total' => (int) $run['total'],
            'done' => $counts[ArticleMassEditController::STATE_DONE] ?? 0,
            ...BackgroundRuns::present($run),
            'fileReady' => $status === 'done' && is_file($this->files->exportPath($runId, $options['format'])),
        ];
    }
}
