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
use Nuevo5\Components\Config\SecretSetting;
use Nuevo5\PluginSdk\Secret\SecretCipher;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Throwable;
use Zend_Cache_Core;

/**
 * Encrypts secret settings (SecretSetting) on the way into the database and decrypts them on the way out.
 *
 * Settings of the shop itself are encrypted; those of a plugin only if it says so in its extension.json
 * ("encryptSettings"), because it may read the table directly. Plain values stay valid everywhere: whoever writes the
 * table directly is understood, and the next save encrypts the value.
 *
 * In s_core_config_values the envelope is a serialized string like any other text. Its content is the serialized value.
 * An envelope that cannot be opened counts as an empty value and is logged once.
 */
final class SettingSecrets implements SecretCipher
{
    public const CONTEXT_SETTING = 'setting.';

    private const CONTEXT_CACHE = 'cache.';

    /**
     * A problem is logged again after this time, or as soon as the caches are cleared.
     */
    private const LOG_LIFETIME = 604800;

    /**
     * @var array<string, true>
     */
    private array $reported = [];

    private int $failures = 0;

    /**
     * @param Closure(): PluginManifests $manifests
     * @param Closure(): LoggerInterface $logger
     */
    public function __construct(
        private readonly SecretKeys $keys,
        private readonly Connection $connection,
        private readonly Zend_Cache_Core $cache,
        private readonly Closure $manifests,
        private readonly Closure $logger,
    ) {
    }

    public static function settingContext(int $elementId): string
    {
        return self::CONTEXT_SETTING . $elementId;
    }

