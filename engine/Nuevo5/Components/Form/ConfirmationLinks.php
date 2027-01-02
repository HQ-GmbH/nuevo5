<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Nuevo5\Components\Form;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\SerializedText;
use Shopware\Components\Random;
use Throwable;

/**
 * Forms of the shop that wait in s_core_optin until the visitor opens the link in the mail (double opt-in).
 */
final class ConfirmationLinks
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<array-key, mixed> $data the form
     *
     * @return string hash for the link
     */
    public function create(string $type, array $data): string
    {
        $hash = Random::getAlphanumericString(32);
        $this->connection->executeStatement(
            'INSERT INTO s_core_optin (datum, hash, data, type) VALUES (NOW(), ?, ?, ?)',
            [$hash, SerializedText::pack($data), $type]
        );

        return $hash;
    }

    /**
     * The form and when it was sent; null if the link is unknown, used or its data is damaged.
     *
     * @return array{data: array<array-key, mixed>, datum: string}|null
     */
    public function find(string $type, mixed $hash): ?array
    {
        $row = \is_string($hash) && $hash !== ''
            ? $this->connection->fetchAssociative('SELECT data, datum FROM s_core_optin WHERE hash = ? AND type = ?', [$hash, $type])
            : false;
        $data = $row !== false ? SerializedText::unpack((string) $row['data']) : null;

        return \is_array($data) ? ['data' => $data, 'datum' => (string) $row['datum']] : null;
    }

    /**
     * Uses the link up and saves the form, both or nothing: the link stays valid if $save throws or returns false.
     * Of two requests at the same time only one saves.
     *
     * @param Closure(): mixed $save
     *
     * @return bool whether the form was saved
     */
    public function redeem(string $type, string $hash, Closure $save): bool
    {
        $this->connection->beginTransaction();
        try {
            $saved = (int) $this->connection->executeStatement('DELETE FROM s_core_optin WHERE hash = ? AND type = ?', [$hash, $type]) === 1
                && $save() !== false;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
        $saved ? $this->connection->commit() : $this->connection->rollBack();

        return $saved;
    }
}
