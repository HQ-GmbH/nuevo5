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

namespace Nuevo5\AdminApi\NumberRange;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Who changed a number range: every change is written to the backend log (s_core_log, module "Log") in the transaction
 * of the change, and to the core log.
 */
final class NumberRangeLog
{
    public const KEY = 'Number range';

    public function __construct(
        private readonly Connection $connection,
        private readonly IpAnonymizerInterface $ipAnonymizer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function write(string $text, AdminApiContext $context, Request $request): void
    {
        $identity = $context->getIdentity();
        $user = 'backend user ' . (int) ($identity->id ?? 0) . ' (' . ($identity->username ?? '') . ')';
        $this->logger->notice('Number range ' . $text, ['user' => $user]);
        $ip = $request->getClientIp();
        $this->connection->insert('s_core_log', [
            'type' => 'backend',
            '`key`' => self::KEY,
            'text' => $text . ', ' . $user,
            'date' => date('Y-m-d H:i:s'),
            'user' => mb_substr((string) ($identity->name ?? $identity->username ?? ''), 0, 255),
            'ip_address' => $ip !== null ? $this->ipAnonymizer->anonymize($ip) : '',
            'user_agent' => mb_substr((string) $request->headers->get('User-Agent', ''), 0, 255),
            'value4' => '',
        ]);
    }
}
