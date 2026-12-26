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

/**
 * Keys of this shop: from config.php (nuevo5_secrets.key and previous_keys), else from the key file. Without a key,
 * nothing is encrypted and everything works as before.
 */
final class SecretKeys
{
    public const SOURCE_CONFIG = 'config';
    public const SOURCE_FILE = 'file';

    public const PROBLEM_CONFIG = 'config_invalid';
    public const PROBLEM_UNREADABLE = 'file_unreadable';
    public const PROBLEM_INVALID = 'file_invalid';

    private bool $loaded = false;

    private ?SecretKeyRing $ring = null;

    private ?SecretKey $configured = null;

    /**
     * @var array<string, SecretKey>
     */
    private array $keys = [];

    /**
     * @var self::PROBLEM_*|null
     */
    private ?string $problem = null;

    /**
     * @param array<string, mixed> $options nuevo5_secrets of config.php
     */
    public function __construct(private readonly array $options, public readonly SecretKeyFile $file)
    {
    }

    /**
     * @return array<string, bool>
     */
    public function __debugInfo(): array
    {
        return ['loaded' => $this->loaded];
    }

    /**
     * Whether config.php allows encryption.
     */
    public function isAllowed(): bool
    {
        return filter_var($this->options['enabled'] ?? true, \FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Whether new values are to be encrypted, as soon as there is a key.
     */
    public function isEnabled(): bool
    {
        $this->load();

        return $this->isAllowed() && ($this->configured !== null || $this->ring?->use !== false);
    }

    /**
     * Key for new values; null if nothing is to be encrypted.
     */
    public function current(): ?SecretKey
    {
        $this->load();
        if (!$this->isEnabled() || $this->problem !== null) {
            return null;
        }

        return $this->configured ?? $this->ring?->keys[$this->ring->current] ?? null;
    }

    public function find(string $id): ?SecretKey
    {
        $this->load();

        return $this->keys[$id] ?? null;
    }

    /**
     * Plain text of a stored one, null if it cannot be decrypted. A text that is not encrypted stays as it is.
     */
    public function open(string $context, string $stored): ?string
    {
        if (!SecretEnvelope::isEnvelope($stored)) {
            return $stored;
        }
        $envelope = SecretEnvelope::parse($stored);
        $key = $envelope !== null && $envelope->context === $context ? $this->find($envelope->keyId) : null;

        return $key === null ? null : $envelope?->open($key);
    }

    /**
     * @return self::SOURCE_*|null
     */
    public function source(): ?string
    {
        $this->load();

        return match (true) {
            $this->configured !== null || $this->problem === self::PROBLEM_CONFIG => self::SOURCE_CONFIG,
            $this->ring !== null => self::SOURCE_FILE,
            default => null,
        };
    }

    /**
     * @return self::PROBLEM_*|null
     */
    public function problem(): ?string
    {
        $this->load();

        return $this->problem;
    }

    public function ring(): ?SecretKeyRing
    {
        $this->load();

        return $this->ring;
    }

    /**
     * @throws SecretKeyException
     */
    public function store(SecretKeyRing $ring): void
    {
        $this->file->write($ring);
        $this->reset();
    }

    public function reset(): void
    {
        $this->loaded = false;
        $this->ring = $this->configured = $this->problem = null;
        $this->keys = [];
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;
        $this->ring = $this->file->read();
        $this->keys = $this->ring->keys ?? [];
        $previous = $this->options['previous_keys'] ?? [];
        foreach (\is_array($previous) ? $previous : [$previous] as $text) {
            $key = SecretKey::fromText($text);
            if ($key !== null) {
                $this->keys[$key->id] = $key;
            } elseif ($text !== null && $text !== '') {
                $this->problem = self::PROBLEM_CONFIG;
            }
        }
        $text = $this->options['key'] ?? null;
        if ($text !== null) {
            // Also an empty value: perhaps an environment variable that is missing
            $this->configured = SecretKey::fromText($text);
            if ($this->configured === null) {
                $this->problem = self::PROBLEM_CONFIG;
            } else {
                $this->keys[$this->configured->id] = $this->configured;
            }
        } elseif ($this->ring === null) {
            $this->problem ??= match ($this->file->state()) {
                SecretKeyFile::UNREADABLE => self::PROBLEM_UNREADABLE,
                SecretKeyFile::INVALID => self::PROBLEM_INVALID,
                default => null,
            };
        }
    }
}
