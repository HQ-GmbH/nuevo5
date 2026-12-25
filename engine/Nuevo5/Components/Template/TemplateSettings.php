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

namespace Nuevo5\Components\Template;

use ArrayAccess;
use Closure;
use JsonSerializable;
use Shopware_Components_Config;
use Smarty_Internal_TemplateCompilerBase;

/**
 * Settings of the shop for templates that are edited in the backend ({config name=...} and {$sConfig...}): reads like
 * Shopware_Components_Config, but secret settings (SecretSetting) are empty, and templates cannot change a setting.
 *
 * @implements ArrayAccess<string, mixed>
 */
final class TemplateSettings implements ArrayAccess, JsonSerializable
{
    /**
     * @param Closure(): Shopware_Components_Config $config
     * @param Closure(string): bool                 $isSecret by name, also "form::name"
     */
    public function __construct(
        private readonly Closure $config,
        private readonly Closure $isSecret,
    ) {
    }

    public function __get(string $name): mixed
    {
        return $this->get($name);
    }

    public function __set(string $name, mixed $value): void
    {
    }

    public function __isset(string $name): bool
    {
        return $this->offsetExists($name);
    }

    /**
     * @param list<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->get($name);
    }

    /**
     * @return array<string, never>
     */
    public function __serialize(): array
    {
        return [];
    }

    /**
     * @return array<string, never>
     */
    public function __debugInfo(): array
    {
        return [];
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return ($this->isSecret)($name) ? $default : ($this->config)()->get($name, $default);
    }

    public function getByNamespace(string $namespace, string $name, mixed $default = null): mixed
    {
        return $this->get($namespace . '::' . $name, $default);
    }

    /**
     * Smarty tag "config" with the attributes and the output of the core (compiler.config.php): name, default, namespace.
     *
     * @param array<string, string> $attributes PHP code of the values
     */
    public function compile(array $attributes, Smarty_Internal_TemplateCompilerBase $compiler): ?string
    {
        $name = $attributes['name'] ?? $attributes[0] ?? null;
        if ($name === null) {
            $compiler->trigger_template_error('missing "name" attribute', null, true);
        }
        $namespace = $attributes['namespace'] ?? null;
        if (preg_match('/^([\'"]?)[a-zA-Z0-9]+(\\1)$/', (string) $name) !== 1) {
            return sprintf(
                "<?php echo \$_smarty_tpl->smarty->registered_plugins['compiler']['config'][0][0]->%s(%s); ?>",
                $namespace === null ? 'get' : 'getByNamespace',
                implode(', ', array_filter([$namespace, $name, $attributes['default'] ?? null], static fn (?string $code): bool => $code !== null))
            );
        }

        $name = trim((string) $name, '\'"');
        $value = $namespace === null ? $this->get($name) : $this->getByNamespace(trim($namespace, '\'"'), $name);
        if ($value !== null) {
            return '<?php echo ' . var_export($value, true) . ';?>';
        }

        return isset($attributes['default']) ? '<?php echo ' . $attributes['default'] . ';?>' : null;
    }

    public function offsetExists(mixed $offset): bool
    {
        return !($this->isSecret)((string) $offset) && ($this->config)()->offsetExists($offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->get((string) $offset);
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
}
