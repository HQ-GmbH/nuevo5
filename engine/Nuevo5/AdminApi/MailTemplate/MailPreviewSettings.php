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

namespace Nuevo5\AdminApi\MailTemplate;

use ArrayAccess;
use Closure;
use JsonSerializable;

/**
 * Shop settings in the preview and in test mails: {config name=...} and {$sConfig...} read every setting of the shop,
 * and whoever edits mail templates need not be allowed to read them all. Settings that belong into mails are shown,
 * for all others the preview has the name in square brackets.
 *
 * @implements ArrayAccess<string, mixed>
 */
final class MailPreviewSettings implements ArrayAccess, JsonSerializable
{
    /**
     * Names as Shopware_Components_Config compares them: lower case, without "_" and without the prefix "s".
     */
    public const VISIBLE = [
        'shopname', 'mail', 'address', 'bankaccount', 'company', 'taxnumber', 'host', 'basepath',
        'emailheaderplain', 'emailheaderhtml', 'emailfooterplain', 'emailfooterhtml',
        'showzipbeforecity', 'charset', 'currency', 'optinnewsletter', 'optinregister', 'emailverification',
    ];

    /**
     * @var array<string, true>
     */
    private array $hidden = [];

    /**
     * @param Closure(string): mixed $read reads one setting of the shop the mail is made for
     */
    public function __construct(private readonly Closure $read)
    {
    }

    public function __get(string $name): mixed
    {
        return $this->value($name);
    }

    public function __isset(string $name): bool
    {
        return true;
    }

    public function value(string $name, mixed $default = null): mixed
    {
        if (!\in_array(self::normalize($name), self::VISIBLE, true)) {
            $this->hidden[$name] = true;

            return '[' . $name . ']';
        }

        return ($this->read)($name) ?? $default;
    }

    /**
     * Smarty function "config" with the attributes of the core: name, default, namespace.
     *
     * @param array<string, mixed> $attributes
     */
    public function config(array $attributes): string
    {
        $name = \is_scalar($attributes['name'] ?? null) ? (string) $attributes['name'] : '';
        if (isset($attributes['namespace'])) {
            // Settings of plugins
            $this->hidden[$name] = true;

            return '[' . $name . ']';
        }
        $value = $this->value($name, $attributes['default'] ?? null);

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * Names of the settings that were asked for and not shown.
     *
     * @return list<string>
     */
    public function hidden(): array
    {
        return array_map(strval(...), array_keys($this->hidden));
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->value($name, $default);
    }

    public function offsetExists(mixed $offset): bool
    {
        return true;
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->value($offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
    }

    public function offsetUnset(mixed $offset): void
    {
    }

    /**
     * @return array<string, never>
     */
    public function jsonSerialize(): array
    {
        return [];
    }

    private static function normalize(string $name): string
    {
        if (preg_match('/^s[A-Z]/', $name) === 1) {
            $name = substr($name, 1);
        }

        return str_replace('_', '', strtolower($name));
    }
}
