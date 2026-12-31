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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cronjob\CronjobEvents;
use Nuevo5\AdminApi\Cronjob\CronjobRepository;
use Nuevo5\AdminApi\Cronjob\CronjobTitles;
use Nuevo5\AdminApi\Cronjob\CronStatus;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Runs\BackgroundRunsCronSubscriber;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\SystemLog\LogRedactor;
use Nuevo5\Components\Cron\CronjobRuns;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cron jobs (settings form "CronJob" of the classic module; docs/backend/system-info.md).
 *
 * No route runs a job: "run" only makes it due, the cron of the server starts it.
 *
 * @phpstan-import-type CronjobRow from CronjobRepository
 *
 * @phpstan-type CronjobInput array{name: string, action: string, interval: int, active: bool, disableOnError: bool, informTemplate: string, informMail: string}
 */
final class CronjobController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const FIELDS = ['name', 'action', 'interval', 'active', 'disableOnError', 'informTemplate', 'informMail', 'nextRunAt'];

    private const MAX_INTERVAL = 315360000;

    /**
     * Placeholder of the settings for the e-mail address of the shop.
     */
    private const SHOP_MAIL = '{$sConfig.sMAIL}';

    /**
     * Slower than this, waiting runs of the background processing would seem to stand still.
     */
    private const MAX_BACKGROUND_INTERVAL = 60;

    public function __construct(
        private readonly Connection $connection,
        private readonly CronjobRepository $cronjobs,
        private readonly CronjobEvents $events,
        private readonly CronStatus $status,
        private readonly LogRedactor $redactor,
    ) {
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/cronjobs/schema', methods: ['GET'], name: 'cronjobs.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return $this->definition(DashboardController::language($context))->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/cronjobs', methods: ['GET'], name: 'cronjobs.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('cronjobs', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $language = DashboardController::language($context);
        $definition = $this->definition($language);
        $query = $definition->parse($request);
        $builder = $this->cronjobs->query();
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(fn (array $row): array => $this->present(CronjobRepository::row($row), $language), $rows), $total, $query, $rows);
    }

    /**
     * How the cron of the server is set up and whether it works.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/cronjobs/status', methods: ['GET'], name: 'cronjobs.status', acl: 'config:read')]
    public function status(Request $request, AdminApiContext $context): array
    {
        return $this->status->read();
    }

    /**
     * Events of the shop and the active plugins that have no cron job yet.
     *
     * @return array{data: list<array{action: string, plugin: string|null}>}
     */
    #[AdminRoute(path: '/cronjobs/actions', methods: ['GET'], name: 'cronjobs.actions', acl: 'config:read')]
    public function actions(Request $request, AdminApiContext $context): array
    {
        $used = [];
        foreach ($this->connection->fetchFirstColumn('SELECT action FROM s_crontab') as $action) {
            $used[strtolower(CronjobRepository::event((string) $action))] = true;
        }
        $free = array_values(array_diff_key($this->events->known(), $used));

        return ['data' => array_map(static fn (array $entry): array => ['action' => $entry['event'], 'plugin' => $entry['plugin']], $free)];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/cronjobs/{id}', methods: ['GET'], name: 'cronjobs.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/cronjobs', methods: ['POST'], name: 'cronjobs.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $fields = new BodyFields($body, self::FIELDS);
        $input = $this->input($fields, null);
        $next = $this->nextRun($fields, $body);
        $fields->assertValid();

        $next ??= date('Y-m-d H:i:s');
        $this->connection->insert('s_crontab', self::columns($input) + ['data' => '', '`next`' => $next, '`end`' => $next, 'pluginID' => 0]);

        return ResponseFactory::json($this->load((int) $this->connection->lastInsertId(), $context), 201);
    }

    /**
     * Only the fields sent are changed. "clearResult" removes the result or error of the last run.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/cronjobs/{id}', methods: ['PUT'], name: 'cronjobs.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->cronjobs->change($id, function (array $row) use ($id, $body): void {
            $stored = self::stored($row);
            $body = ChangeGuard::check(ChangeGuard::fingerprint($stored), $body);
            $confirmed = self::flag($body, 'confirmed');
            $clearResult = self::flag($body, 'clearResult');
            unset($body['confirmed'], $body['clearResult']);

            $fields = new BodyFields($body + $stored, self::FIELDS);
            $input = $this->input($fields, $row);
            $next = $this->nextRun($fields, $body);
            $fields->assertValid();
            if (!$confirmed && self::slowsBackgroundRuns($row, $input, $next)) {
                throw new ProblemException(409, 'Conflict', 'Imports, exports and other runs in the background stand still without this cron job.', 'about:blank', [], null, ['code' => 'background_runs']);
            }

            // Switched off by its own error or never started: without end and next time it would never start
            $released = $input['active'] && !$row['active'] && $row['end'] === null && $row['runEnded']
                ? self::releaseColumns($row)
                : ['`end`' => $row['end'], '`next`' => $row['next']];
            $this->connection->update('s_crontab', self::columns($input) + [
                '`next`' => $next ?? $released['`next`'] ?? ($input['active'] ? date('Y-m-d H:i:s') : null),
                '`end`' => $released['`end`'],
                'data' => $clearResult ? '' : $row['data'],
            ], ['id' => $id]);
        });

        return $this->load($id, $context);
    }

    #[AdminRoute(path: '/cronjobs/{id}', methods: ['DELETE'], name: 'cronjobs.delete', acl: 'config:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->cronjobs->change($id, function (array $row) use ($id): void {
            if (!CronjobRepository::isDeletable($row)) {
                throw new ProblemException(409, 'Conflict', 'The shop or a plugin needs this cron job. Switch it off instead.', 'about:blank', [], null, ['code' => 'protected']);
            }
            $this->connection->delete('s_crontab', ['id' => $id]);
            $this->connection->delete(CronjobRuns::TABLE, ['cronjob_id' => $id]);
        });

        return ResponseFactory::noContent();
    }

    /**
     * Releases a run that hangs, so that the job starts again at its next time. Never while a process works on it (409
     * "running"); if that cannot be proven, only after a confirmation (409 "unclear"), because the job may then run twice.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/cronjobs/{id}/release', methods: ['POST'], name: 'cronjobs.release', acl: 'config:update', requirements: self::ID)]
    public function release(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $confirmed = self::flag($body, 'confirmed');
        $this->cronjobs->change($id, function (array $row) use ($id, $confirmed): void {
            if ($row['end'] !== null || $row['start'] === null) {
                throw new ProblemException(409, 'Conflict', 'The cron job does not hang.', 'about:blank', [], null, ['code' => 'not_blocked']);
            }
            if (!$row['runEnded'] && !$confirmed) {
                throw new ProblemException(409, 'Conflict', 'It is not certain that the last run has ended. If it still works, the cron job may run twice.', 'about:blank', [], null, ['code' => 'unclear']);
            }
            $this->connection->update('s_crontab', self::releaseColumns($row), ['id' => $id]);
        });

        return $this->load($id, $context);
    }

    /**
     * Makes the job due, so that the next call of the cron starts it. The regular times stay: the manager adds the
     * interval to the stored time, which therefore moves back by whole intervals.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/cronjobs/{id}/run', methods: ['POST'], name: 'cronjobs.run', acl: 'config:update', requirements: self::ID)]
    public function run(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->cronjobs->change($id, function (array $row) use ($id): void {
            if (!$row['active']) {
                throw new ProblemException(409, 'Conflict', 'The cron job is switched off.', 'about:blank', [], null, ['code' => 'inactive']);
            }
            if ($row['end'] === null) {
                throw new ProblemException(409, 'Conflict', 'The last run has not ended. Release the cron job first.', 'about:blank', [], null, ['code' => 'blocked']);
            }
            $this->connection->update('s_crontab', ['`next`' => date('Y-m-d H:i:s', self::dueTime($row['next'], $row['interval'], time()))], ['id' => $id]);
        });

        return $this->load($id, $context);
    }

    /**
     * The latest time up to now that fits the schedule of $next.
     */
    public static function dueTime(?string $next, int $interval, int $now): int
    {
        $time = $next !== null ? (int) strtotime($next) : $now;
        if ($time <= $now) {
            return $time;
        }

        return $interval > 0 ? $time - (int) ceil(($time - $now) / $interval) * $interval : $now;
    }

    /**
     * @param string $language "de" or "en"
     */
    private function definition(string $language): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'c.id', ListColumn::TYPE_INTEGER),
            new ListColumn('title', CronjobTitles::sql($this->connection, $language), searchable: true),
            new ListColumn('name', 'c.name', searchable: true),
            new ListColumn('action', 'c.action', searchable: true),
            new ListColumn('active', CronjobRepository::ACTIVE, ListColumn::TYPE_BOOLEAN),
            new ListColumn('interval', 'c.`interval`', ListColumn::TYPE_INTEGER),
            new ListColumn('nextRunAt', 'c.`next`', ListColumn::TYPE_DATETIME),
            new ListColumn('lastStartAt', 'c.`start`', ListColumn::TYPE_DATETIME),
            new ListColumn('lastEndAt', 'c.`end`', ListColumn::TYPE_DATETIME),
        ], 'title', 'c.id');
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $row = $this->cronjobs->find($id);
        $result = [];
        $data = CronjobRepository::result($row['data']);
        if (\is_array($data)) {
            foreach ($this->redactor->value($data) as $name => $value) {
                $text = \is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                $result[] = ['name' => (string) $name, 'value' => mb_substr($text, 0, 1000)];
            }
        } elseif (\is_scalar($data) && (string) $data !== '') {
            $result[] = ['name' => '', 'value' => mb_substr($this->redactor->text((string) $data), 0, 1000)];
        }

        return $this->present($row, DashboardController::language($context)) + [
            'disableOnError' => $row['disableOnError'],
            'informTemplate' => $row['informTemplate'],
            'informMail' => $row['informMail'],
            'result' => \array_slice($result, 0, 50),
            'handled' => $this->events->isHandled($row['action']),
            'changed' => ChangeGuard::fingerprint(self::stored($row)),
        ];
    }

    /**
     * @param CronjobRow $row
     *
     * @return array<string, mixed>
     */
    private function present(array $row, string $language): array
    {
        $error = CronjobRepository::error($row['data']);

        return [
            'id' => $row['id'],
            'title' => CronjobTitles::title($row, $language),
            'name' => $row['name'],
            'action' => $row['action'],
            'active' => $row['active'],
            'interval' => $row['interval'],
            'nextRunAt' => CronStatus::time($row['next']),
            'lastStartAt' => CronStatus::time($row['start']),
            'lastEndAt' => $row['start'] !== null ? CronStatus::time($row['end']) : null,
            'state' => CronjobRepository::state($row),
            'blocked' => $row['end'] === null && $row['start'] !== null && !$row['working'],
            'safeToRelease' => $row['runEnded'],
            'error' => $error !== null ? mb_substr($this->redactor->text($error), 0, 1000) : null,
            'origin' => CronjobRepository::origin($row),
            'plugin' => $row['pluginLabel'] ?? $row['pluginName'],
            'deletable' => CronjobRepository::isDeletable($row),
        ];
    }

    /**
     * Without the times: they change with every run.
     *
     * @param CronjobRow $row
     *
     * @return CronjobInput
     */
    private static function stored(array $row): array
    {
        return [
            'name' => $row['name'],
            'action' => $row['action'],
            'interval' => $row['interval'],
            'active' => $row['active'],
            'disableOnError' => $row['disableOnError'],
            'informTemplate' => $row['informTemplate'],
            'informMail' => $row['informMail'],
        ];
    }

    /**
     * @param CronjobRow|null $row
     *
     * @return CronjobInput
     */
    private function input(BodyFields $fields, ?array $row): array
    {
        $input = [
            'name' => $fields->text('name', 255),
            'action' => $fields->text('action', 200),
            'interval' => $fields->integer('interval', 0, self::MAX_INTERVAL),
            'active' => $fields->flag('active'),
            'disableOnError' => $fields->flag('disableOnError'),
            'informTemplate' => $fields->optionalText('informTemplate', 255),
            'informMail' => $fields->optionalText('informMail', 255),
        ];
        if ($input['action'] !== '' && $input['action'] !== ($row['action'] ?? null)) {
            if ($row !== null && CronjobRepository::origin($row) !== 'own') {
                $fields->error('action', 'protected');
            } elseif (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $input['action']) !== 1) {
                $fields->error('action', 'format');
            } elseif ($this->cronjobs->idOfEvent($input['action'], $row['id'] ?? null) !== null) {
                $fields->error('action', 'taken');
            }
        }
        if ($input['informTemplate'] !== '' && $input['informTemplate'] !== ($row['informTemplate'] ?? null)
            && $this->connection->fetchOne('SELECT 1 FROM s_core_config_mails WHERE name = ?', [$input['informTemplate']]) === false) {
            $fields->error('informTemplate', 'unknown_record');
        }
        if ($input['informMail'] !== '' && $input['informMail'] !== self::SHOP_MAIL && $input['informMail'] !== ($row['informMail'] ?? null)
            && filter_var($input['informMail'], FILTER_VALIDATE_EMAIL) === false) {
            $fields->error('informMail', 'email');
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function nextRun(BodyFields $fields, array $body): ?string
    {
        $value = $body['nextRunAt'] ?? null;
        if ($value === null) {
            return null;
        }
        $time = \is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value) === 1 ? strtotime($value) : false;
        if ($time === false || $time < 0 || $time > time() + self::MAX_INTERVAL) {
            $fields->error('nextRunAt', 'type');

            return null;
        }

        return date('Y-m-d H:i:s', $time);
    }

    /**
     * @param CronjobInput $input
     *
     * @return array{name: string, action: string, '`interval`': int, active: int, disable_on_error: int, inform_template: string, inform_mail: string}
     */
    private static function columns(array $input): array
    {
        return [
            'name' => $input['name'],
            'action' => $input['action'],
            '`interval`' => $input['interval'],
            'active' => $input['active'] ? 1 : 0,
            'disable_on_error' => $input['disableOnError'] ? 1 : 0,
            'inform_template' => $input['informTemplate'],
            'inform_mail' => $input['informMail'],
        ];
    }

    /**
     * @param CronjobRow $row
     *
     * @return array{'`end`': string, '`next`': string}
     */
    private static function releaseColumns(array $row): array
    {
        $now = date('Y-m-d H:i:s');

        return ['`end`' => $now, '`next`' => $row['next'] ?? $now];
    }

    /**
     * @param CronjobRow   $row
     * @param CronjobInput $input
     */
    private static function slowsBackgroundRuns(array $row, array $input, ?string $next): bool
    {
        return strcasecmp(CronjobRepository::event($row['action']), BackgroundRunsCronSubscriber::EVENT) === 0
            && (($row['active'] && !$input['active'])
                || ($input['interval'] > self::MAX_BACKGROUND_INTERVAL && $input['interval'] > $row['interval'])
                || ($input['active'] && $next !== null && strtotime($next) > time() + self::MAX_BACKGROUND_INTERVAL));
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
