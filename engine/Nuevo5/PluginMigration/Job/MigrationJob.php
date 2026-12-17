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

namespace Nuevo5\PluginMigration\Job;

use DateTimeImmutable;

/**
 * One upload in the plugin migration of the backend (step M1c): the extracted plugin, its report and, after
 * "apply", the adapted copy. Belongs to one backend user.
 */
final class MigrationJob
{
    /**
     * @param array<string, mixed>      $report        report of the uploaded plugin (ScanReport::toArray())
     * @param array<string, mixed>|null $reportAfter   report of the adapted copy
     * @param string|null               $installedName name of the plugin copied into the shop
     * @param string|null               $installedTo   directory of the copied plugin, relative to the shop
     */
    public function __construct(
        public readonly string $id,
        public readonly int $userId,
        public readonly DateTimeImmutable $createdAt,
        public readonly array $report,
        public readonly bool $consentRequired,
        public readonly string $consentRequest,
        public readonly ?DateTimeImmutable $consentGivenAt = null,
        public readonly ?DateTimeImmutable $appliedAt = null,
        public readonly ?array $reportAfter = null,
        public readonly int $changedFiles = 0,
        public readonly ?DateTimeImmutable $installedAt = null,
        public readonly ?string $installedName = null,
        public readonly ?string $installedTo = null,
        public readonly ?DateTimeImmutable $activatedAt = null,
    ) {
    }

    /**
     * The plugin may be adapted: it has a recognised open-source licence or the user confirmed the written consent
     * of the vendor.
     */
    public function mayAdapt(): bool
    {
        return !$this->consentRequired || $this->consentGivenAt !== null;
    }

    public function expiresAt(): DateTimeImmutable
    {
        return $this->createdAt->modify('+' . MigrationJobs::LIFETIME_SECONDS . ' seconds');
    }

    /**
     * @return array<string, mixed>
     */
    public function toMeta(): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->userId,
            'createdAt' => $this->createdAt->format(DATE_ATOM),
            'consentRequired' => $this->consentRequired,
            'consentRequest' => $this->consentRequest,
            'consentGivenAt' => $this->consentGivenAt?->format(DATE_ATOM),
            'appliedAt' => $this->appliedAt?->format(DATE_ATOM),
            'changedFiles' => $this->changedFiles,
            'installedAt' => $this->installedAt?->format(DATE_ATOM),
            'installedName' => $this->installedName,
            'installedTo' => $this->installedTo,
            'activatedAt' => $this->activatedAt?->format(DATE_ATOM),
        ];
    }
}
