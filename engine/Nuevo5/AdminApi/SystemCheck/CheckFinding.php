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

namespace Nuevo5\AdminApi\SystemCheck;

/**
 * One thing a check has found.
 *
 * "reason" identifies the finding together with the check and the record: an acknowledgement is valid for exactly this
 * reason. "code" is the key of the text in the backend, the same as the reason unless the reason is a name or a hash.
 */
final class CheckFinding
{
    /**
     * @param int                       $entityId id of the record, 0 without one
     * @param string|null               $record   kind of record (RecordLabels), null without one
     * @param string|null               $label    name if there is no record, e.g. of a file or a setting
     * @param int                       $count    how many cases the finding stands for
     * @param array<string, int|string> $params   values for the text: numbers, names of settings and short codes only
     */
    public function __construct(
        public readonly string $reason,
        public readonly Severity $severity,
        public readonly string $code,
        public readonly int $entityId = 0,
        public readonly ?string $record = null,
        public readonly ?string $label = null,
        public readonly int $count = 1,
        public readonly array $params = [],
    ) {
    }

    /**
     * Finding of a check with fixed reasons that belongs to no record.
     *
     * @param array<string, int|string> $params
     */
    public static function of(string $reason, Severity $severity, array $params = [], int $count = 1): self
    {
        return new self($reason, $severity, $reason, count: $count, params: $params);
    }
}
