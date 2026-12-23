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
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Audit\BackendLog;
use Nuevo5\AdminApi\Audit\ChangeLog;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\SystemLog\LogLine;
use Nuevo5\AdminApi\SystemLog\LogReader;
use Nuevo5\AdminApi\SystemLog\LogRedactor;
use Nuevo5\AdminApi\SystemLog\SystemLogFiles;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Backend log (who changed what) and system logs (technical messages of the shop), classic module "Log"
 * (docs/backend/system-info.md).
 *
 * Privileges: "log" read and delete for the backend log, "log" system for the log files. Reading and downloading a log
 * file and deleting entries are written to the backend log.
 */
final class LogController
{
    public const KEY_DELETED = 'Backend log: entries deleted';
    public const KEY_VIEWED = 'System log: viewed';
    public const KEY_DOWNLOADED = 'System log: downloaded';

    private const MAX_DELETE = 500;

    /**
     * Turning pages of the same file does not need an entry each time.
     */
    private const VIEW_MINUTES = 10;

    private const FILE = ['name' => '[A-Za-z0-9_.-]{1,200}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly BackendLog $log,
        private readonly SystemLogFiles $files,
        private readonly LogReader $reader,
        private readonly LogRedactor $redactor,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'l.id', ListColumn::TYPE_INTEGER),
            new ListColumn('date', 'l.`date`', ListColumn::TYPE_DATETIME),
            new ListColumn('user', 'l.user', searchable: true),
            new ListColumn('type', 'l.type'),
            new ListColumn('module', 'l.`key`', searchable: true),
            new ListColumn('ipAddress', 'l.ip_address', searchable: true),
            new ListColumn('text', 'l.text', sortable: false, searchable: true, operators: ['contains']),
        ], '-date,-id', 'l.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/logs/backend/schema', methods: ['GET'], name: 'logs.backend.schema', acl: 'log:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/logs/backend', methods: ['GET'], name: 'logs.backend.list', acl: 'log:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('backend-protokoll', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('l.id', 'l.`date` AS log_date', 'l.user', 'l.type', 'l.`key` AS log_key', 'LEFT(l.text, 20000) AS text', 'l.ip_address', 'l.user_agent')
            ->from('s_core_log', 'l');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map($this->present(...), $rows), $total, $query, $rows);
    }

    /**
     * Deletes entries. Entries about deletions and about exports of personal data stay until their retention period
     * ends, so that nobody can remove the trace.
     *
     * @return array{deleted: int, kept: int}
     */
    #[AdminRoute(path: '/logs/backend/delete', methods: ['POST'], name: 'logs.backend.delete', acl: 'log:delete')]
    public function delete(Request $request, AdminApiContext $context): array
    {
        $ids = JsonBody::ids(JsonBody::decode($request), self::MAX_DELETE);

        return $this->connection->transactional(function () use ($ids, $context, $request): array {
            $deleted = (int) $this->connection->executeStatement(
                'DELETE FROM s_core_log WHERE id IN (:ids) AND `key` NOT IN (:kept)',
                ['ids' => $ids, 'kept' => [self::KEY_DELETED, ListExportLog::KEY]],
                ['ids' => ArrayParameterType::INTEGER, 'kept' => ArrayParameterType::STRING]
            );
            $kept = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_log WHERE id IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
            if ($deleted > 0) {
                $this->log->write(self::KEY_DELETED, sprintf('%d entries (ids %d to %d), %s', $deleted, min($ids), max($ids), BackendLog::actor($context)), $context, $request);
            }

            return ['deleted' => $deleted, 'kept' => $kept];
        });
    }

    /**
     * The log files that may be read, newest day first.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/logs/system', methods: ['GET'], name: 'logs.system.list', acl: 'log:system')]
    public function files(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->files->all()];
    }

    /**
     * Entries of one file, without personal data and secrets. "next" of the answer is the "position" of the next page.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/logs/system/{name}', methods: ['GET'], name: 'logs.system.read', acl: 'log:system', requirements: self::FILE, query: ['level', 'limit', 'order', 'position', 'q'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        $file = $this->files->get((string) $request->attributes->get('name'));
        $order = QueryValue::text($request, 'order', 4) ?? 'desc';
        if (!\in_array($order, ['asc', 'desc'], true)) {
            throw ProblemException::badRequest('"order" must be asc or desc.');
        }
        $level = QueryValue::text($request, 'level', 20);
        if ($level !== null && !\in_array($level, LogLine::LEVELS, true)) {
            throw ProblemException::badRequest(sprintf('"level" must be one of: %s.', implode(', ', LogLine::LEVELS)));
        }
        $position = $request->query->has('position') ? self::position($request) : null;
        $page = $this->reader->page(
            $this->files->path($file),
            $position,
            $order === 'desc',
            QueryValue::int($request, 'limit', 50, 1, 200),
            $level,
            QueryValue::text($request, 'q', 100)
        );
        $text = $file['name'] . ', ' . BackendLog::actor($context);
        if (!$this->log->wroteRecently(self::KEY_VIEWED, $text, $context, self::VIEW_MINUTES)) {
            $this->log->write(self::KEY_VIEWED, $text, $context, $request);
        }

        return ['file' => $file] + $page;
    }

    /**
     * The whole file as text, without personal data and secrets.
     */
    #[AdminRoute(path: '/logs/system/{name}/download', methods: ['GET'], name: 'logs.system.download', acl: 'log:system', requirements: self::FILE)]
    public function download(Request $request, AdminApiContext $context): StreamedResponse
    {
        $file = $this->files->get((string) $request->attributes->get('name'));
        $this->log->write(self::KEY_DOWNLOADED, $file['name'] . ', ' . BackendLog::actor($context), $context, $request);

        $path = $this->files->path($file);
        $response = new StreamedResponse(function () use ($path): void {
            // Large files need longer than an ordinary request
            @set_time_limit(0);
            foreach ($this->reader->redactedLines($path) as $line) {
                echo $line;
                if (connection_aborted() === 1) {
                    return;
                }
            }
        });
        $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file['name'] . '.log'));

        return $response;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, date: string|null, user: string, type: string, module: string, text: string, ipAddress: string, userAgent: string, route: string|null}
     */
    private function present(array $row): array
    {
        $key = (string) $row['log_key'];
        $date = date_create_immutable((string) $row['log_date']);
        $own = str_starts_with($key, ChangeLog::KEY_PREFIX);

        return [
            'id' => (int) $row['id'],
            'date' => $date !== false ? $date->format(DATE_ATOM) : null,
            'user' => (string) $row['user'],
            'type' => (string) $row['type'],
            'module' => $key,
            // The entries of the classic backend hold the HTML of its messages
            'text' => $own ? (string) $row['text'] : $this->redactor->text(self::plain((string) $row['text'])),
            'ipAddress' => (string) $row['ip_address'],
            'userAgent' => (string) $row['user_agent'],
            'route' => $own ? substr($key, \strlen(ChangeLog::KEY_PREFIX)) : null,
        ];
    }

    private static function plain(string $html): string
    {
        $text = strip_tags((string) preg_replace('/<br\s*\/?>/i', ' ', $html));

        return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Positions of large files exceed the range of QueryValue::int().
     */
    private static function position(Request $request): int
    {
        $value = $request->query->all()['position'] ?? null;
        if (!\is_string($value) || preg_match('/^\d{1,15}$/D', $value) !== 1) {
            throw ProblemException::badRequest('"position" must be the "next" of the previous answer.');
        }

        return (int) $value;
    }
}
