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

namespace Nuevo5\AdminApi\ListExport;

use DateTimeImmutable;
use LogicException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ImportExport\TableReader;
use Nuevo5\AdminApi\ImportExport\TableWriter;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Throwable;

/**
 * Exports of the lists of the Admin API as CSV or XLSX (docs/backend/list-exports.md). An export reads the list page
 * by page with keyset pagination through the method that also answers the requests to the list ({@see ExportableList})
 * and collects the cells in a file; the last step writes the CSV or XLSX file row by row. So the memory needed does
 * not depend on the number of rows, and filters, search, sort, fields and privileges are those of the list.
 *
 * Small exports are finished within the request that creates them; larger ones are handed to the background worker
 * ({@see BackgroundRuns}). Record and file are deleted after a day.
 */
final class ListExportRuns implements OwnTableRunHandler
{
    public const TYPE = 'list_export';

    /**
     * Rows a single page of a list and thus one step reads.
     */
    public const STEP = ListDefinition::MAX_LIMIT;

    /**
     * Up to this number of rows the export is finished at once, unless it takes longer than {@see self::DIRECT_SECONDS}.
     */
    public const DIRECT_ROWS = 2000;

    public const DIRECT_SECONDS = 8.0;

    public const MAX_ROWS = 200000;

    /**
     * Unfinished exports per user or access token.
     */
    public const MAX_OPEN = 3;

    /**
     * Seconds until record and file are deleted.
     */
    public const MAX_AGE = 86400;

    public const MAX_COLUMNS = 300;

    public const MAX_QUERY = 20000;

    private const MAX_TITLE = 255;

    private const MAX_PARAMETERS = 200;

    public function __construct(
        private readonly ExportableLists $lists,
        private readonly ListExportStore $store,
        private readonly ListExportFiles $files,
        private readonly ListExportAccess $access,
    ) {
    }

