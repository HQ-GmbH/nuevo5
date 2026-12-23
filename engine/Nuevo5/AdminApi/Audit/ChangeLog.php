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

namespace Nuevo5\AdminApi\Audit;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Who changed something through the Admin API: every successful writing request is written to the backend log by the
 * handler, so that no module has to do it itself (docs/backend/system-info.md).
 *
 * An entry holds route, method, path, the ids of the records and the names of the fields that were sent, never their
 * values: these may be personal data or passwords.
 */
class ChangeLog
{
    public const KEY_PREFIX = 'Admin-API: ';

    private const MAX_NAMES = 20;

    /**
     * Routes that change nothing of the shop although they are writing requests: sign-in, previews, checks, and the
     * steps of runs, which are called many times and whose start is logged. Columns, views and the colour scheme of the
     * own account (user_settings) concern nobody else.
     */
    private const NO_CHANGE = '/^auth\.|^user_settings\.|\.(?:preview(?:_\w+|\.(?:stop|remove))?|check|analyze|step|test_sql)$|^customer_streams\.(?:index|search_index)$/';

    /**
     * Routes that write a more detailed entry themselves.
     */
    private const OWN_ENTRY = '/^(?:list_exports\.\w+|articles\.preview|customers\.login_as|mail_templates\.test_mail|number_ranges\.number|logs\.backend\.delete|system_checks\.cron_alert\.test_mail)$/';

    /**
     * Fields of the protocol, not of the record.
     */
    private const PROTOCOL_FIELDS = ['changed', 'force', 'confirmed', 'ids'];

    public function __construct(
        private readonly BackendLog $log,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Never throws: the change is saved already.
     */
    public function record(string $route, string $path, Request $request, Response $response, AdminApiContext $context): void
    {
        if (!self::isLogged($route, $response->getStatusCode()) || !$context->isAuthenticated()) {
            return;
        }
        try {
            $this->log->write(self::KEY_PREFIX . $route, self::describe($path, $request, $response) . ', ' . BackendLog::actor($context), $context, $request);
        } catch (Throwable $exception) {
            $this->logger->error('Admin API: the change could not be written to the backend log', ['exception' => $exception, 'route' => $route]);
        }
    }

    public static function isLogged(string $route, int $status): bool
    {
        return $status >= 200 && $status < 300 && preg_match(self::NO_CHANGE, $route) !== 1 && preg_match(self::OWN_ENTRY, $route) !== 1;
    }

    /**
     * E.g. "PUT /v1/units/3, fields: name, unit" or "POST /v1/customers/delete, 2 records: 7, 9".
     */
    public static function describe(string $path, Request $request, Response $response): string
    {
        $text = $request->getMethod() . ' ' . mb_substr($path, 0, 500);
        $body = $request->getContentTypeFormat() === 'json' ? json_decode($request->getContent(), true) : null;
        $body = \is_array($body) && !array_is_list($body) ? $body : [];

        $ids = $body['ids'] ?? null;
        if (\is_array($ids) && $ids !== []) {
            $shown = array_filter(\array_slice($ids, 0, self::MAX_NAMES), \is_int(...));
            $text .= ', ' . \count($ids) . ' records' . ($shown !== [] ? ': ' . implode(', ', $shown) . (\count($ids) > \count($shown) ? ', …' : '') : '');
        }
        $names = array_values(array_diff(array_map('strval', array_keys($body)), self::PROTOCOL_FIELDS));
        if ($names !== []) {
            $shown = array_map(static fn (string $name): string => preg_match('/^[A-Za-z][\w.-]{0,63}$/D', $name) === 1 ? $name : '?', \array_slice($names, 0, self::MAX_NAMES));
            $text .= ', fields: ' . implode(', ', $shown) . (\count($names) > self::MAX_NAMES ? ', …' : '');
        }
        if ($response->getStatusCode() === 201 && $response instanceof JsonResponse) {
            $created = json_decode((string) $response->getContent(), true);
            if (\is_array($created) && \is_int($created['id'] ?? null)) {
                $text .= ', new record: ' . $created['id'];
            }
        }

        return $text;
    }
}
