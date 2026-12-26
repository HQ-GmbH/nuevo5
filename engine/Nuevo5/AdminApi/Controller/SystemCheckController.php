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
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\Check\CronChecks;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckOverview;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRegistry;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRunner;
use Symfony\Component\HttpFoundation\Request;

/**
 * Traffic light of the shop: server, security, data and cron jobs (docs/backend/system-check.md).
 */
final class SystemCheckController
{
    private const MAX_FINDINGS = 200;

    private const MAX_COMMENT = 500;

    /**
     * Security findings may be accepted for a while, not for ever.
     */
    private const MAX_SECURITY_DAYS = 180;

    private const TIME_LIMIT = 300;

    public function __construct(
        private readonly Connection $connection,
        private readonly SystemCheckRegistry $registry,
        private readonly SystemCheckRunner $runner,
        private readonly SystemCheckOverview $overview,
        private readonly Acknowledgements $acknowledgements,
        private readonly RecordLabels $labels,
    ) {
    }

    /**
     * Last results; only the cron jobs and the maintenance mode are read now.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks', methods: ['GET'], name: 'system_checks.list', acl: 'systeminfo:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return $this->overview->read($context, new CheckContext($request));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/summary', methods: ['GET'], name: 'system_checks.summary', acl: 'systeminfo:read')]
    public function summary(Request $request, AdminApiContext $context): array
    {
        return $this->overview->summary($context, new CheckContext($request));
    }

    /**
     * For a monitoring from outside, which notices as well that the whole server stands still. Needs only this right, so
     * its token cannot read anything else. Writes nothing.
     *
     * @return array{status: string}
     */
    #[AdminRoute(path: '/system-checks/heartbeat', methods: ['GET'], name: 'system_checks.heartbeat', acl: 'systeminfo:heartbeat')]
    public function heartbeat(Request $request, AdminApiContext $context): array
    {
        $findings = $this->registry->get(CronChecks::KEY)->findings(new CheckContext($request), self::MAX_FINDINGS);
        if ($findings !== []) {
            $problems = array_values(array_unique(array_map(static fn (CheckFinding $finding): string => $finding->reason, $findings)));
            throw new ProblemException(503, 'Service Unavailable', 'There is a problem with the cron jobs of the shop.', 'about:blank', [], null, ['code' => 'cron_late', 'problems' => $problems]);
        }

        return ['status' => 'ok'];
    }

