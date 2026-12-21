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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Who exported personal data: creating and downloading an export of a list with personal data is written to the
 * backend log (s_core_log, module "Log") and the core log, like "Log in as customer". The entry names list, rows,
 * columns and the filters used, but never their values, because these may be personal data as well.
 */
class ListExportLog
{
    public const KEY = 'List export';

    public function __construct(
        private readonly Connection $connection,
        private readonly IpAnonymizerInterface $ipAnonymizer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param string               $event "created" or "downloaded"
     * @param array<string, mixed> $row   record of the export
     */
    public function write(string $event, array $row, AdminApiContext $context, Request $request): void
    {
        $identity = $context->getIdentity();
        $owner = $context->getIntegrationTokenId() !== null
            ? 'access token ' . $context->getIntegrationTokenId()
            : 'backend user ' . (int) ($identity->id ?? 0) . ' (' . ($identity->username ?? '') . ')';
        $filters = self::filterNames((string) $row['list_query']);
        $columns = array_column(ListExportRuns::decode($row['fields']), 'name');

        $this->logger->notice('List export ' . $event, ['export' => (int) $row['id'], 'list' => $row['list_path'], 'rows' => (int) $row['total'], 'owner' => $owner]);
        $ip = $request->getClientIp();
        $this->connection->insert('s_core_log', [
            'type' => 'backend',
            '`key`' => self::KEY,
            'text' => \sprintf(
                '%s: list %s, export %d (%s), %d rows, columns: %s, filters: %s, %s',
                $event,
                $row['list_path'],
                $row['id'],
                $row['format'],
                $row['total'],
                implode(', ', $columns),
                $filters === [] ? 'none' : implode(', ', $filters),
                $owner
            ),
            'date' => date('Y-m-d H:i:s'),
            'user' => mb_substr((string) ($identity->name ?? $identity->username ?? ''), 0, 255),
            'ip_address' => $ip !== null ? $this->ipAnonymizer->anonymize($ip) : '',
            'user_agent' => mb_substr((string) $request->headers->get('User-Agent', ''), 0, 255),
            'value4' => '',
        ]);
    }

    /**
     * Names of the columns filtered by and of further conditions, without values: "filter[city][contains]=x&q=y"
     * is ["city", "q"].
     *
     * @return list<string>
     */
    public static function filterNames(string $query): array
    {
        parse_str($query, $parameters);
        $names = [];
        foreach ($parameters as $name => $value) {
            if ($name === 'filter' && \is_array($value)) {
                $names = array_merge($names, array_map('strval', array_keys($value)));
            } elseif ($name !== 'sort' && $value !== '') {
                $names[] = (string) $name;
            }
        }

        return $names;
    }
}
