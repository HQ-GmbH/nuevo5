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

namespace Nuevo5\Components\Config\Secret;

use SensitiveParameter;

/**
 * Content of the key file: the key in use, older ones that still open values and backups, and perhaps the next one.
 */
final class SecretKeyRing
{
    /**
     * @param non-empty-array<string, SecretKey> $keys    by id
     * @param string                             $current id of the key that encrypts
     * @param string|null                        $next    id of a key that is prepared, but not in use yet
     * @param bool                               $use     false: nothing is encrypted any more
     */
    private function __construct(
        #[SensitiveParameter]
        public readonly array $keys,
        public readonly string $current,
        public readonly ?string $next = null,
        public readonly bool $use = true,
    ) {
    }

    public static function create(SecretKey $key): self
    {
        return new self([$key->id => $key], $key->id);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(#[SensitiveParameter] array $data): ?self
    {
        $keys = [];
        foreach (\is_array($data['keys'] ?? null) ? $data['keys'] : [] as $text) {
            $key = SecretKey::fromText($text);
            if ($key === null) {
                return null;
            }
            $keys[$key->id] = $key;
        }
        $current = $data['current'] ?? null;
        $next = $data['next'] ?? null;
        if ($keys === [] || !\is_string($current) || !isset($keys[$current]) || ($next !== null && (!\is_string($next) || !isset($keys[$next])))) {
            return null;
        }

        return new self($keys, $current, $next, ($data['use'] ?? true) !== false);
    }

    /**
     * @return array{use: bool, current: string, next: string|null, keys: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'use' => $this->use,
            'current' => $this->current,
            'next' => $this->next,
            'keys' => array_map(static fn (SecretKey $key): string => $key->toText(), $this->keys),
        ];
    }

    public function withUse(bool $use): self
    {
        return new self($this->keys, $this->current, $this->next, $use);
    }

    /**
     * Adds a key that every web server can get before it is used.
     */
    public function withNext(SecretKey $key): self
    {
        return new self($this->keys + [$key->id => $key], $this->current, $key->id, $this->use);
    }

    /**
     * Uses the prepared key, or the given one if none is prepared. The old keys stay.
     */
    public function changed(SecretKey $key): self
    {
        $next = $this->next !== null ? $this->keys[$this->next] : $key;

        return new self([$next->id => $next] + $this->keys, $next->id, null, $this->use);
    }

    public function withoutOldKeys(): self
    {
        return new self([$this->current => $this->keys[$this->current]], $this->current, null, $this->use);
    }
}