    /**
     * Runs checks now. "busy" lists those that are already running; their old result stays.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/check', methods: ['POST'], name: 'system_checks.check', acl: 'systeminfo:read')]
    public function check(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $keys = $body['keys'] ?? null;
        $all = $this->registry->all();
        if (array_diff_key($body, ['keys' => 0]) !== [] || !\is_array($keys) || !array_is_list($keys) || $keys === [] || \count($keys) > \count($all)) {
            throw ProblemException::badRequest('"keys" must be a list with the keys of the checks.');
        }
        $checks = [];
        foreach ($keys as $key) {
            if (!\is_string($key) || !isset($all[$key])) {
                throw ProblemException::badRequest('"keys" contains an unknown check.');
            }
            $this->assertAllowed($all[$key], $context);
            $checks[$key] = $all[$key];
        }

        @set_time_limit(self::TIME_LIMIT);
        $busy = $entries = [];
        foreach ($checks as $key => $check) {
            $checkContext = new CheckContext($request, language: DashboardController::language($context));
            if (!$this->runner->run($check, $checkContext)) {
                $busy[] = $key;
            }
            $entries[] = $this->overview->find($check, $context, $checkContext);
        }

        return ['data' => $entries, 'busy' => $busy];
    }

    /**
     * Read now, at most 200. So the shop keeps no list of customers.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/results/{key}/findings', methods: ['GET'], name: 'system_checks.findings', acl: 'systeminfo:read', requirements: ['key' => '[a-z0-9-]+'])]
    public function findings(Request $request, AdminApiContext $context): array
    {
        $check = $this->allowed($request, $context);
        $checkContext = new CheckContext($request, language: DashboardController::language($context));
        @set_time_limit(self::TIME_LIMIT);
        $findings = $check->findings($checkContext, self::MAX_FINDINGS);
        $labels = $this->labelsOf(array_map(static fn (CheckFinding $finding): array => ['record' => $finding->record, 'entityId' => $finding->entityId], $findings), $checkContext->language);

        return [
            'total' => \count($findings) < self::MAX_FINDINGS ? \count($findings) : max(\count($findings), $check->run($checkContext)->count),
            'limit' => self::MAX_FINDINGS,
            'data' => array_map(static fn (CheckFinding $finding): array => [
                'entityId' => $finding->entityId,
                'reason' => $finding->reason,
                'code' => $finding->code,
                'severity' => $finding->severity->value,
                'count' => $finding->count,
                'params' => (object) $finding->params,
                'acknowledgeable' => $check->isAcknowledgeable($finding->code),
            ] + self::record($finding->record, $finding->entityId, $finding->label, $labels), $findings),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/results/{key}/acknowledgements', methods: ['GET'], name: 'system_checks.acknowledgements', acl: 'systeminfo:read', requirements: ['key' => '[a-z0-9-]+'])]
    public function acknowledgements(Request $request, AdminApiContext $context): array
    {
        $check = $this->allowed($request, $context);
        $now = new DateTimeImmutable();
        $rows = $this->acknowledgements->list($check->key, $now, self::MAX_FINDINGS);
        $labels = $this->labelsOf($rows, DashboardController::language($context));
        $users = $this->connection->fetchAllKeyValue('SELECT id, username FROM s_core_auth WHERE id IN (?)', [array_values(array_unique(array_filter(array_column($rows, 'userId'))))], [ArrayParameterType::INTEGER]);

        return [
            'total' => $this->acknowledgements->counts($now)[$check->key] ?? 0,
            'limit' => self::MAX_FINDINGS,
            'data' => array_map(static fn (array $row): array => [
                'entityId' => $row['entityId'],
                'reason' => $row['reason'],
                'code' => $row['code'],
                'comment' => $row['comment'],
                'user' => $row['userId'] !== null ? $users[$row['userId']] ?? null : null,
                'createdAt' => (new DateTimeImmutable($row['createdAt']))->format(DATE_ATOM),
                'expiresAt' => $row['expiresAt'] !== null ? (new DateTimeImmutable($row['expiresAt']))->format(DATE_ATOM) : null,
            ] + self::record($row['record'], $row['entityId'], $row['label'], $labels), $rows),
        ];
    }

    /**
     * Marks findings as intended. Only those that exist right now: nothing can be hidden in advance.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/results/{key}/acknowledgements', methods: ['POST'], name: 'system_checks.acknowledge', acl: 'systeminfo:update', requirements: ['key' => '[a-z0-9-]+'])]
    public function acknowledge(Request $request, AdminApiContext $context): array
    {
        $check = $this->allowed($request, $context);
        $checkContext = new CheckContext($request, language: DashboardController::language($context));
        $fields = new BodyFields(JsonBody::decode($request), ['findings', 'comment', 'expiresOn']);
        $comment = trim($fields->text('comment', self::MAX_COMMENT));
        $expiresAt = $this->expiry($check, $fields, $checkContext->now);
        $wanted = [];
        $errors = [];
        foreach ($fields->rows('findings', ['entityId', 'reason'], self::MAX_FINDINGS) as $row) {
            $wanted[] = [$row->integer('entityId', 0, 4294967295), $row->text('reason', Acknowledgements::MAX_REASON), $row];
            $errors = [...$errors, ...$row->errors()];
        }
        if ($wanted === [] && !\in_array('findings', array_column($fields->errors(), 'field'), true)) {
            $fields->error('findings', 'required');
        }
        $fields->assertValid($errors);

        $existing = [];
        $ids = array_values(array_unique(array_column($wanted, 0)));
        // A record can have several reasons, e.g. one per customer group
        foreach ($check->findings($checkContext, self::MAX_FINDINGS * 50, $ids) as $finding) {
            $existing[$finding->entityId . ' ' . $finding->reason] = $finding;
        }
        $findings = [];
        foreach ($wanted as [$entityId, $reason, $row]) {
            $finding = $existing[$entityId . ' ' . $reason] ?? null;
            if ($finding === null) {
                $row->error('reason', 'not_found');
            } elseif (!$check->isAcknowledgeable($finding->code)) {
                $row->error('reason', 'not_acknowledgeable');
            } else {
                $findings[] = $finding;
            }
            $errors = [...$errors, ...$row->errors()];
        }
        $fields->assertValid($errors);

        $userId = $context->getIntegrationTokenId() === null ? (int) ($context->getIdentity()->id ?? 0) : 0;
        $this->acknowledgements->add($check->key, $findings, $comment, $userId > 0 ? $userId : null, $checkContext->now, $expiresAt);

        return $this->again($check, $context, $checkContext);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system-checks/results/{key}/acknowledgements/delete', methods: ['POST'], name: 'system_checks.acknowledgements.delete', acl: 'systeminfo:update', requirements: ['key' => '[a-z0-9-]+'])]
    public function revoke(Request $request, AdminApiContext $context): array
    {
        $check = $this->allowed($request, $context);
        $fields = new BodyFields(JsonBody::decode($request), ['entityId', 'reason']);
        $entityId = $fields->integer('entityId', 0, 4294967295);
        $reason = $fields->text('reason', Acknowledgements::MAX_REASON);
        $fields->assertValid();
        $this->acknowledgements->remove($check->key, $entityId, $reason);

        return $this->again($check, $context, new CheckContext($request));
    }

    /**
     * Last day the acknowledgement is valid; the finding appears again the day after.
     */
    private function expiry(SystemCheck $check, BodyFields $fields, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $value = $fields->optionalText('expiresOn', 10);
        $isSecurity = $check->group === SystemCheck::GROUP_SECURITY;
        if ($value === '') {
            if ($isSecurity) {
                $fields->error('expiresOn', 'required');
            }

            return null;
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($day === false || $day->format('Y-m-d') !== $value) {
            $fields->error('expiresOn', 'type');

            return null;
        }
        $today = $now->setTime(0, 0);
        if ($day < $today) {
            $fields->error('expiresOn', 'min');
        } elseif ($isSecurity && $day > $today->modify('+' . self::MAX_SECURITY_DAYS . ' days')) {
            $fields->error('expiresOn', 'max');
        }

        return $day->modify('+1 day');
    }

    /**
     * The result without what was just marked or with what was just taken back.
     *
     * @return array<string, mixed>
     */
    private function again(SystemCheck $check, AdminApiContext $context, CheckContext $checkContext): array
    {
        $busy = $this->runner->run($check, $checkContext) ? [] : [$check->key];

        return ['data' => [$this->overview->find($check, $context, $checkContext)], 'busy' => $busy];
    }

    private function allowed(Request $request, AdminApiContext $context): SystemCheck
    {
        $check = $this->registry->get((string) $request->attributes->get('key'));
        $this->assertAllowed($check, $context);

        return $check;
    }

    private function assertAllowed(SystemCheck $check, AdminApiContext $context): void
    {
        if (!$check->isAllowed($context)) {
            throw ProblemException::forbidden('The right to see the details of this check is missing.');
        }
    }

    /**
     * @param list<array{record: string|null, entityId: int, ...}> $rows
     *
     * @return array<string, array<int, array{label: string, pageId: int, pageName: string|null}>>
     */
    private function labelsOf(array $rows, string $language): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if ($row['record'] !== null) {
                $ids[$row['record']][$row['entityId']] = $row['entityId'];
            }
        }
        $labels = [];
        foreach ($ids as $record => $list) {
            $labels[$record] = $this->labels->find($record, array_values($list), $language);
        }

        return $labels;
    }

    /**
     * @param array<string, array<int, array{label: string, pageId: int, pageName: string|null}>> $labels
     *
     * @return array{label: string|null, record: array{type: string, id: int, name: string|null}|null}
     */
    private static function record(?string $record, int $entityId, ?string $label, array $labels): array
    {
        $found = $record !== null ? $labels[$record][$entityId] ?? null : null;

        return [
            'label' => $found['label'] ?? $label,
            'record' => $record !== null && $found !== null ? ['type' => $record, 'id' => $found['pageId'], 'name' => $found['pageName']] : null,
        ];
    }
}
