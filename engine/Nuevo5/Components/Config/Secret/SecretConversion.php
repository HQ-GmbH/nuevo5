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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\TaggedCache;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Shopware\Components\CacheManager;
use Throwable;
use Zend_Cache_Core;

/**
 * Encrypts all stored secrets, decrypts them again and changes the key. Everything happens in one transaction: after an
 * error the database is as before. A value that cannot be decrypted is never touched.
 */
final class SecretConversion
{
    public const DONE = 'done';
    public const DISABLED = 'disabled';
    public const KEY_LOST = 'key_lost';
    public const FAILED = 'failed';

    private const LOCK = 'nuevo5-secrets';

    /**
     * @param Closure(): LoggerInterface $logger
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly SecretKeys $keys,
        private readonly SecretStorage $storage,
        private readonly Zend_Cache_Core $cache,
        private readonly Closure $logger,
    ) {
    }

    /**
     * For the installer and the updater: makes a key if there is none and encrypts. If anything is not certain, everything
     * stays as it is and works as before; the system check then says what to do. Never throws.
     *
     * @return self::DONE|self::DISABLED|self::KEY_LOST|self::FAILED
     */
    public function setUp(): string
    {
        $created = false;
        try {
            if (!$this->keys->isEnabled()) {
                return self::DISABLED;
            }
            if ($this->keys->current() === null) {
                if ($this->keys->problem() === null && $this->status()->missing !== []) {
                    return self::KEY_LOST;
                }
                $this->createKey();
                $created = true;
            }
            $this->encrypt();

            return self::DONE;
        } catch (Throwable $exception) {
            try {
                if ($created && $this->status()->sealed === 0) {
                    @unlink($this->keys->file->path());
                    $this->keys->reset();
                }
                ($this->logger)()->warning('Stored passwords were not encrypted, everything stays as it was: ' . $exception->getMessage());
            } catch (Throwable) {
                // An update must not fail because of this
            }

            return self::FAILED;
        }
    }

    public function status(): SecretStatus
    {
        $current = $this->keys->current();
        $sealed = $old = 0;
        $plain = $unreadable = $missing = [];
        foreach ($this->storage->all() as $secret) {
            if (!$secret->isSealed()) {
                $plain[] = $secret;
            } elseif ($this->plain($secret) === null) {
                $unreadable[] = $secret;
                $id = SecretEnvelope::parse($secret->content)?->keyId;
                if ($id !== null && $this->keys->find($id) === null) {
                    $missing[$id] = $id;
                }
            } elseif ($current !== null && SecretEnvelope::parse($secret->content)?->keyId !== $current->id) {
                ++$old;
            } else {
                ++$sealed;
            }
        }

        return new SecretStatus(
            $this->keys->isAllowed(),
            $this->keys->isEnabled(),
            $this->keys->source(),
            $this->keys->problem(),
            $current?->id,
            $sealed,
            $old,
            $plain,
            $unreadable,
            array_values($missing)
        );
    }

    /**
     * Makes the key file. An existing key is never replaced.
     *
     * @throws SecretKeyException
     */
    public function createKey(): void
    {
        $this->locked(function (): void {
            $this->keys->reset();
            if ($this->keys->problem() !== null || $this->keys->source() !== null || $this->keys->file->state() !== SecretKeyFile::MISSING) {
                throw new SecretKeyException('There is a key already, or a key that cannot be read.');
            }
            $key = SecretKey::generate();
            $this->keys->store(SecretKeyRing::create($key));
            if ($this->keys->current()?->id !== $key->id) {
                throw new SecretKeyException('The new key cannot be used.');
            }
        });
    }

    /**
     * Encrypts everything with the current key, also what is encrypted with an older one.
     *
     * @throws SecretKeyException
     *
     * @return int number of changed secrets
     */
    public function encrypt(): int
    {
        return $this->locked(function (): int {
            $key = $this->keys->current() ?? throw new SecretKeyException('There is no key to encrypt with.');
            $this->keys->file->restrict();

            return $this->convert(static function (StoredSecret $secret, string $plain) use ($key): ?string {
                if (!$secret->eligible || SecretEnvelope::parse($secret->content)?->keyId === $key->id) {
                    return null;
                }
                $sealed = SecretEnvelope::seal($plain, $secret->context, $key);
                if (SecretEnvelope::parse($sealed)?->open($key) !== $plain) {
                    throw new SecretKeyException('An encrypted secret could not be read back.');
                }

                return $sealed;
            });
        });
    }

