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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\PluginSdk\Secret\PluginSecret;
use Nuevo5\PluginSdk\Secret\SecretStore;
use Throwable;
use UnexpectedValueException;

/**
 * Encrypted values plugins keep in tables of their own ({@see SecretStore}). A plugin that fails does not stop the
 * others: its values stay as they are, and the result says so.
 */
final class PluginSecrets
{
    /**
     * Plugins with a Bootstrap.php have no services. They answer this event with a SecretStore or an ArrayCollection of them.
     */
    public const EVENT = 'Nuevo5_Secrets_Collect_Stores';

    private const BATCH = 200;

    private const MAX_PLACES = 20;

    /**
     * @param iterable<SecretStore> $services
     */
    public function __construct(
        private readonly iterable $services,
        private readonly Enlight_Event_EventManager $events,
        private readonly PluginManifests $manifests,
        private readonly SecretKeys $keys,
        private readonly Connection $connection,
    ) {
    }

    /**
     * Installed plugins that state they keep encrypted values, but have no store now: switched off, or with a mistake.
     *
     * @return list<string>
     */
    public function absent(): array
    {
        return array_values(array_diff($this->manifests->storingSecrets(), array_map(static fn (array $entry): string => $entry[0], $this->stores())));
    }

    /**
     * @return list<PluginSecretResult>
     */
    public function status(): array
    {
        return $this->each(fn (string $plugin, SecretStore $store): PluginSecretResult => $this->count($plugin, $store, 0));
    }

    /**
     * Whether a value needs a key that is not there, as far as the plugins can tell.
     */
    public function needMissingKey(): bool
    {
        try {
            return array_filter($this->status(), static fn (PluginSecretResult $result): bool => $result->missing !== []) !== [];
        } catch (SecretKeyException) {
            return false;
        }
    }

    /**
     * Encrypts everything with the current key, also what is encrypted with an older one.
     *
     * @return list<PluginSecretResult>
     */
    public function encrypt(): array
    {
        $key = $this->keys->current() ?? throw new SecretKeyException('There is no key to encrypt with.');

        return $this->convert(static fn (PluginSecret $secret, string $plain): ?string => SecretEnvelope::parse($secret->content)?->keyId === $key->id
            ? null
            : SecretEnvelope::seal($plain, $secret->context, $key));
    }

    /**
     * @return list<PluginSecretResult>
     */
    public function decrypt(): array
    {
        return $this->convert(static fn (PluginSecret $secret, string $plain): ?string => SecretEnvelope::isEnvelope($secret->content) ? $plain : null);
    }

    /**
     * Lets the plugins give up what nobody can decrypt.
     *
     * @return list<PluginSecretResult>
     */
    public function discardLost(): array
    {
        return $this->each(function (string $plugin, SecretStore $store): PluginSecretResult {
            $changed = $this->inParts($store, fn (PluginSecret $secret): bool => $this->keys->open($secret->context, $secret->content) === null, function (PluginSecret $secret) use ($store): bool {
                return $store->read($secret) === $secret->content && $store->discard($secret);
            });

            return $this->count($plugin, $store, $changed);
        });
    }

    /**
     * @param callable(PluginSecret, string): (string|null) $change new content, null to leave it
     *
     * @return list<PluginSecretResult>
     */
    private function convert(callable $change): array
    {
        return $this->each(function (string $plugin, SecretStore $store) use ($change): PluginSecretResult {
            $contentOf = function (PluginSecret $secret) use ($change): ?string {
                $plain = $this->keys->open($secret->context, $secret->content);

                return $plain === null ? null : $change($secret, $plain);
            };
            $changed = $this->inParts($store, static fn (PluginSecret $secret): bool => $contentOf($secret) !== null, function (PluginSecret $secret) use ($store, $contentOf): bool {
                $content = $contentOf($secret);
                // Somebody else has changed it since it was read
                if ($content === null || $store->read($secret) !== $secret->content) {
                    return false;
                }
                $store->write($secret, $content);
                if ($store->read($secret) !== $content) {
                    throw new UnexpectedValueException('A value was not written completely.');
                }

                return true;
            });

            return $this->count($plugin, $store, $changed);
        });
    }

    /**
     * Changes the secrets that need it, a part of them in each transaction. A value that is already converted stays so if
     * a later one fails: the old key is still there.
     *
     * @param callable(PluginSecret): bool $isMeant
     * @param callable(PluginSecret): bool $change  whether it changed something
     */
    private function inParts(SecretStore $store, callable $isMeant, callable $change): int
    {
        $changed = 0;
        $run = fn (array $secrets): int => $secrets === [] ? 0 : $this->connection->transactional(static fn (): int => \count(array_filter($secrets, $change)));
        $part = [];
        foreach ($store->secrets() as $secret) {
            if ($secret->content !== '' && $isMeant($secret)) {
                $part[] = $secret;
            }
            if (\count($part) === self::BATCH) {
                $changed += $run($part);
                $part = [];
            }
        }

        return $changed + $run($part);
    }

    private function count(string $plugin, SecretStore $store, int $changed): PluginSecretResult
    {
        $current = $this->keys->current();
        $sealed = $old = $plain = $lost = 0;
        $places = $missing = [];
        foreach ($store->secrets() as $secret) {
            $keyId = SecretEnvelope::parse($secret->content)?->keyId;
            if ($secret->content === '') {
                continue;
            }
            if (!SecretEnvelope::isEnvelope($secret->content)) {
                ++$plain;
            } elseif ($this->keys->open($secret->context, $secret->content) === null) {
                if (++$lost <= self::MAX_PLACES) {
                    $places[] = $secret->place;
                }
                if ($keyId !== null && $this->keys->find($keyId) === null) {
                    $missing[$keyId] = $keyId;
                }
            } elseif ($current !== null && $keyId !== $current->id) {
                ++$old;
            } else {
                ++$sealed;
            }
        }

        return new PluginSecretResult($plugin, $sealed, $old, $plain, $places, $lost, array_values($missing), $changed);
    }

    /**
     * @param callable(string, SecretStore): PluginSecretResult $work
     *
     * @return list<PluginSecretResult>
     */
    private function each(callable $work): array
    {
        $results = [];
        foreach ($this->stores() as [$plugin, $store]) {
            try {
                $results[] = $work($plugin, $store);
            } catch (Throwable $exception) {
                $results[] = new PluginSecretResult($plugin, failure: self::describe($exception));
            }
        }

        return $results;
    }

    /**
     * @throws SecretKeyException if a plugin with a Bootstrap.php fails while it names its stores
     *
     * @return list<array{0: string, 1: SecretStore}> with the name of the plugin, in a fixed order
     */
    private function stores(): array
    {
        $stores = [];
        foreach ($this->services as $store) {
            $stores[] = $store;
        }
        try {
            $collected = $this->events->collect(self::EVENT, new ArrayCollection());
            foreach ($collected as $store) {
                $stores[] = $store instanceof SecretStore ? $store : throw new UnexpectedValueException('Not a SecretStore.');
            }
            $entries = array_map(static fn (SecretStore $store): array => [$store->plugin(), $store], $stores);
        } catch (Throwable $exception) {
            throw new SecretKeyException('A plugin could not name its encrypted values: ' . self::describe($exception) . '. Correct or switch off this plugin.', 0, $exception);
        }
        usort($entries, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $entries;
    }

    /**
     * Without the message, which may contain a value.
     */
    private static function describe(Throwable $exception): string
    {
        return \sprintf('%s in %s:%d', $exception::class, basename($exception->getFile()), $exception->getLine());
    }
}
