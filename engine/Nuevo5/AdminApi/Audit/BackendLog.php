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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Writes entries of the backend log (s_core_log): who did what and when. Never pass values from the request: the log
 * is visible to everybody with the privilege "log" read.
 */
class BackendLog
{
    public function __construct(
        private readonly Connection $connection,
        private readonly IpAnonymizerInterface $ipAnonymizer,
    ) {
    }

    public function write(string $key, string $text, AdminApiContext $context, Request $request): void
    {
        $ip = $request->getClientIp();
        $this->connection->insert('s_core_log', [
            'type' => 'backend',
            '`key`' => self::storable($key, 255),
            'text' => self::storable($text, 4000),
            'date' => date('Y-m-d H:i:s'),
            'user' => self::storable(self::userName($context), 255),
            'ip_address' => $ip !== null ? $this->ipAnonymizer->anonymize($ip) : '',
            'user_agent' => self::storable((string) $request->headers->get('User-Agent', ''), 255),
            'value4' => '',
        ]);
    }

    /**
     * True if this user has written the same entry within the last minutes.
     */
    public function wroteRecently(string $key, string $text, AdminApiContext $context, int $minutes): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM s_core_log WHERE `key` = ? AND text = ? AND user = ? AND `date` > ? LIMIT 1',
            [self::storable($key, 255), self::storable($text, 4000), self::storable(self::userName($context), 255), date('Y-m-d H:i:s', time() - $minutes * 60)]
        ) !== false;
    }

    /**
     * Unambiguous name for the text of an entry; the column "user" holds the display name, which may change.
     */
    public static function actor(AdminApiContext $context): string
    {
        $token = $context->getIntegrationTokenId();
        if ($token !== null) {
            return 'access token ' . $token;
        }
        $identity = $context->getIdentity();

        return 'backend user ' . (int) ($identity->id ?? 0) . ' (' . ($identity->username ?? '') . ')';
    }

    private static function userName(AdminApiContext $context): string
    {
        $identity = $context->getIdentity();

        return (string) ($identity->name ?? $identity->username ?? '');
    }

    /**
     * The table stores three bytes per character at most.
     */
    private static function storable(string $text, int $maxLength): string
    {
        $text = (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '?', mb_scrub($text, 'UTF-8'));

        return mb_substr($text, 0, $maxLength);
    }
}