    /**
     * Gives up everything that cannot be decrypted, if the key will never come back.
     *
     * @throws SecretKeyException
     *
     * @return int number of secrets that were given up
     */
    public function discardLost(): int
    {
        return $this->locked(function (): int {
            // With a problem the key is perhaps only unreadable for this user
            if ($this->keys->current() === null) {
                throw new SecretKeyException('First make sure that there is a key that can be used. See nuevo5:secrets:status.');
            }
            $lost = $this->status()->unreadable;
            $discarded = $this->connection->transactional(fn (): int => \count(array_filter($lost, $this->storage->discard(...))));
            TaggedCache::clean($this->cache, [CacheManager::ITEM_TAG_CONFIG]);

            return $discarded;
        });
    }

    /**
     * Writes everything as plain values again and switches encryption off in the key file. The keys stay in the file: a
     * backup may need them.
     *
     * @throws SecretKeyException
     *
     * @return int number of changed secrets
     */
    public function decrypt(): int
    {
        return $this->locked(function (): int {
            if ($this->keys->isEnabled()) {
                $ring = $this->keys->ring();
                if ($this->keys->source() === SecretKeys::SOURCE_CONFIG) {
                    throw new SecretKeyException('First set "enabled" => false in "nuevo5_secrets" of config.php and clear the caches. Otherwise the next save would encrypt again.');
                }
                if ($ring !== null) {
                    $this->keys->store($ring->withUse(false));
                }
            }

            return $this->convert(static fn (StoredSecret $secret, string $plain): ?string => $secret->isSealed() ? $plain : null);
        });
    }

    /**
     * @throws SecretKeyException
     */
    public function switchOn(): void
    {
        $this->locked(function (): void {
            $ring = $this->keys->ring();
            if ($ring !== null && !$ring->use) {
                $this->keys->store($ring->withUse(true));
            }
        });
    }

    /**
     * Adds a key to the file without using it: with several web servers each of them gets the file first.
     *
     * @throws SecretKeyException
     */
    public function prepareKey(): void
    {
        $this->locked(fn () => $this->keys->store($this->changeableRing()->withNext(SecretKey::generate())));
    }

    /**
     * Uses the prepared key, else a new one, and encrypts everything with it.
     *
     * @throws SecretKeyException
     *
     * @return int number of changed secrets
     */
    public function changeKey(): int
    {
        $this->locked(fn () => $this->keys->store($this->changeableRing()->changed(SecretKey::generate())));

        return $this->encrypt();
    }

    /**
     * Removes the keys that are not in use any more. Backups encrypted with them can no longer be read.
     *
     * @throws SecretKeyException
     */
    public function forgetOldKeys(): void
    {
        $this->locked(function (): void {
            $ring = $this->changeableRing();
            $status = $this->status();
            if ($status->old > 0 || $status->unreadable !== []) {
                throw new SecretKeyException('Some secrets are not encrypted with the current key. The old keys stay.');
            }
            $this->keys->store($ring->withoutOldKeys());
        });
    }

    private function changeableRing(): SecretKeyRing
    {
        if ($this->keys->source() === SecretKeys::SOURCE_CONFIG) {
            throw new SecretKeyException('The key is in config.php. Enter a new one there as "key" and the old one in "previous_keys", clear the caches and run nuevo5:secrets:encrypt.');
        }

        return $this->keys->ring() ?? throw new SecretKeyException('There is no key file that can be changed.');
    }

    private function plain(StoredSecret $secret): ?string
    {
        if (!$secret->isSealed()) {
            return $secret->content;
        }
        $envelope = SecretEnvelope::parse($secret->content);
        $key = $envelope !== null && $envelope->context === $secret->context ? $this->keys->find($envelope->keyId) : null;

        return $key === null ? null : $envelope?->open($key);
    }

    /**
     * @param callable(StoredSecret, string): (string|null) $change new content, null to leave it
     */
    private function convert(callable $change): int
    {
        $changed = $this->connection->transactional(function () use ($change): int {
            $changed = 0;
            $this->storage->removeExpired();
            foreach ($this->storage->all() as $secret) {
                $plain = $this->plain($secret);
                $content = $plain === null ? null : $change($secret, $plain);
                if ($content !== null && $this->storage->write($secret, $content)) {
                    ++$changed;
                }
            }

            return $changed;
        });
        // Also without changes: the caches may hold values from before
        TaggedCache::clean($this->cache, [CacheManager::ITEM_TAG_CONFIG]);

        return $changed;
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function locked(callable $work): mixed
    {
        if (!ShopLock::acquire($this->connection, self::LOCK, 10)) {
            throw new SecretKeyException('Another process is changing the stored secrets right now.');
        }
        try {
            return $work();
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }
}
