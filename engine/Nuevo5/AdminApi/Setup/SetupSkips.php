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

namespace Nuevo5\AdminApi\Setup;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Severity;

/**
 * Items marked as not needed, with the reason. They are stored with the findings of the system check that are marked as
 * intended, under keys no system check has.
 *
 * @phpstan-type Skip array{reason: string, user: string|null, createdAt: string}
 */
class SetupSkips
{
    public const MAX_REASON = 500;

    private const PREFIX = 'setup-';
    private const NOT_NEEDED = 'not_needed';

    public function __construct(
        private readonly Connection $connection,
        private readonly Acknowledgements $acknowledgements,
    ) {
    }

    /**
     * @return array<string, Skip> by item
     */
    public function all(): array
    {
        $skips = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT a.check_key, a.comment, a.created_at, u.username
               FROM ' . Acknowledgements::TABLE . ' a
               LEFT JOIN s_core_auth u ON u.id = a.user_id
              WHERE a.check_key LIKE ? AND a.reason = ?',
            [self::PREFIX . '%', self::NOT_NEEDED]
        ) as $row) {
            $skips[substr((string) $row['check_key'], \strlen(self::PREFIX))] = [
                'reason' => (string) $row['comment'],
                'user' => $row['username'] !== null ? (string) $row['username'] : null,
                'createdAt' => (new DateTimeImmutable((string) $row['created_at']))->format(DATE_ATOM),
            ];
        }

        return $skips;
    }

    public function add(string $item, string $reason, ?int $userId): void
    {
        $this->acknowledgements->add(self::PREFIX . $item, [CheckFinding::of(self::NOT_NEEDED, Severity::Hint)], $reason, $userId, new DateTimeImmutable(), null);
    }

    public function remove(string $item): void
    {
        $this->acknowledgements->remove(self::PREFIX . $item, 0, self::NOT_NEEDED);
    }
}
