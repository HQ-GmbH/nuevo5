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

namespace Nuevo5\AdminApi\Runs;

/**
 * Progress of a run in the form all kinds of runs share.
 */
final class RunProgress
{
    /**
     * @param string                    $status     status of the module
     * @param int                       $done       rows worked on
     * @param int|null                  $total      null if the size is not known yet
     * @param bool                      $finished   nothing goes on until somebody starts something (also a checked import)
     * @param array<string, mixed>|null $result     small result of the module, without personal data
     * @param string|null               $startedAt  "YYYY-MM-DD HH:MM:SS"
     * @param string|null               $finishedAt "YYYY-MM-DD HH:MM:SS"
     */
    public function __construct(
        public readonly string $status,
        public readonly int $done,
        public readonly ?int $total,
        public readonly bool $finished,
        public readonly bool $background = false,
        public readonly ?string $backgroundError = null,
        public readonly ?array $result = null,
        public readonly ?string $startedAt = null,
        public readonly ?string $finishedAt = null,
    ) {
    }

    /**
     * Progress of a run in s_nuevo5_article_mass_edit_runs.
     *
     * @param array<string, mixed>    $run    row of the run
     * @param array<string, int>|null $result
     */
    public static function ofRow(array $run, int $done, int $total, bool $finished, ?array $result = null): self
    {
        $background = BackgroundRuns::present($run);

        return new self(
            (string) $run['status'],
            $done,
            $total,
            $finished,
            $background['background'],
            $background['backgroundError'],
            $result,
            self::time($run['created_at'] ?? null),
            self::time($run['finished_at'] ?? null)
        );
    }

    /**
     * @return array{type: string, id: int, status: string, done: int, total: int|null, background: bool, backgroundError: string|null, finished: bool, result: object|null, startedAt: string|null, finishedAt: string|null}
     */
    public function toArray(string $type, int $id): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'status' => $this->status,
            'done' => $this->done,
            'total' => $this->total,
            'background' => $this->background,
            'backgroundError' => $this->backgroundError,
            'finished' => $this->finished,
            'result' => $this->result !== null ? (object) $this->result : null,
            'startedAt' => $this->startedAt,
            'finishedAt' => $this->finishedAt,
        ];
    }

    private static function time(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? $value : null;
    }
}
