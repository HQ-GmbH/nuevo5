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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Who an export belongs to: a backend user or an access token. Nobody else sees or downloads it.
 */
final class ListExportOwner
{
    private function __construct(
        public readonly ?int $userId,
        public readonly ?int $tokenId,
        public readonly string $name,
    ) {
    }

    public static function of(AdminApiContext $context): self
    {
        $identity = $context->getIdentity();
        $name = mb_substr((string) ($identity->name ?? $identity->username ?? ''), 0, 255);
        $tokenId = $context->getIntegrationTokenId();
        if ($tokenId !== null) {
            return new self(null, $tokenId, $name);
        }
        $userId = (int) ($identity->id ?? 0);
        if ($userId < 1) {
            throw ProblemException::forbidden();
        }

        return new self($userId, null, $name);
    }

    /**
     * @param array<string, mixed> $row record of an export
     */
    public function owns(array $row): bool
    {
        if ($this->tokenId !== null) {
            return $row['token_id'] !== null && (int) $row['token_id'] === $this->tokenId;
        }

        return $row['token_id'] === null && $row['user_id'] !== null && (int) $row['user_id'] === $this->userId;
    }
}