    /**
     * Creates an export from the body of a request and answers its id.
     *
     * @param array<string, mixed> $body list, query, format, columns, language, options
     */
    public function create(array $body, AdminApiContext $context): int
    {
        $input = self::input($body);
        $list = $this->lists->find($input['list']);
        if ($list === null) {
            throw ProblemException::invalidFields([['field' => 'list', 'code' => 'unknown']]);
        }
        self::requireAllowed($list, $context);
        parse_str($input['query'], $parameters);
        $list->checkQuery($parameters);
        $owner = ListExportOwner::of($context);
        if ($this->store->openCount($owner) >= self::MAX_OPEN) {
            throw self::conflict(\sprintf('At most %d exports at the same time; wait until one is finished or delete it.', self::MAX_OPEN), 'too_many_open', ['max' => self::MAX_OPEN]);
        }

        // Also checks filters and sort of the list (400)
        $first = $list->page($parameters, null, 1, true, $context);
        if ($first['data'] === []) {
            throw self::conflict('The list has no rows.', 'no_rows');
        }
        if ($first['total'] > self::MAX_ROWS) {
            throw self::conflict(\sprintf('An export has at most %d rows; narrow the filter.', self::MAX_ROWS), 'too_many', ['maxRows' => self::MAX_ROWS, 'total' => $first['total']]);
        }
        $columns = self::columns($input['columns'], $first['data'][0]);

        return $this->store->insert([
            'user_id' => $owner->userId,
            'token_id' => $owner->tokenId,
            'user_name' => $owner->name,
            'list_path' => $list->path,
            'list_query' => $input['query'],
            'fields' => self::encode($columns),
            'options' => self::encode($input['options'] + ['language' => $input['language']]),
            'format' => $input['format'],
            'personal_data' => $list->export->personalData ? 1 : 0,
            'status' => 'open',
            'background' => 0,
            'total' => $first['total'],
            'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Finishes a small export at once; hands a larger one, or one that takes too long, to the background worker.
     */
    public function start(int $id, AdminApiContext $context): void
    {
        $row = $this->row($id);
        if ((int) $row['total'] <= self::DIRECT_ROWS) {
            $deadline = microtime(true) + self::DIRECT_SECONDS;
            try {
                do {
                    $this->step($id, self::STEP, $context);
                    $open = $this->row($id)['status'] === 'open';
                } while ($open && microtime(true) < $deadline);
            } catch (Throwable $exception) {
                $this->delete($id);
                throw $exception;
            }
            if (!$open) {
                return;
            }
        }
        $this->background($id, true);
    }

    /**
     * One step: reads the next page of the list; the last step writes the file.
     *
     * @return int rows read
     */
    public function step(int $id, int $limit, AdminApiContext $context): int
    {
        return $this->store->locked($id, function () use ($id, $limit, $context): int {
            $row = $this->row($id);
            if ($row['status'] !== 'open') {
                throw self::conflict('The export is finished.', 'closed');
            }
            $list = $this->lists->find((string) $row['list_path']);
            if ($list === null) {
                throw self::conflict('The list no longer exists.', 'list_unknown');
            }
            self::requireAllowed($list, $context);

            parse_str((string) $row['list_query'], $parameters);
            $options = self::decode($row['options']);
            $names = array_column(self::decode($row['fields']), 'name');
            $done = (int) $row['done'];
            $after = $row['next_cursor'] !== null ? (string) $row['next_cursor'] : null;
            $limit = min($limit, self::STEP, self::MAX_ROWS - $done);
            $page = $list->page($parameters, $after, $limit, false, $context);
            if ($page['next'] === null && \count($page['data']) >= $limit && $done + \count($page['data']) < (int) $row['total']) {
                // Otherwise the file would silently miss rows
                throw new LogicException(\sprintf('The list "%s" answers no cursor for the next page.', $list->route));
            }

            $language = (string) ($options['language'] ?? 'de');
            $cells = array_map(static fn (array $item): array => ListExportValues::cells($item, $names, $language), $page['data']);
            $size = $this->files->append($id, (int) $row['file_size'], $cells);
            $done += \count($cells);
            $this->store->update($id, ['done' => $done, 'file_size' => $size, 'next_cursor' => $page['next']]);
            if ($page['next'] === null || $done >= self::MAX_ROWS) {
                $this->finish($id, $row, $options, $done);
            }

            return \count($cells);
        });
    }

    /**
     * Hands an open export to the background worker or takes it out.
     */
    public function background(int $id, bool $background): void
    {
        if ($this->row($id)['status'] === 'open') {
            $this->store->update($id, ['background' => $background ? 1 : 0, 'background_error' => null]);
        }
    }

    /**
     * Record of an export of the caller, who must still have the privileges of the list.
     *
     * @return array<string, mixed>
     */
    public function owned(int $id, AdminApiContext $context): array
    {
        $row = $this->store->owned($id, ListExportOwner::of($context));
        $list = $this->lists->find((string) $row['list_path']);
        if ($list === null) {
            throw ProblemException::notFound('Unknown export.');
        }
        self::requireAllowed($list, $context);

        return $row;
    }

    /**
     * Exports of the caller, newest first; those of lists the caller may no longer read are left out.
     *
     * @return list<array<string, mixed>>
     */
    public function ofCaller(AdminApiContext $context, ?string $path): array
    {
        $items = [];
        foreach ($this->store->ofOwner(ListExportOwner::of($context), $path) as $row) {
            if ($this->lists->find((string) $row['list_path'])?->isAllowed($context) === true && !self::isExpired($row)) {
                $items[] = $this->present($row);
            }
        }

        return $items;
    }

    /**
     * Path and download name of a finished export, or 409.
     *
     * @param array<string, mixed> $row
     *
     * @return array{path: string, name: string, format: string}
     */
    public function file(array $row): array
    {
        $format = (string) $row['format'];
        $path = $this->files->path((int) $row['id'], $format);
        $list = $this->lists->find((string) $row['list_path']);
        if ($list === null || $row['status'] !== 'done' || self::isExpired($row) || !is_file($path)) {
            throw self::conflict('The file is not ready or was deleted after a day; start the export again.', 'no_file');
        }

        return ['path' => $path, 'name' => $list->export->fileName . '-' . substr((string) $row['created_at'], 0, 10) . '.' . $format, 'format' => $format];
    }

    public function delete(int $id): void
    {
        $this->store->locked($id, function () use ($id): void {
            $this->store->delete($id);
            $this->files->delete($id);
        });
    }

    /**
     * Deletes records and files older than {@see self::MAX_AGE}.
     *
     * @return int exports deleted
     */
    public function cleanup(?DateTimeImmutable $now = null): int
    {
        $before = ($now ?? new DateTimeImmutable())->modify('-' . self::MAX_AGE . ' seconds');
        $deleted = 0;
        foreach ($this->store->createdBefore($before->format('Y-m-d H:i:s')) as $id) {
            try {
                $this->delete($id);
                ++$deleted;
            } catch (ProblemException) {
                // A step is running; the next call deletes it
            }
        }
        $this->files->deleteOlderThan($before->getTimestamp());

        return $deleted;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function present(array $row): array
    {
        $created = date_create_immutable((string) $row['created_at']) ?: new DateTimeImmutable();
        $finished = \is_string($row['finished_at']) ? date_create_immutable($row['finished_at']) : false;

        return [
            'id' => (int) $row['id'],
            'list' => (string) $row['list_path'],
            'format' => (string) $row['format'],
            'status' => (string) $row['status'],
            'total' => (int) $row['total'],
            'done' => (int) $row['done'],
            ...BackgroundRuns::present($row),
            'fileReady' => $row['status'] === 'done' && is_file($this->files->path((int) $row['id'], (string) $row['format'])),
            'personalData' => (int) $row['personal_data'] === 1,
            'columns' => self::decode($row['fields']),
            'createdAt' => $created->format(DATE_ATOM),
            'finishedAt' => $finished !== false ? $finished->format(DATE_ATOM) : null,
            'expiresAt' => $created->modify('+' . self::MAX_AGE . ' seconds')->format(DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function row(int $id): array
    {
        return $this->store->find($id) ?? throw ProblemException::notFound('Unknown export.');
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return ['open'];
    }

    public function workStep(int $runId, string $status): int
    {
        $context = $this->access->contextOf($this->row($runId));
        if ($context === null) {
            throw self::conflict('The user or access token of the export may no longer sign in.', 'forbidden');
        }
        try {
            return $this->step($runId, self::STEP, $context);
        } catch (ProblemException $exception) {
            if ($exception->getStatus() === 403) {
                throw self::conflict('The user no longer has the privilege for this list.', 'forbidden');
            }
            throw $exception;
        }
    }

    public function pendingRuns(int $limit): array
    {
        return $this->store->pending($limit);
    }

    public function pendingCount(): int
    {
        return $this->store->pendingCount();
    }

    public function runStatus(int $runId): ?string
    {
        $row = $this->store->find($runId);

        return $row !== null ? (string) $row['status'] : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->store->update($runId, ['background' => 0, 'background_error' => $reason]);
    }

    /**
     * @param array<string, mixed> $extra
     */
    public static function conflict(string $detail, string $code, array $extra = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code] + $extra);
    }

    /**
     * @return array<mixed>
     */
    public static function decode(mixed $json): array
    {
        $data = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($data) ? $data : [];
    }

    /**
     * Checks the body of a request; 422 with one entry per wrong field.
     *
     * @param array<string, mixed> $body
     *
     * @return array{list: string, query: string, format: string, columns: list<array{name: string, title: string}>|null, language: string, options: array{delimiter: string, encoding: string, decimal: string}}
     */
    public static function input(array $body): array
    {
        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['list', 'query', 'format', 'columns', 'language', 'options'], true)) {
                $errors[] = ['field' => $key, 'code' => 'unknown'];
            }
        }
        $list = $body['list'] ?? null;
        if (!\is_string($list) || $list === '') {
            $errors[] = ['field' => 'list', 'code' => $list === null || $list === '' ? 'required' : 'type'];
        }
        $query = $body['query'] ?? '';
        if (!\is_string($query)) {
            $errors[] = ['field' => 'query', 'code' => 'type'];
        } elseif (\strlen($query) > self::MAX_QUERY || substr_count($query, '&') > self::MAX_PARAMETERS) {
            $errors[] = ['field' => 'query', 'code' => 'length'];
        }
        $format = $body['format'] ?? 'csv';
        if (!\in_array($format, TableReader::FORMATS, true)) {
            $errors[] = ['field' => 'format', 'code' => 'option'];
        }
        $language = $body['language'] ?? 'de';
        if (!\in_array($language, ListExportValues::LANGUAGES, true)) {
            $errors[] = ['field' => 'language', 'code' => 'option'];
        }

        $options = ['delimiter' => ';', 'encoding' => 'UTF-8', 'decimal' => $language === 'en' ? '.' : ','];
        $choices = ['delimiter' => TableReader::DELIMITERS, 'encoding' => TableReader::ENCODINGS, 'decimal' => [',', '.']];
        $given = $body['options'] ?? [];
        if (!\is_array($given)) {
            $errors[] = ['field' => 'options', 'code' => 'type'];
            $given = [];
        }
        foreach ($given as $key => $value) {
            if (!isset($choices[$key])) {
                $errors[] = ['field' => 'options.' . $key, 'code' => 'unknown'];
            } elseif (!\in_array($value, $choices[$key], true)) {
                $errors[] = ['field' => 'options.' . $key, 'code' => 'option'];
            } else {
                $options[$key] = $value;
            }
        }

        $columns = null;
        $givenColumns = $body['columns'] ?? null;
        if ($givenColumns !== null) {
            if (!\is_array($givenColumns) || !array_is_list($givenColumns) || $givenColumns === []) {
                $errors[] = ['field' => 'columns', 'code' => 'type'];
            } elseif (\count($givenColumns) > self::MAX_COLUMNS) {
                $errors[] = ['field' => 'columns', 'code' => 'length'];
            } else {
                $columns = [];
                foreach ($givenColumns as $index => $column) {
                    $name = \is_array($column) ? $column['name'] ?? null : null;
                    $title = \is_array($column) ? $column['title'] ?? $name : null;
                    if (!\is_string($name) || preg_match('/^[A-Za-z0-9_]+(?:\.[A-Za-z0-9_-]+)*$/D', $name) !== 1 || \strlen($name) > 200) {
                        $errors[] = ['field' => 'columns.' . $index . '.name', 'code' => 'type'];
                    } elseif (!\is_string($title)) {
                        $errors[] = ['field' => 'columns.' . $index . '.title', 'code' => 'type'];
                    } elseif (mb_strlen($title) > self::MAX_TITLE) {
                        $errors[] = ['field' => 'columns.' . $index . '.title', 'code' => 'length'];
                    } else {
                        $columns[] = ['name' => $name, 'title' => $title];
                    }
                }
            }
        }
        if ($errors !== [] || !\is_string($list) || !\is_string($query) || !\is_string($format) || !\is_string($language)) {
            throw ProblemException::invalidFields($errors);
        }

        return ['list' => $list, 'query' => $query, 'format' => $format, 'columns' => $columns, 'language' => $language, 'options' => $options];
    }

    /**
     * @param list<array{name: string, title: string}>|null $columns
     * @param array<string, mixed>                          $row     first row of the list
     *
     * @return list<array{name: string, title: string}>
     */
    private static function columns(?array $columns, array $row): array
    {
        if ($columns === null) {
            return array_map(static fn (string $name): array => ['name' => $name, 'title' => $name], ListExportValues::defaultColumns($row));
        }
        $errors = [];
        foreach ($columns as $index => $column) {
            if (!ListExportValues::isKnown($row, $column['name'])) {
                $errors[] = ['field' => 'columns.' . $index . '.name', 'code' => 'unknown'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $columns;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<mixed>         $options
     */
    private function finish(int $id, array $row, array $options, int $done): void
    {
        $format = (string) $row['format'];
        $target = $this->files->path($id, $format);
        $titles = array_map('strval', array_column(self::decode($row['fields']), 'title'));
        TableWriter::write(
            $target,
            $format,
            $titles,
            $this->files->rows($id),
            (string) ($options['delimiter'] ?? ';'),
            (string) ($options['encoding'] ?? 'UTF-8'),
            (string) ($options['decimal'] ?? ','),
            'Export'
        );
        @chmod($target, 0600);
        $this->files->deleteCollected($id);
        $this->store->update($id, [
            'status' => 'done',
            // Rows may have been added or deleted since the export was created
            'total' => $done,
            'background' => 0,
            'next_cursor' => null,
            'finished_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    private static function requireAllowed(ExportableList $list, AdminApiContext $context): void
    {
        if (!$list->isAllowed($context)) {
            throw ProblemException::forbidden('Your role does not have the privilege for this request.');
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function isExpired(array $row): bool
    {
        $created = date_create_immutable((string) $row['created_at']);

        return $created === false || $created->getTimestamp() < time() - self::MAX_AGE;
    }

    /**
     * @param array<mixed> $data
     */
    private static function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
