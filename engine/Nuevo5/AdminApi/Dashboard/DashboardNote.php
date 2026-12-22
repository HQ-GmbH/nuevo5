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

namespace Nuevo5\AdminApi\Dashboard;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;

/**
 * Note of a backend user, the same as in the widget "Notizzettel" of the classic backend (s_plugin_widgets_notes): notes
 * written there appear here and the other way round.
 */
class DashboardNote
{
    /**
     * Bytes: the column is a TEXT, which MySQL cuts off or refuses above 65,535 bytes
     */
    public const MAX_BYTES = 65535;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{text: string, changed: string}
     */
    public function read(int $userId): array
    {
        // The table has no unique key; as in the classic backend the first row counts
        $text = $this->connection->fetchOne('SELECT notes FROM s_plugin_widgets_notes WHERE userID = ? ORDER BY id LIMIT 1', [$userId]);
        $text = \is_string($text) ? $text : '';

        return ['text' => $text, 'changed' => ChangeGuard::fingerprint(['notes' => $text])];
    }

    /**
     * Checks and writes in one transaction. The row of the user is locked, as there may be no note yet.
     *
     * @param Closure(string): mixed $check gets "changed" of the stored note and throws if it is not the one the user saw
     *
     * @return array{text: string, changed: string}
     */
    public function write(int $userId, string $text, Closure $check): array
    {
        return $this->connection->transactional(function () use ($userId, $text, $check): array {
            $this->connection->fetchOne('SELECT id FROM s_core_auth WHERE id = ? FOR UPDATE', [$userId]);
            $check($this->read($userId)['changed']);

            return $this->store($userId, $text);
        });
    }

    /**
     * @return array{text: string, changed: string}
     */
    private function store(int $userId, string $text): array
    {
        $exists = $this->connection->fetchOne('SELECT id FROM s_plugin_widgets_notes WHERE userID = ? ORDER BY id LIMIT 1', [$userId]);
        if ($exists !== false) {
            // All rows of the user: the classic backend does not say which one it reads
            $this->connection->update('s_plugin_widgets_notes', ['notes' => $text], ['userID' => $userId]);
        } else {
            $this->connection->insert('s_plugin_widgets_notes', ['userID' => $userId, 'notes' => $text]);
        }

        return $this->read($userId);
    }
}
