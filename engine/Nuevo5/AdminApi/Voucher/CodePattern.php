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

namespace Nuevo5\AdminApi\Voucher;

/**
 * Pattern of individual voucher codes: "%s" stands for a random letter, "%d" for a random digit, everything else is
 * part of every code, e.g. "SUMMER-%s%s%s%s%d%d%d%d". Without a pattern a code has ten characters that are easy to
 * tell apart (no 0 and O, no 1 and I). The random numbers are those for security purposes.
 */
final class CodePattern
{
    public const MAX_LENGTH = 100;

    /**
     * There must be this many possible codes for each code of a voucher, so that nobody finds one by trying.
     */
    public const POSSIBILITIES_PER_CODE = 10000;

    private const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private const DIGITS = '0123456789';

    private const CLEAR = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const DEFAULT_LENGTH = 10;

    /**
     * Characters every keyboard has and that neither the address of a page nor the shop changes.
     */
    private const FIXED = '/^[A-Za-z0-9._+#*!:\/-]$/D';

    /**
     * @param list<string> $parts alphabet of each character; one character: always the same
     */
    private function __construct(private readonly array $parts)
    {
    }

    /**
     * Null if the pattern is invalid: other characters, too long or nothing random.
     */
    public static function parse(?string $pattern): ?self
    {
        if ($pattern === null || $pattern === '') {
            return new self(array_fill(0, self::DEFAULT_LENGTH, self::CLEAR));
        }
        $parts = [];
        foreach (preg_split('/(%[sd])/i', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $alphabet = match (strtolower($part)) {
                '%s' => self::LETTERS,
                '%d' => self::DIGITS,
                default => null,
            };
            if ($alphabet !== null) {
                $parts[] = $alphabet;
                continue;
            }
            foreach (str_split($part) as $character) {
                if (preg_match(self::FIXED, $character) !== 1) {
                    return null;
                }
                $parts[] = $character;
            }
        }
        $self = new self($parts);

        return \count($parts) <= self::MAX_LENGTH && $self->possibilities() > 1.0 ? $self : null;
    }

    public function possibilities(): float
    {
        return (float) array_product(array_map(static fn (string $alphabet): float => (float) \strlen($alphabet), $this->parts));
    }

    /**
     * Whether the pattern has enough codes for a voucher with this number of codes.
     */
    public function isEnoughFor(int $codes): bool
    {
        return $this->possibilities() >= (float) $codes * self::POSSIBILITIES_PER_CODE;
    }

    public function random(): string
    {
        $code = '';
        foreach ($this->parts as $alphabet) {
            $length = \strlen($alphabet);
            $code .= $length === 1 ? $alphabet : $alphabet[random_int(0, $length - 1)];
        }

        return $code;
    }
}