    /**
     * Encrypts a text that is no setting; without a key it stays as it is.
     */
    public function seal(string $context, #[SensitiveParameter] string $plain): string
    {
        $key = $this->keys->current();

        return $key === null || $plain === '' ? $plain : SecretEnvelope::seal($plain, $context, $key);
    }

    /**
     * Decrypts a text; a plain one stays as it is. Null if it cannot be decrypted.
     */
    public function open(string $context, string $stored): ?string
    {
        if (!SecretEnvelope::isEnvelope($stored)) {
            return $stored;
        }
        $envelope = SecretEnvelope::parse($stored);
        if ($envelope === null || $envelope->context !== $context) {
            ++$this->failures;
            $this->report($context, 'damaged');

            return null;
        }
        $key = $this->keys->find($envelope->keyId);
        $plain = $key !== null ? $envelope->open($key) : null;
        if ($plain === null) {
            ++$this->failures;
            $this->report($context, $key === null ? 'key_missing' : 'damaged');
        }

        return $plain;
    }

    /**
     * How many values could not be decrypted so far. If the number grows while settings are read, they must not be cached:
     * with the right key they are there again at once.
     */
    public function failures(): int
    {
        return $this->failures;
    }

    /**
     * Value of a setting as it is to be stored. A value that is already encrypted stays as it is, even if nobody can
     * read it: saving another shop must not destroy it.
     */
    public function sealSetting(int $elementId, #[SensitiveParameter] mixed $value): mixed
    {
        if ($this->keys->current() === null || SecretEnvelope::isEnvelope($value) || SecretSetting::mask($value) === $value || !$this->isEncrypted($elementId)) {
            return $value;
        }

        return $this->seal(self::settingContext($elementId), serialize($value));
    }

    /**
     * Value of a setting from a stored one; null if it cannot be decrypted.
     */
    public function openSetting(int $elementId, mixed $stored): mixed
    {
        if (!SecretEnvelope::isEnvelope($stored)) {
            return $stored;
        }
        $plain = $this->open(self::settingContext($elementId), $stored);

        return $plain === null ? null : @unserialize($plain, ['allowed_classes' => false]);
    }

    /**
     * Same as openSetting() for the text of the column.
     *
     * @return ($serialized is null ? null : string)
     */
    public function openSerialized(int $elementId, ?string $serialized): ?string
    {
        $stored = self::envelopeIn($serialized);
        if ($stored === null) {
            return $serialized;
        }

        return $this->open(self::settingContext($elementId), $stored) ?? serialize(null);
    }

    /**
     * Same as sealSetting() for the text of the column.
     */
    public function sealSerialized(int $elementId, #[SensitiveParameter] string $serialized): string
    {
        if ($this->keys->current() === null || self::envelopeIn($serialized) !== null) {
            return $serialized;
        }
        $value = @unserialize($serialized, ['allowed_classes' => false]);

        return SecretSetting::mask($value) === $value || !$this->isEncrypted($elementId)
            ? $serialized
            : serialize($this->seal(self::settingContext($elementId), $serialized));
    }

    /**
     * The envelope in the text of the column, null if the value is a plain one.
     */
    public static function envelopeIn(?string $serialized): ?string
    {
        if ($serialized === null || !str_contains($serialized, SecretEnvelope::PREFIX)) {
            return null;
        }
        $value = @unserialize($serialized, ['allowed_classes' => false]);

        return SecretEnvelope::isEnvelope($value) ? $value : null;
    }

    /**
     * The stored value if it belongs to this setting, else null: an envelope is only valid where it was made.
     */
    public function own(int $elementId, mixed $stored): mixed
    {
        if (!SecretEnvelope::isEnvelope($stored) || SecretEnvelope::parse($stored)?->context === self::settingContext($elementId)) {
            return $stored;
        }
        $this->report(self::settingContext($elementId), 'damaged');

        return null;
    }

    /**
     * Opens a stored value that was checked with own(); null if it cannot be decrypted.
     */
    public function openOwn(mixed $stored): mixed
    {
        return SecretEnvelope::isEnvelope($stored)
            ? $this->openSetting((int) substr((string) SecretEnvelope::parse($stored)?->context, \strlen(self::CONTEXT_SETTING)), $stored)
            : $stored;
    }

    /**
     * Settings of a plugin for a cache: secret ones are encrypted there as well.
     *
     * @param array<array-key, mixed> $settings
     *
     * @return array<array-key, mixed>
     */
    public function sealForCache(string $plugin, array $settings): array
    {
        if ($this->keys->current() === null || !$this->isPluginEncrypted($plugin)) {
            return $settings;
        }
        $elements = $this->connection->fetchAllAssociative(
            'SELECT e.name, e.type, e.options FROM s_core_config_elements e JOIN s_core_config_forms f ON f.id = e.form_id JOIN s_core_plugins p ON p.id = f.plugin_id WHERE p.name = ?',
            [$plugin]
        );
        foreach ($elements as $element) {
            $name = (string) $element['name'];
            if (isset($settings[$name]) && self::isSecret($element)) {
                $settings[$name] = $this->seal(self::cacheContext($plugin, $name), serialize($settings[$name]));
            }
        }

        return $settings;
    }

    /**
     * Null if the settings have to be read again, because the key has changed.
     *
     * @param array<array-key, mixed> $settings
     *
     * @return array<array-key, mixed>|null
     */
    public function openFromCache(string $plugin, array $settings): ?array
    {
        foreach ($settings as $name => $value) {
            if (!SecretEnvelope::isEnvelope($value)) {
                continue;
            }
            $envelope = SecretEnvelope::parse($value);
            $key = $envelope?->context === self::cacheContext($plugin, (string) $name) ? $this->keys->find($envelope->keyId) : null;
            $plain = $key !== null ? $envelope?->open($key) : null;
            if ($plain === null) {
                return null;
            }
            $settings[$name] = unserialize($plain, ['allowed_classes' => false]);
        }

        return $settings;
    }

    /**
     * Whether a setting is secret and its values may be encrypted.
     */
    public function isEncrypted(int $elementId): bool
    {
        $element = $this->connection->fetchAssociative(
            'SELECT e.type, e.options, f.plugin_id, p.name AS plugin, p.source
               FROM s_core_config_elements e
               LEFT JOIN s_core_config_forms f ON f.id = e.form_id
               LEFT JOIN s_core_plugins p ON p.id = f.plugin_id
              WHERE e.id = ?',
            [$elementId]
        );

        return $element !== false && $this->isEligible($element);
    }

    /**
     * @param array<string, mixed> $element type and options of the element, plugin_id of its form, plugin (name) and source
     */
    public function isEligible(array $element): bool
    {
        return self::isSecret($element)
            && ($element['plugin_id'] === null || $element['source'] === 'Default' || $this->isPluginEncrypted((string) $element['plugin']));
    }

    private function isPluginEncrypted(string $plugin): bool
    {
        if ($plugin === '') {
            return false;
        }
        $manifest = ($this->manifests)()->of($plugin);

        return $manifest !== null && $manifest->problem === null && $manifest->encryptSettings;
    }

    /**
     * @param array<string, mixed> $element
     */
    private static function isSecret(array $element): bool
    {
        $options = \is_string($element['options']) && $element['options'] !== '' ? @unserialize($element['options'], ['allowed_classes' => false]) : [];

        return SecretSetting::isSecret((string) $element['type'], \is_array($options) ? $options : []);
    }

    private static function cacheContext(string $plugin, string $name): string
    {
        return self::CONTEXT_CACHE . sha1($plugin . "\0" . $name);
    }

    /**
     * Once per place and reason, not with every page. Neither the value nor the key is part of it.
     */
    private function report(string $context, string $reason): void
    {
        $id = 'nuevo5_secret_' . md5($context . '|' . $reason);
        if (isset($this->reported[$id])) {
            return;
        }
        $this->reported[$id] = true;
        try {
            if ($this->cache->test($id) !== false) {
                return;
            }
            $this->cache->save('1', $id, [], self::LOG_LIFETIME);
            ($this->logger)()->error('A stored secret cannot be decrypted and counts as empty. See "bin/console nuevo5:secrets:status".', ['place' => $context, 'reason' => $reason]);
        } catch (Throwable) {
            // The shop has to work without the cache and the log
        }
    }
}
