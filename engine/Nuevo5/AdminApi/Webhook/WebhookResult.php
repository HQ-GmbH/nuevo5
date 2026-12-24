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

namespace Nuevo5\AdminApi\Webhook;

/**
 * What came of sending a message. The answer of the receiver itself is not kept.
 */
final class WebhookResult
{
    /**
     * Receivers that are away or busy: the whole webhook waits.
     */
    private const AWAY = ['host', 'connection', 'timeout', 'tls'];

    /**
     * @param int|null    $status HTTP status, null without an answer
     * @param string|null $error  "invalid", "https", "port", "host", "connection", "timeout", "tls", "redirect",
     *                            "status"; null: accepted
     */
    public function __construct(
        public readonly ?int $status,
        public readonly int $milliseconds,
        public readonly ?string $error,
    ) {
    }

    public static function ofStatus(int $status, int $milliseconds): self
    {
        return new self($status, $milliseconds, match (true) {
            $status >= 200 && $status < 300 => null,
            $status >= 300 && $status < 400 => 'redirect',
            default => 'status',
        });
    }

    /**
     * The receiver wants no more messages.
     */
    public function isGone(): bool
    {
        return $this->status === 410;
    }

    public function isAway(): bool
    {
        return \in_array($this->error, self::AWAY, true) || $this->status === 429 || ($this->status !== null && $this->status >= 500);
    }
}
