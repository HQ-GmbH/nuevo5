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

namespace Nuevo5\Components\Api;

use Enlight_Exception;
use Shopware\Components\Api\Exception\ApiException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The REST API does not delete a record because others need it: status 409.
 */
final class RecordInUseException extends Enlight_Exception implements ApiException
{
    /**
     * @param array<string, int> $usages number of records by type, empty if the record is never deleted
     */
    public function __construct(string $message, public readonly array $usages = [])
    {
        if ($usages !== []) {
            $message .= ' In use by: ' . implode(', ', array_map(
                static fn (string $type, int $count): string => sprintf('%s (%d)', $type, $count),
                array_keys($usages),
                $usages
            )) . '.';
        }
        parent::__construct($message, Response::HTTP_CONFLICT);
    }
}
